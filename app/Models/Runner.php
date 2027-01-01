<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Runner: chương trình tm-runner trên máy tester, hỏi việc và gọi agent CLI (docs/PLAN.md mục 6.4). Agent chạy bằng
 * tài khoản AI của chủ máy; hệ thống không giữ credential nào của agent.
 *
 * @property int $id
 * @property int $project_id
 * @property int|null $user_id trống khi chủ máy đã xoá tài khoản (runner đã gỡ, lịch sử job còn)
 * @property int|null $token_id
 * @property string $name
 * @property bool $is_shared
 * @property list<array{id: string, version: string|null, auth?: string|null, logged_in?: bool|null}>|null $agents auth: subscription (gói cá nhân) | api_key; null là không rõ
 * @property list<array{os: string, name: string, version?: string|null, kind?: string|null, cloud?: string|null}>|null $devices thiết bị mobile khai trong capabilities.json của máy
 * @property list<string>|null $workflows
 * @property string|null $version
 * @property string|null $os
 * @property string|null $host
 * @property string|null $instance
 * @property CarbonInterface|null $last_seen_at
 * @property CarbonInterface|null $revoked_at
 * @property CarbonInterface|null $created_at
 * @property User|null $owner
 * @property Project $project
 */
#[Fillable(['project_id', 'user_id', 'token_id', 'name', 'is_shared', 'agents', 'devices', 'workflows', 'version', 'os', 'host', 'instance', 'last_seen_at', 'revoked_at'])]
class Runner extends Model
{
    /** Chế độ tài khoản của dự án: cả hai, chỉ máy của chính người giao, chỉ máy dùng chung */
    public const MODES = ['any', 'own', 'shared'];

    protected $attributes = ['is_shared' => false];

    protected function casts(): array
    {
        return ['is_shared' => 'boolean', 'agents' => 'array', 'devices' => 'array', 'workflows' => 'array', 'last_seen_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<ApiToken, $this> */
    public function token(): BelongsTo
    {
        return $this->belongsTo(ApiToken::class, 'token_id');
    }

    /** @return HasMany<AgentJob, $this> */
    public function jobs(): HasMany
    {
        return $this->hasMany(AgentJob::class);
    }

    /**
     * Runner của dự án mà người này giao job được, theo chế độ tài khoản Project Manager chọn. Cùng luật với allows().
     *
     * @param  Builder<static>  $query
     */
    public function scopeUsableBy(Builder $query, User $user, Project $project): void
    {
        $query->where('project_id', $project->id)->whereNull('revoked_at')->where(fn ($q) => match ($project->runner_mode) {
            'own' => $q->where('user_id', $user->id),
            'shared' => $q->where('is_shared', true),
            default => $q->where('user_id', $user->id)->orWhere('is_shared', true),
        });
    }

    /** Người này giao job cho runner được không, theo chế độ đang đặt của dự án */
    public function allows(User $user): bool
    {
        $mine = $this->user_id === $user->id;

        return $this->revoked_at === null && match ($this->project->runner_mode) {
            'own' => $mine,
            'shared' => $this->is_shared,
            default => $mine || $this->is_shared,
        };
    }

    /** revoked | new (chưa kết nối lần nào) | online | offline */
    public function state(): string
    {
        return match (true) {
            $this->revoked_at !== null => 'revoked',
            $this->agents === null => 'new',
            $this->last_seen_at !== null && $this->last_seen_at->greaterThan(now()->subSeconds((int) config('runner.offline_seconds'))) => 'online',
            default => 'offline',
        };
    }

    /**
     * Agent chạy bằng API key, không phải gói cá nhân. Không rõ thì coi là gói cá nhân.
     */
    public function usesApiKey(string $agent): bool
    {
        return collect($this->agents ?? [])->contains(fn (array $a): bool => $a['id'] === $agent && ($a['auth'] ?? null) === 'api_key');
    }

    /** @return list<string> */
    public function agentIds(): array
    {
        return array_column($this->agents ?? [], 'id');
    }
}
