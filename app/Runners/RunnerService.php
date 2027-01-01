<?php

namespace App\Runners;

use App\Models\AgentJob;
use App\Models\ApiToken;
use App\Models\Project;
use App\Models\Runner;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Đăng ký, gỡ runner. Token runner chỉ có quyền "runner": hỏi việc và báo tiến độ, không đọc được dữ liệu dự án. */
class RunnerService
{
    public function __construct(private JobService $jobs) {}

    /** @return array{runner: Runner, token: string} token chỉ có ở đây, hệ thống giữ bản băm */
    public function register(Project $project, User $user, string $name, bool $shared): array
    {
        return DB::transaction(function () use ($project, $user, $name, $shared): array {
            [$token, $plain] = $this->issue($project, $user, $name);
            $runner = Runner::query()->create(['project_id' => $project->id, 'user_id' => $user->id, 'token_id' => $token->id, 'name' => $name, 'is_shared' => $shared]);
            $this->log($runner, $user, 'runner_created', ['shared' => $shared]);

            return ['runner' => $runner, 'token' => $plain];
        });
    }

    /** Lộ token, hết hạn hoặc chuyển máy: token cũ hết tác dụng ngay. */
    public function renewToken(Runner $runner, User $user): string
    {
        return DB::transaction(function () use ($runner, $user): string {
            $runner->token?->update(['revoked_at' => now(), 'revoked_by' => $user->id]);
            [$token, $plain] = $this->issue($runner->project, $runner->owner ?? $user, $runner->name);
            $runner->update(['token_id' => $token->id, 'last_seen_at' => null]);
            $this->log($runner, $user, 'runner_token_renewed');

            return $plain;
        });
    }

    public function update(Runner $runner, User $user, string $name, bool $shared): void
    {
        $runner->fill(['name' => $name, 'is_shared' => $shared]);

        if ($runner->isDirty()) {
            $runner->save();
            $this->log($runner, $user, 'runner_updated', ['shared' => $shared]);
        }
    }

    /** Gỡ runner: token hết tác dụng, job đang chờ và đang chạy của nó dừng lại. Lịch sử job giữ nguyên. */
    public function revoke(Runner $runner, User $user): void
    {
        DB::transaction(function () use ($runner, $user): void {
            $runner->update(['revoked_at' => now()]);
            $runner->token?->update(['revoked_at' => now(), 'revoked_by' => $user->id]);
            $this->log($runner, $user, 'runner_revoked');

            foreach ($runner->jobs()->whereIn('status', AgentJob::ACTIVE)->get() as $job) {
                $this->jobs->close($job, 'failed', 'runner_removed', $user);
            }
        });
    }

    /** @return array{ApiToken, string} */
    private function issue(Project $project, User $user, string $name): array
    {
        $plain = $user->generateTokenString();
        $token = $user->tokens()->create([
            'project_id' => $project->id, 'kind' => 'runner', 'name' => $name, 'token' => hash('sha256', $plain),
            'abilities' => ['runner'], 'expires_at' => now()->addDays((int) config('runner.token_days')),
        ]);

        return [$token, $token->id.'|'.$plain];
    }

    /** @param  array<string, mixed>  $extra */
    private function log(Runner $runner, User $user, string $event, array $extra = []): void
    {
        activity('runner')->causedBy($user)->performedOn($runner)->event($event)->withProperties(['name' => $runner->name, ...$extra])->log($event);
    }
}
