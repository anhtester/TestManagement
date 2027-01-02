<?php

namespace App\Runners;

use App\Enums\TestOutcome;
use App\Ingest\SecretScanner;
use App\Models\AgentJob;
use App\Models\AgentJobEvent;
use App\Models\ApiToken;
use App\Models\BugRetest;
use App\Models\IngestBatch;
use App\Models\Module;
use App\Models\Project;
use App\Models\Runner;
use App\Models\TestCase;
use App\Models\TestRun;
use App\Models\User;
use App\Models\WorkItem;
use App\Notifications\AgentJobNotification;
use App\TestRuns\TestRunService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Hàng đợi job giao cho agent (docs/PLAN.md mục 6.4): giao từ web, runner nhận, báo tiến độ, kết thúc, huỷ.
 * Không cần websocket hay worker: runner tự hỏi việc, job treo được dọn mỗi khi có người xem hoặc cron chạy.
 */
class JobService
{
    /** Bản runner đầu tiên biết chạy đúng danh sách test case được chọn; bản cũ hơn sẽ chạy mọi mục chưa có kết quả */
    private const PICKS_SINCE = '1.2.0';

    /** Phạm vi chạy trong một lần chạy */
    public const SCOPES = ['untested', 'failed', 'all'];

    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        return [
            'runner_id' => ['required', 'integer'],
            'workflow' => ['required', Rule::in(array_keys((array) config('runner.workflows')))],
            'agent' => ['required', Rule::in(array_keys((array) config('runner.agents')))],
            'model' => ['nullable', 'string', 'max:100'],
            'timeout_minutes' => ['required', 'integer', Rule::in(config('runner.timeouts'))],
            'options' => ['nullable', 'array'],
            'on_limit' => ['nullable', Rule::in(AgentJob::ON_LIMIT)],
        ];
    }

    /**
     * Giao job cho một runner. Chỉ nhận giá trị có trong danh sách của config/runner.php.
     *
     * @param  array<string, mixed>  $data  đã qua rules(); với lần chạy: cases (SCOPES) hoặc result_ids (đúng các mục này)
     */
    public function create(Project $project, User $user, TestRun|WorkItem|Module $target, array $data): AgentJob
    {
        $workflow = (array) config("runner.workflows.{$data['workflow']}");
        [$kind, $column] = match (true) {
            $target instanceof TestRun => ['run', 'test_run_id'],
            $target instanceof WorkItem => ['bug', 'work_item_id'],
            default => ['module', 'module_id'],
        };
        $platform = match (true) {
            $target instanceof TestRun => $target->platform->value,
            $target instanceof WorkItem => ($target->bug->platform ?? $target->bug?->testCase?->platform)?->value,
            default => $data['platform'] ?? null,
        };
        $runner = Runner::query()->usableBy($user, $project)->whereKey((int) $data['runner_id'])->first() ?? $this->fail('runner_id', 'jobs.fail.runner');
        $given = (array) ($data['options'] ?? []);
        $options = [];

        foreach ($workflow['options'] as $name => $values) {
            $options[$name] = $given[$name] ?? $values[0];

            if (! in_array($options[$name], $values, true)) {
                $this->fail('options', 'jobs.fail.option');
            }
        }

        $picks = $target instanceof TestRun ? $this->picks($target, $data) : null;
        $wanted = ! $target instanceof TestRun ? [] : ($picks ?? $target->results()->whereNull('result')->whereHas('testCase', TestRunService::inUse(...))->pluck('id')->map(fn ($id): int => (int) $id)->all());

        $problem = match (true) {
            array_diff_key($given, $options) !== [] => ['options', 'jobs.fail.option'],
            ! in_array($data['agent'], $runner->agentIds(), true) => ['agent', 'jobs.fail.agent'],
            ! in_array($data['workflow'], $runner->workflows ?? [], true) => ['workflow', 'jobs.fail.workflow'],
            ($data['model'] ?? null) !== null && ! in_array($data['model'], (array) config("runner.agents.{$data['agent']}"), true) => ['model', 'jobs.fail.model'],
            $workflow['target'] !== $kind => ['workflow', 'jobs.fail.workflow'],
            $platform === null => ['workflow', 'jobs.fail.bug_platform'],
            ! in_array($platform, $workflow['platforms'], true) => ['workflow', 'jobs.fail.platform'],
            $target instanceof TestRun && $wanted === [] => ['workflow', ($data['cases'] ?? 'untested') === 'untested' ? 'jobs.fail.nothing_left' : 'jobs.fail.no_picks'],
            $picks !== null && version_compare($runner->version ?? '0', self::PICKS_SINCE, '<') => ['runner_id', 'jobs.fail.old_runner'],
            $target instanceof Module && ! TestCase::query()->where('module_id', $target->id)->where('platform', $platform)->where('is_deprecated', false)->exists() => ['workflow', 'jobs.fail.no_cases'],
            default => null,
        };

        if ($problem !== null) {
            $this->fail(...$problem);
        }

        return DB::transaction(function () use ($project, $user, $target, $column, $platform, $runner, $data, $options, $picks, $wanted): AgentJob {
            // khoá dòng project: hai người giao cùng lúc không trùng số, không có hai job cho một mục
            $number = (int) DB::table('projects')->where('id', $project->id)->lockForUpdate()->value('next_job_number');

            $active = AgentJob::query()->where($column, $target->id)->where('workflow', $data['workflow'])
                ->when($target instanceof Module, fn ($q) => $q->where('platform', $platform))->whereIn('status', AgentJob::ACTIVE)->get();

            // cùng một lần chạy vẫn giao thêm được, miễn không có test case nào nằm trong hai job
            if ($target instanceof TestRun ? $active->contains(fn (AgentJob $j) => array_intersect($j->pendingResultIds(), $wanted) !== []) : $active->isNotEmpty()) {
                $this->fail('workflow', 'jobs.fail.busy');
            }

            DB::table('projects')->where('id', $project->id)->update(['next_job_number' => $number + 1]);
            $job = AgentJob::query()->create([
                'project_id' => $project->id, 'number' => $number, 'runner_id' => $runner->id, $column => $target->id, 'result_ids' => $picks, 'platform' => $platform, 'created_by' => $user->id,
                'workflow' => $data['workflow'], 'agent' => $data['agent'], 'model' => $data['model'] ?? null, 'options' => $options,
                'timeout_minutes' => (int) $data['timeout_minutes'], 'on_limit' => $data['on_limit'] ?? AgentJob::ON_LIMIT[0], 'previous_id' => $data['previous_id'] ?? null,
            ])->setRelation('project', $project);
            $this->log($job, $user, 'job_created', ['runner' => $runner->name, 'agent' => $job->agent, 'run' => $job->target($project->code)['key'] ?? null, 'workflow' => $job->workflow,
                ...($picks === null ? [] : ['count' => count($picks)])]);

            return $job;
        });
    }

    /**
     * Các mục phải chạy khi không phải kiểu "mọi mục chưa có kết quả". Lần chạy đã kết thúc vẫn chạy lại được từng mục hay cả bộ
     * mà không phải mở lại: token của job chỉ ghi vào đúng các mục này.
     *
     * @param  array<string, mixed>  $data
     * @return list<int>|null
     */
    private function picks(TestRun $run, array $data): ?array
    {
        $scope = $data['cases'] ?? 'untested';
        $ids = $data['result_ids'] ?? null;

        if ($ids === null && $scope === 'untested' && $run->status !== 'done') {
            return null;
        }

        $query = $run->results()->whereHas('testCase', TestRunService::inUse(...));
        match (true) {
            $ids !== null => $query->whereIn('id', $ids),
            $scope === 'failed' => $query->whereIn('result', [TestOutcome::Fail, TestOutcome::Blocked]),
            $scope === 'untested' => $query->whereNull('result'),
            default => null,
        };

        return array_values(array_map(intval(...), $query->orderBy('id')->pluck('id')->all()));
    }

    /** Runner vừa mở lại: job cũ của nó không còn tiến trình nào chạy nữa. */
    public function runnerStarted(Runner $runner): void
    {
        foreach ($runner->jobs()->where('status', 'running')->get() as $job) {
            $job->cancel_requested_at !== null ? $this->close($job, 'cancelled') : $this->close($job, 'failed', 'runner_restarted');
        }
    }

    /**
     * Runner nhận job kế tiếp. Token của job chỉ có trong phản hồi này, mang quyền của người giao và hết hạn cùng job.
     *
     * @return array{job: AgentJob, token: string}|null
     */
    public function claim(Runner $runner): ?array
    {
        $this->sweep();

        do {
            $claimed = DB::transaction(fn (): ?array => $this->claimOne($runner));
        } while ($claimed !== null && $claimed['token'] === null); // job không chạy được nữa: đã đóng, xem job sau

        return $claimed === null ? null : ['job' => $claimed['job'], 'token' => (string) $claimed['token']];
    }

    /** @return array{job: AgentJob, token: string|null}|null */
    private function claimOne(Runner $runner): ?array
    {
        Runner::query()->whereKey($runner->id)->lockForUpdate()->first();

        // mỗi runner một việc một lúc: trình duyệt, thiết bị chỉ có một
        if ($runner->jobs()->where('status', 'running')->exists()) {
            return null;
        }

        $job = $runner->jobs()->where('status', 'queued')->orderBy('id')->lockForUpdate()->first();

        if ($job === null) {
            return null;
        }

        $creator = $job->creator;
        $run = $job->testRun;

        // quyền có thể đã đổi từ lúc giao tới lúc chạy
        if ($creator === null || $creator->isDisabled() || ! $creator->canInProject($job->project_id, 'runner.manage')
            || ! $creator->canInProject($job->project_id, 'test_run.manage') || ! $runner->allows($creator)) {
            // chế độ mặc định vẫn cho chạy thì lý do là Project Manager vừa đổi chế độ tài khoản, không phải mất quyền
            $mode = $creator !== null && ! $runner->allows($creator) && ($runner->is_shared || $runner->user_id === $creator->id);
            $this->close($job, 'failed', $mode ? 'account_mode' : 'no_permission');

            return ['job' => $job, 'token' => null];
        }

        if ($job->testRun === null && ($job->workItem ?? $job->module) === null || $job->workflow === 'execute-test-cases' && $run === null) {
            $this->close($job, 'failed', $job->workflow === 'execute-test-cases' ? 'run_closed' : 'target_gone');

            return ['job' => $job, 'token' => null];
        }

        if ($run?->status === 'done' && $job->result_ids === null) {
            $this->close($job, 'failed', 'run_closed');

            return ['job' => $job, 'token' => null];
        }

        $plain = $creator->generateTokenString();
        $token = $creator->tokens()->create([
            'project_id' => $job->project_id, 'kind' => 'job', 'name' => $job->key(), 'agent' => $job->agent, 'token' => hash('sha256', $plain),
            'abilities' => ApiToken::ABILITIES, 'expires_at' => now()->addMinutes($job->timeout_minutes + 10),
        ]);
        $job->update(['status' => 'running', 'token_id' => $token->id, 'started_at' => now(), 'heartbeat_at' => now()]);
        $this->log($job, $runner->owner, 'job_started', ['runner' => $runner->name]);

        return ['job' => $job, 'token' => $token->id.'|'.$plain];
    }

    /**
     * Ghi nhật ký chạy, đồng thời báo job còn sống. Trả về true khi runner phải dừng job.
     *
     * @param  list<array{seq: int, type: string, text: string, ago?: int|null}>  $events
     */
    public function report(AgentJob $job, array $events): bool
    {
        if ($job->status !== 'running') {
            return true;
        }

        $room = max(0, (int) config('runner.max_events') - $job->event_count);
        $rows = array_map(fn (array $e): array => [
            'agent_job_id' => $job->id, 'seq' => $e['seq'], 'type' => $e['type'], 'text' => self::clean($e['text'], 4000), 'at' => now()->subSeconds((int) ($e['ago'] ?? 0)),
        ], array_slice($events, 0, $room));
        $added = $rows === [] ? 0 : AgentJobEvent::query()->insertOrIgnore($rows);
        $job->update(['heartbeat_at' => now(), 'event_count' => $job->event_count + $added]);

        return $job->cancel_requested_at !== null;
    }

    /**
     * Runner báo job xong. Gửi lại lần nữa thì không đổi gì.
     *
     * @param  array<string, mixed>  $data  status, error, message, summary, model, usage
     */
    public function finish(AgentJob $job, array $data): void
    {
        if ($job->status !== 'running') {
            return;
        }

        $job->fill([
            'summary' => isset($data['summary']) ? self::clean($data['summary'], 20000) : null,
            'message' => isset($data['message']) ? self::clean($data['message'], 2000) : null,
            'model' => $data['model'] ?? $job->model, 'usage' => $data['usage'] ?? null,
        ]);
        // người dùng đã bấm huỷ thì agent dừng kiểu gì cũng là huỷ, trừ khi nó kịp làm xong
        $status = $job->cancel_requested_at !== null && $data['status'] !== 'done' ? 'cancelled' : $data['status'];
        $error = $status === 'failed' ? ($data['error'] ?? 'agent_error') : null;

        // agent nói đã xong nhưng quên hoặc không ghi được kết quả: bug vẫn như cũ, báo "xong" là người giao tưởng đã retest (25-12-2026)
        if ($status === 'done' && $job->workflow === 'retest-fixed-bugs' && ! $this->retested($job)) {
            [$status, $error] = ['failed', 'no_result'];
        }

        // không ghi kết quả nào mà vẫn còn mục phải chạy; người khác đã chấm hết trong lúc đó thì vẫn là xong
        if ($status === 'done' && $job->workflow === 'execute-test-cases' && $job->recordedCount() === 0 && $job->pendingResultIds() !== []) {
            [$status, $error] = ['failed', 'no_result'];
        }

        if ($status === 'failed' && $error === 'usage_limit' && $job->on_limit === 'next') {
            $this->closeAndContinue($job);

            return;
        }

        $this->close($job, $status, $error, $job->runner->owner);
    }

    /** Hết hạn mức: đóng job, giao phần còn lại cho tài khoản kế tiếp. Chuyển được thì không báo hỏng, người giao nhận tin khi job cuối xong. */
    private function closeAndContinue(AgentJob $job): void
    {
        DB::transaction(function () use ($job): void {
            if ($this->close($job, 'failed', 'usage_limit', $job->runner->owner, notify: false) && $this->continueElsewhere($job) === null) {
                $this->notify($job);
            }
        });
    }

    /**
     * Tài khoản kế tiếp: agent khác trên chính máy đó trước, rồi máy của người giao, rồi máy dùng chung; chỉ máy đang mở và đúng
     * chế độ tài khoản của dự án. Điều khoản của nhà cung cấp AI không cho lách hạn mức hay dùng tài khoản của người khác, nên không
     * chuyển từ gói cá nhân này sang gói cá nhân khác của cùng một agent, và máy của người khác chỉ dùng khi agent chạy bằng API key.
     */
    private function continueElsewhere(AgentJob $job): ?AgentJob
    {
        $creator = $job->creator;
        $target = $job->testRun ?? $job->workItem ?? $job->module;

        if ($creator === null || $target === null || $this->nothingLeft($job)) {
            return null;
        }

        $tried = collect();

        for ($step = $job; $step !== null; $step = $step->previous) {
            $tried->push($step);
        }

        $options = Runner::query()->usableBy($creator, $job->project)->orderBy('name')->orderBy('id')->get()
            ->filter(fn (Runner $r): bool => $r->state() === 'online')
            ->sortBy(fn (Runner $r): int => match (true) {
                $r->id === $job->runner_id => 0,
                $r->user_id === $creator->id => 1,
                default => 2,
            })
            ->flatMap(fn (Runner $r) => array_map(fn (array $a): array => [$r, $a], $r->agents ?? []))
            ->filter(function (array $option) use ($creator, $tried): bool {
                [$runner, $agent] = $option;
                $same = $tried->where('agent', $agent['id']);

                return ($agent['logged_in'] ?? true) && ($runner->usesApiKey($agent['id'])
                    ? ! $same->contains('runner_id', $runner->id)
                    : $runner->user_id === $creator->id && $same->every(fn (AgentJob $j): bool => $j->runner->usesApiKey($j->agent)));
            });

        foreach ($options as [$runner, $agent]) {
            try {
                return $this->create($job->project, $creator, $target->setRelation('project', $job->project), [
                    ...$job->only(['platform', 'workflow', 'options', 'timeout_minutes', 'on_limit']),
                    ...($job->result_ids === null ? [] : ['result_ids' => $job->pendingResultIds()]),
                    'runner_id' => $runner->id, 'agent' => $agent['id'], 'model' => $agent['id'] === $job->agent ? $job->pickedModel() : null, 'previous_id' => $job->id,
                ]);
            } catch (ValidationException) {
                continue; // máy này không chạy được việc này (thiếu workflow, runner bản cũ): thử tài khoản sau
            }
        }

        return null;
    }

    /** Agent dừng vì hết hạn mức sau khi đã ghi đủ kết quả: giao lại chỉ làm thêm lần nữa */
    private function nothingLeft(AgentJob $job): bool
    {
        return match (true) {
            $job->test_run_id !== null => $job->pendingResultIds() === [],
            $job->work_item_id !== null => $this->retested($job),
            default => IngestBatch::query()->where('token_id', $job->token_id)->exists(),
        };
    }

    /** Job này đã ghi kết quả retest cho bug của nó chưa: nhận ra bằng token riêng của job */
    private function retested(AgentJob $job): bool
    {
        return BugRetest::query()->where('work_item_id', $job->work_item_id)
            ->whereIn('ingest_batch_id', IngestBatch::query()->where('token_id', $job->token_id)->select('id'))->exists();
    }

    /** Huỷ: job đang chờ dừng ngay; job đang chạy thì runner dừng agent ở lần báo tiến độ kế tiếp. */
    public function cancel(AgentJob $job, User $user): void
    {
        DB::transaction(function () use ($job, $user): void {
            $job = AgentJob::query()->whereKey($job->id)->lockForUpdate()->firstOrFail();

            if (! $job->isActive()) {
                return;
            }

            if ($job->cancel_requested_at === null) {
                $job->update(['cancel_requested_at' => now(), 'cancelled_by' => $user->id]);
                $this->log($job, $user, 'job_cancelled');
            }

            // không có runner nào để chờ thì đóng luôn
            if ($job->status === 'queued' || $job->runner->state() !== 'online') {
                $this->close($job, 'cancelled', log: false);
            }
        });
    }

    /**
     * Kết thúc job, cho token của job hết hạn, báo cho người giao. Runner báo xong đúng lúc việc nền dọn job quá hạn thì chỉ
     * nơi tới trước được ghi: không đóng hai lần, không báo hai lần.
     *
     * @return bool false: job đã kết thúc từ trước
     */
    public function close(AgentJob $job, string $status, ?string $error = null, ?User $by = null, bool $log = true, bool $notify = true): bool
    {
        return DB::transaction(function () use ($job, $status, $error, $by, $log, $notify): bool {
            $current = AgentJob::query()->whereKey($job->id)->lockForUpdate()->first();

            if ($current === null || ! $current->isActive()) {
                return false;
            }

            $job->fill(['status' => $status, 'error' => $error, 'finished_at' => now()])->save();
            // hết hạn chứ không thu hồi: việc agent đã ghi vẫn nguyên giá trị
            $job->token?->update(['expires_at' => now()]);

            if ($log) {
                $this->log($job, $by, 'job_finished', array_filter(['status' => $status, 'reason' => $error, 'model' => $job->model]));
            }

            if ($status !== 'cancelled' && $notify) {
                $this->notify($job);
            }

            return true;
        });
    }

    private function notify(AgentJob $job): void
    {
        $creator = $job->creator;

        if ($creator !== null && ! $creator->isDisabled() && $creator->wantsNotification('job_finished')) {
            $creator->notify(new AgentJobNotification($job));
        }
    }

    /** Dọn job treo: runner mất kết nối giữa chừng, quá giờ, hoặc xếp hàng quá lâu. */
    public function sweep(): int
    {
        $lost = now()->subMinutes((int) config('runner.lost_minutes'));
        $count = 0;

        foreach (AgentJob::query()->where('status', 'running')->with(['creator', 'token'])->get() as $job) {
            $overdue = $job->started_at?->addMinutes($job->timeout_minutes + 10)->isPast() ?? false;

            if ($overdue || $job->heartbeat_at === null || $job->heartbeat_at->lessThan($lost)) {
                $count += (int) ($job->cancel_requested_at !== null ? $this->close($job, 'cancelled') : $this->close($job, 'failed', $overdue ? 'timeout' : 'runner_lost'));
            }
        }

        foreach (AgentJob::query()->where('status', 'queued')->where('created_at', '<', now()->subHours((int) config('runner.queue_hours')))->with('creator')->get() as $job) {
            $count += (int) $this->close($job, 'failed', 'queue_expired');
        }

        return $count;
    }

    /** Xoá nhật ký chạy đã quá hạn giữ; job và audit log vẫn còn. */
    public function prune(): int
    {
        return AgentJobEvent::query()->whereIn('agent_job_id', AgentJob::query()
            ->where('finished_at', '<', now()->subDays((int) config('runner.event_days')))->select('id'))->delete();
    }

    /** Chữ do agent sinh ra: che bí mật, bỏ ký tự điều khiển, giới hạn độ dài */
    private static function clean(string $text, int $max): string
    {
        $text = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', mb_scrub($text));

        return mb_substr(SecretScanner::redact($text), 0, $max);
    }

    /** @param  array<string, mixed>  $extra */
    private function log(AgentJob $job, ?User $user, string $event, array $extra = []): void
    {
        activity('runner')->causedBy($user)->performedOn($job)->event($event)->withProperties(['name' => $job->key(), ...$extra])->log($event);
    }

    private function fail(string $field, string $key): never
    {
        throw ValidationException::withMessages([$field => __($key)]);
    }
}
