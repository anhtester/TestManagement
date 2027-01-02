<?php

namespace App\Http\Controllers\Projects;

use App\Enums\Platform;
use App\Enums\Priority;
use App\Enums\TestOutcome;
use App\Enums\WorkItemType;
use App\Export\RunMarkdown;
use App\Http\Controllers\Controller;
use App\Models\AgentJob;
use App\Models\Attachment;
use App\Models\ChangeRequest;
use App\Models\Module;
use App\Models\Project;
use App\Models\RunEnvironment;
use App\Models\Runner;
use App\Models\TestCase;
use App\Models\TestResult;
use App\Models\TestRun;
use App\Models\TestSuite;
use App\Models\User;
use App\Models\WorkItem;
use App\Notify\NoticePresenter;
use App\Queries\AssetQuery;
use App\Queries\LatestResults;
use App\Queries\RelatedItems;
use App\Queries\TestCaseQuery;
use App\Queries\TestRunQuery;
use App\Runners\JobService;
use App\Support\EditGuard;
use App\Support\ListPage;
use App\Support\MobileDevice;
use App\Support\Preferences;
use App\Support\Search;
use App\Support\Sort;
use App\Support\Undo;
use App\TestRuns\TestRunService;
use App\TestRuns\UploadService;
use App\WorkItems\BugDefaults;
use App\WorkItems\Mentions;
use App\WorkItems\TicketText;
use App\WorkItems\WorkItemAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Lần chạy test (docs/PLAN.md mục 4, hạng mục 6): danh sách, tạo, chạy tay từng bước, phân công, evidence, chạy lại. */
class RunController extends Controller
{
    public function __construct(private TestRunService $runs) {}

    public function index(Request $request, Project $project): Response
    {
        $this->authorize('viewRuns', $project);
        $filters = $request->validate([...TestRunQuery::rules(), 'page' => ['nullable', 'integer', 'min:1', 'max:100000']]);
        $filters = array_map(strval(...), [...array_fill_keys(array_keys(TestRunQuery::rules()), ''), ...array_filter($filters, fn ($v) => $v !== null)]);
        unset($filters['page']);
        $page = ListPage::clamp($request, fn () => Sort::apply(TestRunQuery::filtered($project, $filters), $request, TestRunQuery::sortColumns())
            ->with(['module', 'milestone', 'creator', 'batch'])->latest('id')->paginate(Preferences::perPage($request))->withQueryString());
        $stats = TestRunService::stats(array_values(array_map(fn (TestRun $r) => $r->id, $page->items())));

        return Inertia::render('projects/runs/index', [
            ...$this->shared($request, $project),
            'filters' => $filters,
            'latest' => fn () => TestCaseQuery::latest($project, array_filter(['module' => $filters['module'], 'platform' => $filters['platform']])),
            'workflows' => $request->user()->can('runJobs', $project) ? collect((array) config('runner.workflows'))->where('target', 'run')->map(fn (array $w) => $w['platforms'])->all() : [],
            'runs' => $page->through(fn (TestRun $r) => [...$this->runProps($r->setRelation('project', $project)), 'stats' => $stats[$r->id]]),
        ]);
    }

    /** Số tổ hợp tối đa trong một lượt tạo */
    private const MAX_CONFIGS = 12;

    public function create(Request $request, Project $project): Response
    {
        $this->authorize('manageRuns', $project);

        return Inertia::render('projects/runs/create', [
            ...$this->shared($request, $project),
            'tags' => fn () => PlanController::tags($project),
            'max' => TestRunService::MAX_CASES,
            'maxConfigs' => self::MAX_CONFIGS,
            'milestones' => fn () => PlanController::openMilestones($project),
            // tạo từ bộ test hoặc từ mốc release: điền sẵn
            'preset' => $this->preset($request, $project),
            // thiết bị mobile khai trong capabilities.json của các máy runner
            'devices' => fn () => Runner::query()->where('project_id', $project->id)->whereNull('revoked_at')->get()
                ->flatMap(fn (Runner $r) => array_map(MobileDevice::label(...), $r->devices ?? []))->unique()->values(),
            // danh sách môi trường, thiết bị của dự án: chọn nhanh, tích nhiều để tạo nhiều lần chạy
            'environments' => fn () => RunEnvironment::query()->where('project_id', $project->id)->orderBy('position')->orderBy('id')->get(['id', 'kind', 'name'])->all(),
            // môi trường, thiết bị thường lặp lại: gợi ý theo các lần chạy gần đây
            'recent' => fn () => TestRun::query()->where('project_id', $project->id)->latest('id')->limit(30)->get(['environment', 'device', 'build'])
                ->pipe(fn ($runs) => array_map(fn (string $field) => $runs->pluck($field)->filter()->unique()->take(10)->values()->all(), ['environment' => 'environment', 'device' => 'device', 'build' => 'build'])),
        ]);
    }

