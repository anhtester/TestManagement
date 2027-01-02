<?php

namespace App\Http\Controllers\Projects;

use App\Automation\AutomationService;
use App\Automation\AutomationStatus;
use App\Automation\CiFetcher;
use App\Automation\FailurePoint;
use App\Automation\ReportFile;
use App\Automation\ReportStore;
use App\Automation\RunHistory;
use App\Enums\WorkItemType;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\AutomationResult;
use App\Models\AutomationRun;
use App\Models\AutomationSource;
use App\Models\Milestone;
use App\Models\Module;
use App\Models\Project;
use App\Models\TestCase;
use App\Models\WorkItem;
use App\Notify\NoticePresenter;
use App\Queries\AutomationQuery;
use App\Support\EditGuard;
use App\Support\Preferences;
use App\Support\Search;
use App\Support\Sort;
use App\TestRuns\UploadService;
use App\WorkItems\BugDefaults;
use App\WorkItems\Mentions;
use App\WorkItems\Statuses;
use App\WorkItems\WorkItemAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Automation (docs/PLAN.md mục 4, hạng mục 9): lần chạy trên CI, trạng thái automate từng test case, test không ổn định. */
class AutomationController extends Controller
{
    public function index(Request $request, Project $project): Response
    {
        $this->authorize('viewRuns', $project);
        $filters = $this->filters($request, AutomationQuery::runRules());
        $page = Sort::apply(AutomationQuery::runs($project, $filters), $request, AutomationQuery::runSortColumns())
            ->with(['creator', 'milestone'])->paginate(Preferences::perPage($request))->withQueryString();
        $stats = AutomationStatus::stats(array_values(array_map(fn (AutomationRun $r) => $r->id, $page->items())));

        $broken = AutomationSource::query()->where('project_id', $project->id)->where('is_active', true)->whereNotNull('error')->first();

        return Inertia::render('projects/automation/index', [
            ...$this->shared($request, $project), 'filters' => $filters,
            'runs' => $page->through(fn (AutomationRun $r) => [...self::runProps($r->setRelation('project', $project)), 'stats' => $stats[$r->id]]),
            'endpoint' => url("/api/v1/projects/{$project->code}/automation"),
            // repo đang nối bị lỗi: nói ngay ở trang này, không đợi người dùng thấy thiếu kết quả
            'githubError' => $broken === null ? null : CiFetcher::text($broken->provider, "error.{$broken->error}"),
        ]);
    }

    public function cases(Request $request, Project $project): Response
    {
        $this->authorize('viewRuns', $project);
        $filters = $this->filters($request, AutomationQuery::caseRules());
        $found = AutomationQuery::cases($project, $filters);

        return Inertia::render('projects/automation/cases', [
            ...$this->shared($request, $project), 'filters' => $filters, 'summary' => $found['summary'], 'window' => AutomationStatus::WINDOW,
            'modules' => $project->modules()->has('testCases')->get()->map(fn (Module $m) => ['id' => $m->id, 'prefix' => $m->prefix, 'name' => $m->name]),
            'cases' => AutomationQuery::paginate(
                Sort::rows($found['rows'], $request, AutomationQuery::caseSortColumns()), $request->integer('page', 1), Preferences::perPage($request), $request->url(),
                array_filter([...$filters, ...$request->only(['sort', 'dir'])]),
            ),
        ]);
    }

    /** Nhiều lần chạy đặt cạnh nhau: số của từng lần và kết quả từng test case qua các lần */
    public function history(Request $request, Project $project): Response
    {
        $this->authorize('viewRuns', $project);
        $filters = $this->filters($request, RunHistory::rules());
        $runs = RunHistory::runs($project, $filters);
        $stats = AutomationStatus::stats(array_values(array_map(intval(...), $runs->modelKeys())));
        $found = RunHistory::build($project, $runs, $filters);
        $all = fn () => AutomationRun::query()->where('project_id', $project->id);

        return Inertia::render('projects/automation/history', [
            ...$this->shared($request, $project), 'filters' => $filters, 'summary' => $found['summary'], 'total' => $all()->count(),
            'range' => ['options' => RunHistory::LAST, 'default' => RunHistory::DEFAULT],
            'runs' => $runs->map(fn (AutomationRun $r) => [
                'key' => $r->setRelation('project', $project)->key(), 'name' => $r->name, 'started_at' => $r->started_at->toIso8601String(),
                'has_report' => $r->report_path !== null, 'stats' => $stats[$r->id],
            ]),
            'cases' => AutomationQuery::paginate(
                Sort::rows($found['rows'], $request, RunHistory::sortColumns()), $request->integer('page', 1), Preferences::perPage($request), $request->url(),
                array_filter([...$filters, ...$request->only(['sort', 'dir'])]),
            ),
            'modules' => $project->modules()->has('testCases')->get()->map(fn (Module $m) => ['id' => $m->id, 'prefix' => $m->prefix, 'name' => $m->name]),
            'branches' => $all()->whereNotNull('branch')->distinct()->orderBy('branch')->limit(200)->pluck('branch'),
            'milestones' => Milestone::query()->where('project_id', $project->id)->whereIn('id', $all()->whereNotNull('milestone_id')->select('milestone_id'))->orderBy('name')->get(['slug', 'name']),
        ]);
    }

