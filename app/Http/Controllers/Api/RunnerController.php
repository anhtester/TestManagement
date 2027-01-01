<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AgentJob;
use App\Models\AgentJobEvent;
use App\Models\Runner;
use App\Runners\JobService;
use App\Support\MobileDevice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Cổng của tm-runner (docs/RUNNER.md): chào, hỏi việc, báo tiến độ, báo xong. Chỉ nhận token có quyền "runner".
 * Job trả về chỉ gồm mã và lựa chọn có sẵn; câu lệnh cho agent do runner tự dựng.
 */
class RunnerController extends Controller
{
    public function __construct(private JobService $jobs) {}

    /** Runner vừa mở: báo máy có gì, giành quyền giữ runner từ tiến trình cũ nếu còn. */
    public function hello(Request $request): JsonResponse
    {
        $runner = $this->runner($request, checkInstance: false);
        $data = $request->validate([
            'instance' => ['required', 'uuid'],
            'version' => ['required', 'string', 'max:20'],
            'os' => ['nullable', 'string', 'max:100'],
            'host' => ['nullable', 'string', 'max:100'],
            'agents' => ['present', 'array', 'max:10'],
            'agents.*.id' => ['required', Rule::in(array_keys((array) config('runner.agents')))],
            'agents.*.version' => ['nullable', 'string', 'max:60'],
            // từ runner 1.3.0: đăng nhập bằng gói cá nhân hay API key; không nhận email, không nhận khoá
            'agents.*.auth' => ['nullable', Rule::in(['subscription', 'api_key'])],
            'agents.*.logged_in' => ['nullable', 'boolean'],
            'workflows' => ['present', 'array', 'max:50'],
            'workflows.*' => ['string', 'max:50'],
            ...MobileDevice::rules('devices'), // từ runner 1.2.0
        ]);
        $this->jobs->runnerStarted($runner);
        $runner->update([
            ...array_diff_key($data, ['agents' => 1, 'workflows' => 1]), 'devices' => $data['devices'] ?? [], 'last_seen_at' => now(),
            'agents' => array_values(array_map(fn (array $a): array => ['id' => $a['id'], 'version' => $a['version'] ?? null, 'auth' => $a['auth'] ?? null, 'logged_in' => $a['logged_in'] ?? null], $data['agents'])),
            // workflow lạ thì bỏ qua: hệ thống chỉ giao việc trong danh sách của mình
            'workflows' => array_values(array_intersect(array_keys((array) config('runner.workflows')), $data['workflows'])),
        ]);
        $project = $runner->project;

        return response()->json(['data' => [
            'runner' => $runner->name, 'owner' => $runner->owner?->name, 'shared' => $runner->is_shared,
            'project' => ['code' => $project->code, 'name' => $project->name, 'namespace' => $project->namespace],
            'poll_seconds' => (int) config('runner.poll_seconds'),
        ]]);
    }

    public function next(Request $request): JsonResponse
    {
        $runner = $this->runner($request);
        $runner->update(['last_seen_at' => now()]);
        $claimed = $this->jobs->claim($runner);

        if ($claimed === null) {
            return response()->json(['data' => null]);
        }

        $job = $claimed['job'];
        $project = $runner->project;
        $run = $job->testRun?->setRelation('project', $project);
        $target = $job->target($project->code);

        return response()->json(['data' => [
            'key' => $job->key(), 'number' => $job->number, 'workflow' => $job->workflow, 'agent' => $job->agent, 'model' => $job->model,
            'options' => (object) ($job->options ?? []), 'timeout_minutes' => $job->timeout_minutes,
            'project' => ['code' => $project->code, 'namespace' => $project->namespace],
            'run' => $run === null ? null : ['key' => $run->key(), 'platform' => $run->platform->value,
                // job: chỉ các mục được chọn, đọc bằng tm_get_run only=job; untested: mọi mục chưa có kết quả
                'cases' => $job->result_ids === null ? 'untested' : 'job'],
            // retest-fixed-bugs có bug, review-testcases có module
            'bug' => $target === null || $target['type'] !== 'bug' ? null : ['key' => $target['key'], 'platform' => $target['platform']],
            'module' => $target === null || $target['type'] !== 'module' ? null : ['prefix' => $target['key'], 'platform' => $target['platform']],
            'mcp' => ['token' => $claimed['token']],
        ]])->header('Cache-Control', 'no-store');
    }

    public function events(Request $request, int $number): JsonResponse
    {
        $runner = $this->runner($request);
        $data = $request->validate([
            'events' => ['present', 'array', 'list', 'max:200'],
            'events.*.seq' => ['required', 'integer', 'min:1', 'max:1000000'],
            'events.*.type' => ['required', Rule::in(AgentJobEvent::TYPES)],
            'events.*.text' => ['required', 'string', 'max:20000'],
            // số giây đã trôi qua từ lúc có dòng này: không phụ thuộc đồng hồ của máy runner
            'events.*.ago' => ['nullable', 'integer', 'between:0,86400'],
        ]);
        $runner->update(['last_seen_at' => now()]);

        return response()->json(['data' => ['stop' => $this->jobs->report($this->job($runner, $number), array_values($data['events']))]]);
    }

    public function finish(Request $request, int $number): JsonResponse
    {
        $runner = $this->runner($request);
        $data = $request->validate([
            'status' => ['required', Rule::in(['done', 'failed', 'cancelled'])],
            'error' => ['nullable', Rule::in(AgentJob::RUNNER_ERRORS)],
            'message' => ['nullable', 'string', 'max:20000'],
            'summary' => ['nullable', 'string', 'max:100000'],
            'model' => ['nullable', 'string', 'max:100'],
            'usage' => ['nullable', 'array:turns,input_tokens,output_tokens,cost_usd'],
            'usage.*' => ['nullable', 'numeric', 'min:0'],
        ]);
        $runner->update(['last_seen_at' => now()]);
        $job = $this->job($runner, $number);
        $this->jobs->finish($job, $data);

        return response()->json(['data' => ['status' => $job->status]]);
    }

    private function job(Runner $runner, int $number): AgentJob
    {
        return $runner->jobs()->where('number', $number)->firstOrFail()->setRelation('project', $runner->project)->setRelation('runner', $runner);
    }

    /** Runner của token này; chủ máy phải còn quyền dùng runner. Tiến trình cũ bị thay thế thì nhận 409 và tự dừng. */
    private function runner(Request $request, bool $checkInstance = true): Runner
    {
        $user = $request->user();
        $runner = Runner::query()->where('token_id', $user->currentAccessToken()->id)->whereNull('revoked_at')->with(['project', 'owner'])->first();
        abort_if($runner === null, 403, __('jobs.fail.not_runner'));
        abort_unless($user->canInProject($runner->project, 'runner.manage'), 403, __('jobs.fail.denied'));
        abort_if($checkInstance && $request->header('X-Runner-Instance') !== $runner->instance, 409, __('jobs.fail.replaced'));

        return $runner;
    }
}