    /** Test case chọn được cho lần chạy, theo bộ lọc. exclude: đã có trong lần chạy đó. */
    public function cases(Request $request, Project $project): JsonResponse
    {
        $this->authorize('manageRuns', $project);
        $data = $request->validate([
            'platform' => ['required', Rule::enum(Platform::class)],
            'module' => ['nullable', 'string', 'max:30'],
            'priority' => ['nullable', Rule::enum(Priority::class)],
            'round' => ['nullable', Rule::in(['V1', 'V2', 'V3', 'V4'])],
            'tag' => ['nullable', 'string', 'max:100'],
            'last' => ['nullable', Rule::in(['never', ...array_column(TestOutcome::cases(), 'value')])],
            'q' => ['nullable', 'string', 'max:100'],
            'review' => ['nullable', Rule::in(['approved'])],   // chỉ lấy test case đã duyệt
            'exclude' => ['nullable', 'integer'],
        ]);
        $filters = array_map(strval(...), array_filter($data, fn ($v) => $v !== null));
        $last = LatestResults::for($project);
        $words = Search::words($filters['q'] ?? '');
        $rows = [];

        foreach (TestCaseQuery::filtered($project, [...$filters, 'state' => 'active'])
            ->when($data['exclude'] ?? null, fn ($q, $run) => $q->whereNotIn('test_cases.id', TestResult::query()->where('test_run_id', $run)->select('test_case_id')))
            ->join('modules', 'modules.id', '=', 'test_cases.module_id')->orderBy('modules.prefix')->orderByRaw('length(tc_id)')->orderBy('tc_id')
            ->toBase()->select(['test_cases.id', 'tc_id', 'scenario', 'priority', 'tags', 'group_name', 'modules.prefix'])->cursor() as $row) {
            $result = $last->get((int) $row->id)?->result;

            if (! Search::matches($words, $row->tc_id, $row->scenario, $row->group_name, AssetQuery::searchable($row->tags)) || (isset($filters['last']) && $filters['last'] !== ($result ?? 'never'))) {
                continue;
            }

            $rows[] = ['id' => (int) $row->id, 'key' => $row->tc_id, 'title' => $row->scenario, 'priority' => $row->priority, 'module' => $row->prefix, 'last' => $result];
        }

        return response()->json(['data' => $rows]);
    }

