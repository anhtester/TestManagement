<?php

namespace App\Http\Controllers\Projects;

use App\Enums\Platform;
use App\Enums\WorkItemType;
use App\Http\Controllers\Controller;
use App\Models\AgentJob;
use App\Models\AgentJobEvent;
use App\Models\IngestBatch;
use App\Models\Module;
use App\Models\Project;
use App\Models\Runner;
use App\Models\TestRun;
use App\Models\User;
use App\Models\WorkItem;
use App\Notify\NoticePresenter;
use App\Queries\AgentActivity;
use App\Runners\JobService;
use App\Support\Preferences;
use App\Support\Sort;
use App\TestRuns\TestRunService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Job giao cho agent (docs/PLAN.md mục 6.4): danh sách, theo dõi trực tiếp, huỷ, chạy tiếp; nhật ký hoạt động của agent. */
class JobController extends Controller
{
    /** Số dòng nhật ký mỗi lần trình duyệt hỏi */
    private const FEED = 500;

    public function __construct(private JobService $jobs) {}

    public function index(Request $request, Project $project): Response
    {
        $this->authorize('viewRuns', $project);
        $this->jobs->sweep();
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(AgentJob::STATUSES)],
            'agent' => ['nullable', Rule::in(array_keys((array) config('runner.agents')))],
        ]);
        $sortable = [
            'job' => 'number', 'agent' => 'agent', 'created' => 'created_at',
            'status' => Sort::rank('status', AgentJob::STATUSES),
        ];
        $page = Sort::apply(AgentJob::query(), $request, $sortable)->where('project_id', $project->id)->with(['runner', 'creator', 'testRun', 'workItem', 'module'])
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['agent'] ?? null, fn ($q, $agent) => $q->where('agent', $agent))
            ->latest('id')->paginate(Preferences::perPage($request))->withQueryString();
        $stats = TestRunService::stats(array_values(array_filter(array_map(fn (AgentJob $j) => $j->test_run_id, $page->items()))));

        return Inertia::render('projects/agents/jobs', [
            'project' => ProjectController::projectProps($project),
            'can' => ProjectController::abilities($request->user(), $project),
            'filters' => ['status' => $filters['status'] ?? '', 'agent' => $filters['agent'] ?? ''],
            'agents' => array_keys((array) config('runner.agents')),
            'statuses' => AgentJob::STATUSES,
            'jobs' => $page->through(fn (AgentJob $j) => [...$this->props($j, $project), 'stats' => $stats[$j->test_run_id] ?? null]),
        ]);
    }

    public function show(Request $request, Project $project, int $number): Response
    {
        $this->authorize('viewRuns', $project);
        $this->jobs->sweep();
        $job = $this->find($project, $number);
        NoticePresenter::markSeen($request->user(), 'agent_job_id', $job->id);

        return Inertia::render('projects/agents/job', [
            'project' => ProjectController::projectProps($project),
            'can' => ProjectController::abilities($request->user(), $project),
            'keeps' => ['queue_hours' => (int) config('runner.queue_hours'), 'event_days' => (int) config('runner.event_days')],
            ...$this->live($request->user(), $project, $job),
        ]);
    }

    /** Trình duyệt hỏi định kỳ khi job đang chạy: trạng thái, tiến độ và các dòng nhật ký mới (không cần websocket). */
    public function feed(Request $request, Project $project, int $number): JsonResponse
    {
        $this->authorize('viewRuns', $project);
        $after = (int) ($request->validate(['after' => ['nullable', 'integer', 'min:0']])['after'] ?? 0);
        $this->jobs->sweep();
        $job = $this->find($project, $number);
        $events = $job->events()->where('seq', '>', $after)->orderBy('seq')->limit(self::FEED)->get();

        return response()->json([
            ...$this->live($request->user(), $project, $job),
            'events' => $events->map(fn (AgentJobEvent $e) => ['seq' => $e->seq, 'type' => $e->type, 'text' => $e->text, 'at' => $e->at?->toIso8601String()]),
            'more' => $events->count() === self::FEED,
        ]);
    }

    /** Runner, agent, lựa chọn để giao một lần chạy; chỉ những thứ người này dùng được. */
    public function options(Request $request, Project $project): JsonResponse
    {
        $this->authorize('runJobs', $project);

        return response()->json(self::choices($request->user(), $project));
    }

    /**
     * Runner, agent, lựa chọn người này dùng được; dùng chung cho hộp giao job và hộp chạy nhanh.
     *
     * @return array<string, mixed>
     */
    public static function choices(User $user, Project $project): array
    {
        return [
            'runners' => Runner::query()->usableBy($user, $project)->with('owner')->orderBy('name')->get()
                ->map(fn (Runner $r) => RunnerController::props($r, $user)),
            'agents' => config('runner.agents'),
            'workflows' => array_map(fn (array $w) => ['target' => $w['target'], 'platforms' => $w['platforms'], 'options' => $w['options']], (array) config('runner.workflows')),
            'timeouts' => config('runner.timeouts'),
            'mode' => $project->runner_mode,
        ];
    }

    public function store(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('runJobs', $project);
        $data = $request->validate([
            ...JobService::rules(),
            // đúng một trong ba: lần chạy (cases: phạm vi, result: đúng một mục), bug, module kèm nền tảng
            'run' => ['required_without_all:bug,module', 'nullable', 'integer'],
            'cases' => ['nullable', Rule::in(JobService::SCOPES)], 'result' => ['nullable', 'integer'],
            'bug' => ['nullable', 'integer'], 'module' => ['nullable', 'string', 'max:30'],
            'platform' => ['required_with:module', 'nullable', Rule::enum(Platform::class)],
        ]);
        $target = match (true) {
            isset($data['bug']) => WorkItem::query()->where('project_id', $project->id)->where('type', WorkItemType::Bug)->where('number', $data['bug'])->firstOrFail(),
            isset($data['module']) => Module::query()->where('project_id', $project->id)->where('prefix', $data['module'])->firstOrFail(),
            default => TestRun::query()->where('project_id', $project->id)->where('number', $data['run'])->firstOrFail(),
        };
        $one = $target instanceof TestRun && isset($data['result']);
        $job = $this->jobs->create($project, $request->user(), $target->setRelation('project', $project), [...$data, ...($one ? ['result_ids' => [(int) $data['result']]] : [])]);

        // chạy một test case đang mở: ở lại trang đó, kết quả tự hiện khi agent ghi về
        return $one ? $this->stay($job) : $this->to($project, $job);
    }

    /** Giao tiếp phần chưa chạy với đúng cài đặt cũ, đứng tên người bấm. */
    public function again(Request $request, Project $project, int $number): RedirectResponse
    {
        $this->authorize('runJobs', $project);
        $old = $this->find($project, $number);
        $target = $old->testRun ?? $old->workItem ?? $old->module;
        abort_if($old->isActive() || $target === null, 409);
        // job chạy các mục được chọn: giao tiếp mục chưa kịp chạy, đã chạy hết thì chạy lại cả nhóm đó
        $picks = $old->result_ids === null ? [] : ['result_ids' => $old->pendingResultIds() ?: $old->result_ids];
        $job = $this->jobs->create($project, $request->user(), $target->setRelation('project', $project), [
            ...$picks,
            ...$old->only(['runner_id', 'platform', 'workflow', 'agent', 'options', 'timeout_minutes', 'on_limit']),
            // bỏ trống là chạy bằng model mặc định của máy, có thể đắt hơn hẳn model đã chọn (gặp khi chạy thật 25-12-2026)
            'model' => $old->pickedModel(),
        ]);

        return $this->to($project, $job);
    }

    /** Người giao huỷ job của mình; chủ máy dừng được mọi job trên máy mình; người quản lý token dừng được tất cả. */
    public function cancel(Request $request, Project $project, int $number): RedirectResponse
    {
        $this->authorize('view', $project);
        $job = $this->find($project, $number);
        abort_unless($this->mayCancel($request->user(), $project, $job), 403);
        $this->jobs->cancel($job, $request->user());

        return back();
    }

    public function activity(Request $request, Project $project): Response
    {
        $this->authorize('view', $project);
        $user = $request->user();
        // như màn Nhập dữ liệu: người duyệt lô thấy cả dự án, người khác thấy phần của token mình
        $all = $user->can('reviewBatches', $project) || $user->canInProject($project, 'batch.revert_any');
        $filters = $request->validate([
            'agent' => ['nullable', 'string', 'max:50'], 'days' => ['nullable', Rule::in(['7', '30', '90'])], 'job' => ['nullable', 'integer', 'min:1'],
        ]);
        $filters = ['agent' => $filters['agent'] ?? '', 'days' => $filters['days'] ?? '30', 'job' => (string) ($filters['job'] ?? '')];
        $activity = new AgentActivity($project, $all ? null : $user, (int) $filters['days']);

        return Inertia::render('projects/agents/activity', [
            'project' => ProjectController::projectProps($project),
            'can' => ProjectController::abilities($user, $project),
            'seesAll' => $all,
            'filters' => $filters,
            'agents' => $activity->summary(),
            'batches' => Sort::apply($activity->batches($filters['agent'], $filters['job'] === '' ? null : (int) $filters['job']), $request, [
                'time' => 'ingest_batches.id', 'agent' => Sort::blankLast('ingest_batches.agent'),
            ])->paginate(Preferences::perPage($request))->withQueryString()
                ->through(fn (IngestBatch $b) => AgentActivity::present($b)),
        ]);
    }

    private function find(Project $project, int $number): AgentJob
    {
        return AgentJob::query()->where('project_id', $project->id)->where('number', $number)
            ->with(['runner.owner', 'creator', 'canceller', 'testRun', 'workItem.bug.testCase', 'module', 'previous', 'next.runner'])->firstOrFail()->setRelation('project', $project);
    }

    private function mayCancel(User $user, Project $project, AgentJob $job): bool
    {
        return $job->created_by === $user->id || $job->runner->user_id === $user->id || $user->can('trustToken', $project);
    }

    private function toast(AgentJob $job): void
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __('jobs.toast.created', ['key' => $job->key()])]);
    }

    private function stay(AgentJob $job): RedirectResponse
    {
        $this->toast($job);

        return back();
    }

    private function to(Project $project, AgentJob $job): RedirectResponse
    {
        $this->toast($job);

        return redirect("/projects/{$project->code}/job/{$job->key()}");
    }

    /** @return array<string, mixed> */
    private function live(User $user, Project $project, AgentJob $job): array
    {
        $run = $job->testRun;

        return [
            'job' => [
                ...$this->props($job, $project),
                'options' => (object) ($job->options ?? []), 'timeout_minutes' => $job->timeout_minutes, 'message' => $job->message, 'summary' => $job->summary,
                'usage' => $job->usage, 'cancelling' => $job->status === 'running' && $job->cancel_requested_at !== null, 'cancelled_by' => $job->canceller?->name,
                'runner_state' => $job->runner->state(),
                // hết hạn mức thì tự chuyển tài khoản: job này làm tiếp job nào, job nào làm tiếp job này
                'on_limit' => $job->on_limit,
                'previous' => $job->previous === null ? null : "{$project->code}-J{$job->previous->number}",
                'next' => $job->next === null ? null : ['key' => "{$project->code}-J{$job->next->number}", 'agent' => $job->next->agent, 'runner' => $job->next->runner->name],
                // job chạy các mục được chọn: đã ghi được mấy mục
                'picks' => $job->result_ids === null ? null : ['total' => count($job->result_ids), 'left' => count($job->pendingResultIds())],
                'can' => [
                    'cancel' => $job->isActive() && $job->cancel_requested_at === null && $this->mayCancel($user, $project, $job),
                    'again' => ! $job->isActive() && $job->next === null && $job->target($project->code) !== null && $user->can('runJobs', $project)
                        && $job->runner->allows($user)
                        && ($run === null || $job->result_ids !== null || ($run->status === 'open' && $run->results()->whereNull('result')->exists())),
                ],
            ],
            'stats' => $run === null ? null : TestRunService::stats([$run->id])[$run->id],
        ];
    }

    /** @return array<string, mixed> */
    private function props(AgentJob $j, Project $project): array
    {
        return [
            'id' => $j->id, 'number' => $j->number, 'key' => "{$project->code}-J{$j->number}", 'status' => $j->status, 'error' => $j->error,
            'workflow' => $j->workflow, 'agent' => $j->agent, 'model' => $j->model, 'runner' => $j->runner->name, 'creator' => $j->creator?->name,
            'target' => $j->target($project->code),
            'created_at' => $j->created_at?->toIso8601String(), 'started_at' => $j->started_at?->toIso8601String(), 'finished_at' => $j->finished_at?->toIso8601String(),
        ];
    }
}
