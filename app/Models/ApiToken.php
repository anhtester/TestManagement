<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Token của REST API / MCP: gắn với một project, mang quyền của người sở hữu tại thời điểm gọi (docs/PLAN.md mục 6.2, 9.1).
 * Chỉ lưu bản băm; thu hồi là đánh dấu revoked_at, không xoá dòng.
 *
 * @property int $id
 * @property int $tokenable_id
 * @property int $project_id
 * @property string $kind user | runner | job
 * @property string $name
 * @property list<string> $abilities
 * @property string|null $agent
 * @property bool $is_trusted
 * @property CarbonInterface|null $last_used_at
 * @property CarbonInterface|null $expires_at
 * @property CarbonInterface|null $revoked_at
 * @property CarbonInterface|null $created_at
 */
class ApiToken extends PersonalAccessToken
{
    public const ABILITIES = ['read', 'write'];

    protected $table = 'api_tokens';

    protected $fillable = [
        'name', 'token', 'abilities', 'expires_at', 'project_id', 'kind', 'agent',
        'is_trusted', 'trusted_by', 'trusted_at', 'revoked_at', 'revoked_by',
    ];

    protected $attributes = ['kind' => 'user'];

    protected $casts = [
        'abilities' => 'json',
        'is_trusted' => 'boolean',
        'last_used_at' => 'datetime',
        'expires_at' => 'datetime',
        'trusted_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tokenable_id');
    }

    /**
     * Job đang dùng token này; chỉ có ở token kind = job.
     *
     * @return HasOne<AgentJob, $this>
     */
    public function job(): HasOne
    {
        return $this->hasOne(AgentJob::class, 'token_id');
    }

    /**
     * Token còn gọi được API.
     *
     * @param  Builder<static>  $query
     */
    public function scopeUsable(Builder $query): void
    {
        $query->whereNull('revoked_at')->where('expires_at', '>', now());
    }

    /** active | expired | revoked */
    public function state(): string
    {
        return match (true) {
            $this->revoked_at !== null => 'revoked',
            $this->expires_at === null || $this->expires_at->isPast() => 'expired',
            default => 'active',
        };
    }
}