    public function show(Request $request, Project $project, int $number): Response
    {
        $this->authorize('viewRuns', $project);
        $run = $this->find($project, $number)->load(['creator', 'milestone']);
        NoticePresenter::markSeen($request->user(), 'automation_run_id', $run->id);
        $filters = $this->filters($request, [
            'show' => ['nullable', Rule::in(['fail', 'flaky', 'unlinked', 'skipped', 'pass'])], 'q' => ['nullable', 'string', 'max:100'],
        ]);
        $manage = $request->user()->can('manageRuns', $project);
        $page = AutomationResult::query()->with('attachments')->where('automation_run_id', $run->id)
            ->when(in_array($filters['show'], ['fail', 'pass', 'skipped'], true), fn ($q) => $q->where('result', $filters['show']))
            ->when($filters['show'] === 'flaky', fn ($q) => $q->where('is_flaky', true))
            ->when($filters['show'] === 'unlinked', fn ($q) => $q->whereNull('tc_key'))
            ->tap(fn ($q) => Search::inDatabase($q, $filters['q'], 'title', 'tc_key', 'file'))
            ->orderByRaw("case result when 'fail' then 0 when 'pass' then 1 else 2 end")->orderByDesc('is_flaky')->orderBy('tc_key')->orderBy('id')
            ->paginate(Preferences::perPage($request))->withQueryString();
        $keys = array_values(array_filter(array_map(fn (AutomationResult $r) => $r->tc_key, $page->items())));
        $cases = TestCase::query()->where('project_id', $project->id)->whereIn('tc_id', $keys)->get()->keyBy('tc_id');
        $access = new WorkItemAccess($request->user(), $project);
        $bugs = $this->openBugs($project, array_values(array_map(intval(...), $cases->modelKeys())));
        $defaults = new BugDefaults($project);

        return Inertia::render('projects/automation/show', [
            ...$this->shared($request, $project), 'filters' => $filters, 'run' => [...self::runProps($run), 'seen' => EditGuard::marks(self::values($run))], 'stats' => AutomationStatus::stats([$run->id])[$run->id],
            'milestones' => fn () => PlanController::openMilestones($project, $run->milestone_id), 'reportMaxMb' => intdiv((int) config('uploads.report_max_kb'), 1024),
            'members' => fn () => Mentions::options($project), 'createBug' => $access->create(WorkItemType::Bug), 'keep' => ReportStore::keep(),
            'results' => $page->through(function (AutomationResult $r) use ($run, $cases, $bugs, $defaults, $project, $request, $manage): array {
                $case = $r->tc_key === null ? null : $cases->get($r->tc_key);

                return [
                    ...$r->only(['id', 'title', 'file', 'variant', 'params', 'result', 'failure_type', 'retries', 'is_flaky', 'duration_ms', 'step']), 'key' => $r->tc_key,
                    'error' => FailurePoint::withoutCode($r->error), 'trace' => FailurePoint::withoutCode($r->trace), 'point' => FailurePoint::of($r, $run),
                    'known' => $case !== null, 'scenario' => $case?->scenario, 'deprecated' => $case !== null && $case->is_deprecated,
                    'case' => $case === null || $r->result !== 'fail' ? null : ['id' => $case->id, 'priority' => $defaults->priority($case->priority), 'assignee_id' => $defaults->assignee($case->module_id), 'steps' => $case->steps, 'expected' => $case->expected_result],
                    'bugs' => $case === null ? [] : $bugs[$case->id] ?? [],
                    'evidence' => $r->attachments->map(fn (Attachment $a) => $a->present($project, $request->user(), $manage))->all(),
                ];
            }),
        ]);
    }

