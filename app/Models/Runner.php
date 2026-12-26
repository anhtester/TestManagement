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
 * @property int $user_id
 * @property int|null $token_id
 * @property string $name
 * @property bool $is_shared
 * @property list<array{id: string, version: string|null}>|null $agents
 * @property list<array{os: string, name: string, version?: string|null, kind?: string|null, cloud?: string|null}>|null $devices thiết bị mobile khai trong capabilities.json của máy
 * @property list<string>|null $workflows
 * @property string|null $version
 * @property string|null $os
 * @property string|null $host
 * @property string|null $instance
 * @property CarbonInterface|null $last_seen_at
 * @property CarbonInterface|null $revoked_at
 * @property CarbonInterface|null $created_at
 * @property User $owner
 * @property Project $project
 */
#[Fillable(['project_id', 'user_id', 'token_id', 'name', 'is_shared', 'agents', 'devices', 'workflows', 'version', 'os', 'host', 'instance', 'last_seen_at', 'revoked_at'])]
class Runner extends Model
{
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
     * Runner mà người này giao job được: của mình, hoặc chủ máy cho dùng chung.
     *
     * @param  Builder<static>  $query
     */
    public function scopeUsableBy(Builder $query, User $user): void
    {
        $query->whereNull('revoked_at')->where(fn ($q) => $q->where('user_id', $user->id)->orWhere('is_shared', true));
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

    /** @return list<string> */
    public function agentIds(): array
    {
        return array_column($this->agents ?? [], 'id');
    }
}
