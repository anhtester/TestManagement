<?php

namespace App\Runners;

use App\Http\Controllers\Projects\RunnerController;
use App\Models\AgentJob;
use App\Models\Project;
use App\Models\Runner;
use App\Models\TestCase;
use App\Models\TestResult;
use App\Models\TestRun;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Giao lần chạy cho runner qua REST API và MCP: AI tự tạo lần chạy rồi tự cho chạy (người dùng yêu cầu 26-12-2026).
 * Cùng luật với nút Chạy bằng AI trên web: chỉ chọn workflow và lựa chọn có sẵn, không có chỗ gửi câu lệnh.
 */
class JobGateway
{
    private const WORKFLOW = 'execute-test-cases';

    public function __construct(private JobService $jobs) {}

    /** @return list<array<string, mixed>> */
    public function runners(Project $project, User $user): array
    {
        return array_values(Runner::query()->usableBy($user, $project)->with('owner')->orderBy('name')->get()
            ->map(function (Runner $r) use ($user): array {
                $props = RunnerController::props($r, $user);

                return [...array_intersect_key($props, array_flip(['id', 'name', 'owner', 'mine', 'shared', 'state', 'workflows', 'devices'])), 'agents' => $r->agentIds()];
            })->all());
    }

    /**
     * Không nêu runner, agent thì lấy máy đang mở của chính mình trước.
     *
     * @param  array<string, mixed>  $input
     */
    public function start(Project $project, User $user, array $input): AgentJob
    {
        $data = Validator::make($input, [
            'run' => ['required', 'string', 'max:120'],
            'cases' => ['nullable', Rule::in(JobService::SCOPES)],
            'tc_ids' => ['nullable', 'array', 'list', 'min:1', 'max:200'], 'tc_ids.*' => ['string', 'max:60'],
            'runner_id' => ['nullable', 'integer'],
            'agent' => ['nullable', Rule::in(array_keys((array) config('runner.agents')))],
            'model' => ['nullable', 'string', 'max:100'],
            'timeout_minutes' => ['nullable', 'integer', Rule::in(config('runner.timeouts'))],
            'options' => ['nullable', 'array'],
            'on_limit' => ['nullable', Rule::in(AgentJob::ON_LIMIT)],
        ])->validate();
        $run = TestRun::query()->forKey($project, $data['run'])->firstOrFail()->setRelation('project', $project);
        $runner = isset($data['runner_id'])
            ? Runner::query()->usableBy($user, $project)->whereKey((int) $data['runner_id'])->first() : $this->pick($project, $user);

        if ($runner === null) {
            throw ValidationException::withMessages(['runner_id' => __(isset($data['runner_id']) ? 'jobs.fail.runner' : ($project->runner_mode === 'shared' ? 'jobs.fail.no_shared_runner' : 'jobs.fail.no_runner'))]);
        }

        return $this->jobs->create($project, $user, $run, [
            'workflow' => self::WORKFLOW, 'runner_id' => $runner->id, 'agent' => $data['agent'] ?? $runner->agentIds()[0] ?? '', 'model' => $data['model'] ?? null,
            'timeout_minutes' => $data['timeout_minutes'] ?? 120, 'options' => $data['options'] ?? [], 'on_limit' => $data['on_limit'] ?? null,
            ...(isset($data['tc_ids']) ? ['result_ids' => $this->results($run, $data['tc_ids'])] : ['cases' => $data['cases'] ?? 'untested']),
        ]);
    }

    public function find(Project $project, string $key): AgentJob
    {
        $this->jobs->sweep();
        $number = preg_match('/^(?:'.preg_quote($project->code, '/').'-J)?(\d{1,9})$/i', $key, $m) === 1 ? (int) $m[1] : 0;

        return AgentJob::query()->where('project_id', $project->id)->where('number', $number)->with(['runner', 'testRun', 'workItem', 'module', 'next'])->firstOrFail()->setRelation('project', $project);
    }

    /** @return array<string, mixed> */
    public static function present(AgentJob $job): array
    {
        $target = $job->target($job->project->code);
        $left = $job->pendingResultIds();

        return [
            'key' => $job->key(), 'status' => $job->status, 'error' => $job->error, 'message' => $job->message, 'workflow' => $job->workflow,
            'target' => $target === null ? null : $target['key'], 'agent' => $job->agent, 'model' => $job->model,
            'runner' => $job->runner->name, 'runner_state' => $job->runner->state(),
            'left' => TestCase::withTrashed()->whereIn('id', TestResult::query()->whereIn('id', $left)->select('test_case_id'))->orderBy('tc_id')->limit(200)->pluck('tc_id')->all(),
            // hết hạn mức và đã tự chuyển tài khoản: theo dõi tiếp job này
            'next' => $job->next === null ? null : "{$job->project->code}-J{$job->next->number}",
            'summary' => $job->summary, 'created_at' => $job->created_at?->toIso8601String(), 'started_at' => $job->started_at?->toIso8601String(), 'finished_at' => $job->finished_at?->toIso8601String(),
            'url' => url("/projects/{$job->project->code}/job/{$job->key()}"),
        ];
    }

    private function pick(Project $project, User $user): ?Runner
    {
        return Runner::query()->usableBy($user, $project)->get()
            ->filter(fn (Runner $r): bool => $r->agentIds() !== [] && in_array(self::WORKFLOW, $r->workflows ?? [], true))
            ->sortByDesc(fn (Runner $r): int => ($r->state() === 'online' ? 2 : 0) + ($r->user_id === $user->id ? 1 : 0))->first();
    }

    /**
     * @param  list<string>  $tcIds
     * @return list<int>
     */
    private function results(TestRun $run, array $tcIds): array
    {
        $found = $run->results()->with('testCase')->whereHas('testCase', fn ($q) => $q->whereIn('tc_id', $tcIds))->get();
        $missing = array_diff($tcIds, $found->map(fn (TestResult $r): ?string => $r->testCase?->tc_id)->all());

        if ($missing !== []) {
            throw ValidationException::withMessages(['tc_ids' => __('jobs.fail.not_in_run', ['ids' => implode(', ', array_slice($missing, 0, 10))])]);
        }

        return array_values($found->map(fn (TestResult $r): int => $r->id)->all());
    }
}