    /** Người dùng tải file kết quả lên, khi CI chưa gửi tự động */
    public function store(Request $request, Project $project, AutomationService $service, UploadService $uploads): RedirectResponse
    {
        $this->authorize('manageRuns', $project);
        $uploads->receive($request, $project, [$request->input('upload')], 'file', many: false);
        $data = $request->validate(AutomationService::rules());
        set_time_limit(300);
        $report = new ReportFile((string) $request->file('file')->getRealPath(), $request->file('file')->getClientOriginalName(), $project->code);
        $done = $service->store($project, $request->user(), $report, array_diff_key($data, ['file' => 1]));

        if ($done['run'] === null) {
            return back()->withErrors(['file' => $done['batch']?->items()->value('message') ?? __('automation.error.no_tests')]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('automation.toast.received', ['key' => $done['run']->key(), 'count' => count($report->tests)])]);

        return redirect("/projects/{$project->code}/automation/{$done['run']->key()}");
    }

    /** Gắn mốc release, link report nằm ở nơi khác */
    public function update(Request $request, Project $project, int $number): RedirectResponse
    {
        $this->authorize('manageRuns', $project);
        $run = $this->find($project, $number);
        EditGuard::merge($request, self::values($run), $run->key(), $run->updated_by);
        $data = $request->validate([
            // mốc đang gắn mà nằm ở thùng rác thì giữ: phục hồi mốc thì lần chạy vẫn thuộc mốc đó
            'milestone_id' => ['sometimes', 'nullable', 'integer', ...($run->milestone_id !== null && $request->integer('milestone_id') === $run->milestone_id ? []
                : [Rule::exists('milestones', 'id')->where('project_id', $project->id)->whereNull('deleted_at')])],
            'report_url' => ['sometimes', 'nullable', 'url:http,https', 'max:500'],
        ]);
        $run->fill($data)->forceFill(['updated_by' => $request->user()->id])->save();
        Inertia::flash('toast', ['type' => 'success', 'message' => __('automation.toast.saved', ['key' => $run->key()])]);

        return back();
    }

    public function destroy(Request $request, Project $project, int $number): RedirectResponse
    {
        $this->authorize('manageRuns', $project);
        $run = $this->find($project, $number);
        $run->moveToTrash($request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('runs.toast.deleted', ['key' => $run->key()])]);

        return redirect("/projects/{$project->code}/automation");
    }

    /** @return array<string, mixed> */
    private static function values(AutomationRun $r): array
    {
        return ['milestone_id' => $r->milestone_id, 'report_url' => $r->report_url];
    }

    /** @return array<string, mixed> */
    public static function runProps(AutomationRun $r): array
    {
        return [
            ...$r->only(['id', 'number', 'external_code', 'name', 'format', 'branch', 'commit', 'build', 'environment', 'device', 'ci_url', 'report_url', 'report_size', 'duration_ms', 'source']),
            'key' => $r->key(), 'platform' => $r->platform?->value, 'creator' => $r->creator?->name,
            'has_report' => $r->report_path !== null, 'report_pruned' => $r->report_path === null && $r->report_pruned_at !== null,
            'milestone' => $r->milestone === null ? null : $r->milestone->only(['id', 'slug', 'name']), 'started_at' => $r->started_at->toIso8601String(),
        ];
    }

    /**
     * Bug đang mở của các test case, để không mở trùng.
     *
     * @param  list<int>  $caseIds
     * @return array<int, list<array{number: int, key: string, title: string}>>
     */
    private function openBugs(Project $project, array $caseIds): array
    {
        $bugs = [];
        $query = WorkItem::query()->where('project_id', $project->id)->where('type', WorkItemType::Bug)
            ->whereHas('bug', fn ($q) => $q->whereIn('test_case_id', $caseIds))->with('bug')->orderByDesc('number');
        Statuses::whereClosed($query, false);

        foreach ($query->limit(200)->get() as $bug) {
            $bugs[(int) $bug->bug?->test_case_id][] = ['number' => $bug->number, 'key' => "{$project->code}-{$bug->number}", 'title' => $bug->title];
        }

        return $bugs;
    }

    private function find(Project $project, int $number): AutomationRun
    {
        return AutomationRun::query()->where('project_id', $project->id)->where('number', $number)->firstOrFail()->setRelation('project', $project);
    }

    /**
     * @param  array<string, list<mixed>>  $rules
     * @return array<string, string>
     */
    private function filters(Request $request, array $rules): array
    {
        $data = $request->validate([...$rules, 'page' => ['nullable', 'integer', 'min:1', 'max:100000']]);
        unset($data['page']);

        return array_map(fn ($v) => (string) $v, [...array_fill_keys(array_keys($rules), ''), ...array_filter($data, fn ($v) => $v !== null)]);
    }

    /** @return array<string, mixed> */
    private function shared(Request $request, Project $project): array
    {
        return ['project' => ProjectController::projectProps($project), 'can' => ProjectController::abilities($request->user(), $project)];
    }
}