    public function store(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('manageRuns', $project);
        $data = $request->validate([
            ...$this->rules(),
            // platforms: chọn nhiều nền tảng, mỗi nền tảng thành một lần chạy
            'platform' => ['required_without:platforms', 'nullable', Rule::enum(Platform::class)],
            'platforms' => ['nullable', 'array', 'min:1'], 'platforms.*' => [Rule::enum(Platform::class)],
            'test_cases' => ['required', 'array', 'min:1', 'max:'.TestRunService::MAX_CASES], 'test_cases.*' => ['integer'],
            'assignee_id' => ['nullable', 'integer'],
            // nhiều cấu hình: mỗi tổ hợp môi trường × thiết bị một lần chạy, cùng bộ test case
            'configs' => ['nullable', 'array', 'max:'.self::MAX_CONFIGS],
            'configs.*.environment' => ['nullable', 'string', 'max:500'],
            'configs.*.device' => ['nullable', 'string', 'max:500'],
            // cấu hình chỉ dành cho một nền tảng: trình duyệt cho web, thiết bị cho mobile
            'configs.*.platform' => ['nullable', Rule::enum(Platform::class)],
        ]);
        $this->checkText($request, $data);
        $cases = array_values(array_map(intval(...), $data['test_cases']));

        if (TestCase::query()->whereIn('id', $cases)->whereNotIn('platform', $data['platforms'] ?? [$data['platform']])->exists()) {
            throw ValidationException::withMessages(['test_cases' => __('runs.error.cases')]);
        }

        $runs = $this->runs->createMany($project, $request->user(), array_diff_key($data, ['configs' => 1, 'platforms' => 1, 'test_cases' => 1]), $cases, array_values($data['configs'] ?? []));

        if (count($runs) === 1) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('runs.toast.created', ['key' => $runs[0]->key()])]);

            return redirect("/projects/{$project->code}/run/{$runs[0]->key()}");
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('runs.toast.created_many', ['count' => count($runs), 'keys' => implode(', ', array_map(fn (TestRun $r) => $r->key(), $runs))])]);

        return redirect("/projects/{$project->code}/runs");
    }

    public function show(Request $request, Project $project, int $number): Response
    {
        $this->authorize('viewRuns', $project);
        $run = $this->find($project, $number)->load(['module', 'milestone', 'creator', 'batch', 'retestOf']);
        NoticePresenter::markSeen($request->user(), 'test_run_id', $run->id);
        $open = (string) ($request->validate(['open' => ['nullable', 'string', 'max:60']])['open'] ?? '');

        return Inertia::render('projects/runs/show', [
            ...$this->shared($request, $project),
            'open' => $open,
            'run' => fn () => [
                ...$this->runProps($run), 'note' => $run->note, 'executor' => $run->executor, 'seen' => EditGuard::marks(self::values($run)),
                // tổng thời gian đã đo của các test case, và số test case có đo
                'duration' => ['seconds' => (int) $run->results()->sum('duration_seconds'), 'measured' => $run->results()->whereNotNull('duration_seconds')->count()],
                'retest_of' => $run->retestOf === null ? null : ['number' => $run->retestOf->number, 'key' => "{$project->code}-R{$run->retestOf->number}"],
            ],
            'milestones' => fn () => PlanController::openMilestones($project, $run->milestone_id),
            'stats' => fn () => TestRunService::stats([$run->id])[$run->id],
            'results' => fn () => $this->results($run),
            'item' => fn () => $this->item($request->user(), $run, $open),
            // sửa test case ngay ở mục đang chấm: gợi ý cho form
            'caseOptions' => fn () => $request->user()->can('editTestCases', $project)
                ? ['tags' => TestCaseController::tags($project)] : null,
            'related' => fn () => (new RelatedItems($project, $request->user()))->run($run),
            'jobs' => fn () => $this->activeJobs($run),
            'workflow' => $request->user()->can('runJobs', $project)
                ? collect((array) config('runner.workflows'))->search(fn (array $w) => $w['target'] === 'run' && in_array($run->platform->value, $w['platforms'], true)) ?: null : null,
        ]);
    }

    public function update(Request $request, Project $project, int $number): RedirectResponse
    {
        $this->authorize('manageRuns', $project);
        DB::transaction(function () use ($request, $project, $number): void {
            $run = $this->find($project, $number, lock: true);
            EditGuard::merge($request, self::values($run), $run->key(), $run->updated_by);
            $data = $request->validate($this->rules());
            $this->checkText($request, $data);
            $this->runs->update($run, $request->user(), $data);
        });

        return back();
    }

    /** Đưa vào thùng rác; kết quả và evidence đi theo và phục hồi cùng lúc */
    /** Báo cáo của lần chạy ra execution_report.md đúng mẫu repo skills; nhập lại vào chính lần chạy này không đổi gì */
    public function export(Request $request, Project $project, int $number): HttpResponse
    {
        $this->authorize('viewRuns', $project);
        $run = $this->find($project, $number)->load(['module', 'results.testCase']);
        activity('test_run')->causedBy($request->user())->performedOn($run)->event('exported')->withProperties(['format' => 'md'])->log('exported');

        return response(RunMarkdown::render($project, $run), 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8', 'Cache-Control' => 'no-store',
            'Content-Disposition' => 'attachment; filename="execution_report_'.RunMarkdown::code($run).'.md"',
        ]);
    }

    public function destroy(Request $request, Project $project, int $number): RedirectResponse
    {
        $this->authorize('manageRuns', $project);
        $run = $this->find($project, $number);
        $run->moveToTrash($request->user());
        Undo::flash(__('runs.toast.deleted', ['key' => $run->key()]), $project, 'test_run', $run->id);

        return redirect("/projects/{$project->code}/runs");
    }

    public function status(Request $request, Project $project, int $number): RedirectResponse
    {
        $this->authorize('manageRuns', $project);
        $status = $request->validate(['status' => ['required', Rule::in(['open', 'done'])]])['status'];
        $this->runs->setStatus($this->find($project, $number), $request->user(), $status);

        return back();
    }

    public function retest(Request $request, Project $project, int $number): RedirectResponse
    {
        $this->authorize('manageRuns', $project);
        $run = $this->runs->retest($this->find($project, $number), $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('runs.toast.created', ['key' => $run->key()])]);

        return redirect("/projects/{$project->code}/run/{$run->key()}");
    }

    /** Nhân bản: lần chạy mới cùng test case và người được giao, kết quả trống */
    public function duplicate(Request $request, Project $project, int $number): RedirectResponse
    {
        $this->authorize('manageRuns', $project);
        $run = $this->runs->duplicate($this->find($project, $number), $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('runs.toast.created', ['key' => $run->key()])]);

        return redirect("/projects/{$project->code}/run/{$run->key()}");
    }

    public function addCases(Request $request, Project $project, int $number): RedirectResponse
    {
        $this->authorize('manageRuns', $project);
        $run = $this->openRun($project, $number);
        $data = $request->validate(['test_cases' => ['required', 'array', 'min:1', 'max:'.TestRunService::MAX_CASES], 'test_cases.*' => ['integer']]);
        $count = $this->runs->addCases($run, $request->user(), array_values(array_map(intval(...), $data['test_cases'])));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('runs.toast.added', ['count' => $count])]);

        return back();
    }

    public function assign(Request $request, Project $project, int $number): RedirectResponse
    {
        $this->authorize('manageRuns', $project);
        $data = $request->validate(['results' => ['required', 'array', 'max:'.TestRunService::MAX_CASES], 'results.*' => ['integer'], 'assignee_id' => ['nullable', 'integer']]);
        $count = $this->runs->assign($this->openRun($project, $number), $request->user(), array_values(array_map(intval(...), $data['results'])),
            isset($data['assignee_id']) ? (int) $data['assignee_id'] : null);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('runs.toast.assigned', ['count' => $count])]);

        return back();
    }

    public function record(Request $request, Project $project, int $number, int $result): RedirectResponse
    {
        $this->authorize('manageRuns', $project);
        $item = $this->result($this->openRun($project, $number), $result);
        $data = $request->validate([
            'result' => ['present', 'nullable', Rule::enum(TestOutcome::class)],
            'failed_step' => ['nullable', 'string', 'max:255'],
            'actual' => ['nullable', 'string', 'max:20000'],
            'note' => ['nullable', 'string', 'max:20000'],
            'step_results' => ['nullable', 'array', 'max:200'],
            'step_results.*' => [Rule::in(['pass', 'fail'])],
            'duration' => ['nullable', 'integer', 'min:0', 'max:86400'],
        ]);
        $this->checkText($request, $data);
        $this->runs->record($item, $request->user(), $data);

        return back();
    }

    public function removeCase(Request $request, Project $project, int $number, int $result): RedirectResponse
    {
        $this->authorize('manageRuns', $project);
        $this->runs->removeCase($this->result($this->openRun($project, $number), $result), $request->user());

        return redirect("/projects/{$project->code}/run/{$project->code}-R{$number}");
    }

    /** Xin chỗ tải evidence; trình duyệt gửi từng khúc tới URL trả về (UploadService). */
    public function evidence(Request $request, Project $project, int $number, int $result, UploadService $uploads): JsonResponse
    {
        $this->authorize('manageRuns', $project);
        $item = $this->result($this->find($project, $number), $result);
        $data = $request->validate(['name' => ['required', 'string', 'max:255'], 'size' => ['required', 'integer', 'min:1']]);
        $upload = $uploads->start($project, $item, $request->user(), $data['name'], (int) $data['size']);

        return response()->json(['url' => $uploads->path($upload), 'chunk' => (int) config('uploads.chunk_kb') * 1024]);
    }

    private function find(Project $project, int $number, bool $lock = false): TestRun
    {
        return TestRun::query()->where('project_id', $project->id)->where('number', $number)->when($lock, fn ($q) => $q->lockForUpdate())->firstOrFail()->setRelation('project', $project);
    }

    private function openRun(Project $project, int $number): TestRun
    {
        $run = $this->find($project, $number);
        abort_if($run->status === 'done', 409, __('runs.error.closed'));

        return $run;
    }

    private function result(TestRun $run, int $id): TestResult
    {
        return $run->results()->with('testCase')->findOrFail($id)->setRelation('run', $run);
    }

    /** @return array<string, mixed> */
    private function shared(Request $request, Project $project): array
    {
        return [
            'project' => ProjectController::projectProps($project),
            'can' => ProjectController::abilities($request->user(), $project),
            'members' => fn () => Mentions::options($project),
            'modules' => fn () => $project->modules()->withExists('testCases')->get()->map(fn (Module $m) => ['id' => $m->id, 'prefix' => $m->prefix, 'name' => $m->name, 'has_cases' => (bool) $m->getAttribute('test_cases_exists')]),
        ];
    }

    /** @return array<string, mixed> */
    private function runProps(TestRun $r): array
    {
        return [
            'id' => $r->id, 'number' => $r->number, 'key' => $r->key(), 'external_code' => $r->external_code, 'name' => $r->name,
            'platform' => $r->platform->value, 'status' => $r->status, 'environment' => $r->environment, 'build' => $r->build, 'device' => $r->device,
            'module' => $r->module === null ? null : ['id' => $r->module->id, 'prefix' => $r->module->prefix, 'name' => $r->module->name],
            'milestone' => $r->milestone === null ? null : ['id' => $r->milestone->id, 'slug' => $r->milestone->slug, 'name' => $r->milestone->name],
            'source' => $r->source, 'agent' => $r->batch?->agent, 'creator' => $r->creator?->name,
            'created_at' => $r->created_at?->toIso8601String(), 'started_at' => $r->started_at?->toIso8601String(), 'finished_at' => $r->finished_at?->toIso8601String(),
        ];
    }

    /**
     * Job đang chờ hoặc đang chạy trên lần chạy này, kèm các mục còn phải chạy.
     *
     * @return list<array<string, mixed>>
     */
    private function activeJobs(TestRun $run): array
    {
        app(JobService::class)->sweep();

        return array_values(AgentJob::query()->where('test_run_id', $run->id)->whereIn('status', AgentJob::ACTIVE)->with('runner')->orderBy('id')->get()
            ->map(fn (AgentJob $j): array => [
                'number' => $j->number, 'key' => "{$run->project->code}-J{$j->number}", 'status' => $j->status, 'agent' => $j->agent,
                'runner' => $j->runner->name, 'runner_state' => $j->runner->state(), 'pending' => $j->pendingResultIds(),
            ])->all());
    }

    /**
     * Lần giao gần nhất cho đúng mục này mà không ra kết quả: hiện lý do ngay tại test case, khỏi phải đi tìm job.
     *
     * @return array{key: string, error: string|null}|null
     */
    private function failedJob(TestRun $run, TestResult $result): ?array
    {
        $job = AgentJob::query()->where('test_run_id', $run->id)->whereJsonContains('result_ids', $result->id)->latest('id')->first();

        return $job === null || $job->status !== 'failed' || ($result->executed_at !== null && $job->created_at?->lessThan($result->executed_at)) ? null
            : ['key' => "{$run->project->code}-J{$job->number}", 'error' => $job->error];
    }

    /** @return list<array<string, mixed>> */
    private function results(TestRun $run): array
    {
        return array_values($run->results()->join('test_cases', 'test_cases.id', '=', 'test_results.test_case_id')->join('modules', 'modules.id', '=', 'test_cases.module_id')
            ->leftJoin('users', 'users.id', '=', 'test_results.assignee_id')
            ->orderBy('modules.prefix')->orderByRaw('length(tc_id)')->orderBy('tc_id')->toBase()
            ->get(['test_results.id', 'tc_id', 'scenario', 'priority', 'result', 'assignee_id', 'users.name as assignee', 'is_deprecated'])
            ->map(fn ($r) => [
                'id' => (int) $r->id, 'key' => $r->tc_id, 'title' => $r->scenario, 'priority' => $r->priority, 'result' => $r->result,
                'assignee' => $r->assignee_id === null ? null : ['id' => (int) $r->assignee_id, 'name' => $r->assignee], 'deprecated' => (bool) $r->is_deprecated,
            ])->all());
    }

    /** @return array<string, mixed>|null */
    private function item(User $user, TestRun $run, string $key): ?array
    {
        $case = $key === '' ? null : TestCase::withTrashed()->where('project_id', $run->project_id)->where('tc_id', $key)->with(['requirements', 'module'])->first();
        $r = $case === null ? null : $run->results()->where('test_case_id', $case->id)->with(['executor', 'assignee', 'attachments'])->first();

        if ($case === null || $r === null) {
            return null;
        }

        $project = $run->project;
        $manage = $user->canInProject($project, 'test_run.manage');
        $access = new WorkItemAccess($user, $project);
        $bugs = WorkItem::query()->where('project_id', $project->id)->where('type', WorkItemType::Bug)
            ->whereHas('bug', fn ($q) => $q->where('test_case_id', $case->id))->with('bug')->orderByDesc('number')->limit(20)->get()
            ->each(fn (WorkItem $b) => $b->setRelation('project', $project));

        return [
            'id' => $r->id, 'key' => $case->tc_id, 'title' => $case->scenario, 'priority' => $case->priority?->value, 'deprecated' => $case->is_deprecated,
            'pre_condition' => $case->pre_condition, 'steps' => $case->steps, 'test_data' => $case->test_data, 'expected_result' => $case->expected_result,
            'requirements' => $case->req_ids ?? [], 'tags' => $case->tags ?? [],
            // phần còn lại của form sửa test case; test case đang ở thùng rác thì không mở, không sửa được
            'trashed' => $case->trashed(),
            'edit' => $case->trashed() || ! $user->can('editTestCases', $project) ? null : [
                'version' => $case->version, 'module' => $case->module->prefix, 'platform' => $case->platform->value, 'risk_level' => $case->risk_level?->value, 'automation' => $case->automation?->value,
                'auto_type' => $case->auto_type, 'round' => $case->round, 'group' => $case->group_code || $case->group_name ? ['code' => $case->group_code, 'name' => $case->group_name] : null,
                'requirements' => collect($case->req_ids ?? [])->merge($case->requirements->pluck('req_id'))->unique()->values()->map(fn (string $id) => ['key' => $id])->all(),
            ],
            // điền sẵn khi mở bug từ kết quả này
            'bug_defaults' => ['assignee_id' => ($defaults = new BugDefaults($project))->assignee($case->module_id), 'priority' => $defaults->priority($case->priority)],
            // nội dung test case đã đổi sau lúc chấm: kết quả có thể không còn đúng
            'changed_since' => $r->result !== null && $r->test_case_version !== null && $r->test_case_version !== $case->version,
            ...$this->runs->snapshot($r),
            'agent' => $r->agent, 'source' => $r->source, 'executed_by' => $r->executor?->name, 'executed_at' => $r->executed_at?->toIso8601String(), 'duration' => $r->duration_seconds,
            'assignee' => $r->assignee === null ? null : ['id' => $r->assignee->id, 'name' => $r->assignee->name],
            'attachments' => $r->attachments->map(fn (Attachment $a) => $a->present($project, $user, $manage)),
            'bugs' => $bugs->map(fn (WorkItem $b) => [
                'id' => $b->id, 'number' => $b->number, 'key' => "{$project->code}-{$b->number}", 'title' => $b->title, 'status' => $b->status, 'status_info' => $b->statuses()->info($b->status),
                'severity' => $b->bug?->severity?->value, 'closed' => $b->isClosed(), 'from_here' => $b->bug?->test_result_id === $r->id,
            ]),
            'history' => array_values(array_filter(LatestResults::history($project, $case->id, 6), fn (array $h) => $h['run'] !== $run->number)),
            'failed_job' => $this->failedJob($run, $r),
            'can' => ['create_bug' => $access->create(WorkItemType::Bug), 'retest' => $access->has('bug.close')],
        ];
    }

    /**
     * Chạy lại cho một change request: test case bị ảnh hưởng, cộng smoke của module có thay đổi.
     *
     * @return array<string, mixed>|null
     */
    private function changePreset(Project $project, int $id, Platform $platform): ?array
    {
        $change = ChangeRequest::query()->where('project_id', $project->id)->whereKey($id)->with('cases')->first();

        return $change === null ? null : [
            'name' => mb_substr("{$change->code} · {$change->title}", 0, 255), 'platform' => $platform->value,
            'test_cases' => TestCase::query()->where('project_id', $project->id)->where('platform', $platform)->where('is_deprecated', false)
                ->where(fn ($q) => $q->whereIn('tc_id', $change->cases->pluck('tc_key')->filter())
                    ->orWhere(fn ($w) => $w->where('module_id', $change->module_id)->where(fn ($s) => $s->whereJsonContains('tags', '@Smoke')->orWhereJsonContains('tags', '@smoke'))))
                ->pluck('id')->map(fn ($v) => (int) $v),
        ];
    }

    /** @return array<string, mixed>|null */
    private function preset(Request $request, Project $project): ?array
    {
        $data = $request->validate(['suite' => ['nullable', 'integer'], 'milestone' => ['nullable', 'integer'], 'change' => ['nullable', 'integer'], 'platform' => ['nullable', Rule::enum(Platform::class)]]);
        $suite = isset($data['suite']) ? TestSuite::query()->where('project_id', $project->id)->whereKey((int) $data['suite'])->first() : null;

        if (isset($data['change'], $data['platform'])) {
            return $this->changePreset($project, (int) $data['change'], Platform::from($data['platform']));
        }

        return $suite === null && ! isset($data['milestone']) ? null : [
            'milestone_id' => isset($data['milestone']) ? (int) $data['milestone'] : null,
            ...($suite === null ? [] : [
                'name' => $suite->name, 'platform' => $suite->platform->value,
                'test_cases' => $suite->testCases()->where('is_deprecated', false)->pluck('test_cases.id')->map(fn ($id) => (int) $id),
            ]),
        ];
    }

    /** @return array<string, list<mixed>> */
    private function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'module_id' => ['nullable', 'integer'],
            'milestone_id' => ['nullable', 'integer'],
            'environment' => ['nullable', 'string', 'max:500'],
            'build' => ['nullable', 'string', 'max:255'],
            'device' => ['nullable', 'string', 'max:500'],
            'note' => ['nullable', 'string', 'max:20000'],
        ];
    }

    /** @return array<string, mixed> các ô của form sửa, giá trị đang lưu */
    private static function values(TestRun $run): array
    {
        // id đang lưu, kể cả khi mốc hay module đang ở thùng rác: phục hồi mốc thì lần chạy vẫn thuộc mốc đó
        return $run->only(['name', 'environment', 'build', 'device', 'note', 'module_id', 'milestone_id']);
    }

    /** @param  array<string, mixed>  $data */
    private function checkText(Request $request, array $data): void
    {
        TicketText::check($request, array_intersect_key($data, array_flip(['name', 'environment', 'build', 'device', 'note', 'actual', 'failed_step'])));
    }
}
