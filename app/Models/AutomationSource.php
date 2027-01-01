<?php

namespace App\Models;

use App\Models\Concerns\ReplacesUnreadableSecrets;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Repo automation trên GitHub, GitLab mà hệ thống tự lấy kết quả về cho một dự án. token chỉ cần quyền đọc, mã hoá bằng APP_KEY, không bao giờ trả ra trình duyệt.
 *
 * @property int $id
 * @property int $project_id
 * @property string $provider
 * @property string|null $base_url
 * @property string $repo
 * @property string|null $branch
 * @property string|null $workflow
 * @property string|null $artifact
 * @property bool $with_report
 * @property string $token
 * @property string $token_hint
 * @property string|null $github_login
 * @property bool $is_active
 * @property CarbonInterface $since
 * @property CarbonInterface|null $checked_at
 * @property string|null $error
 * @property int|null $updated_by
 * @property CarbonInterface|null $updated_at
 * @property Project $project
 * @property User|null $editor
 */
#[Fillable(['project_id', 'provider', 'base_url', 'repo', 'branch', 'workflow', 'artifact', 'with_report', 'token', 'token_hint', 'github_login', 'is_active', 'since', 'checked_at', 'error', 'updated_by'])]
#[Hidden(['token'])]
class AutomationSource extends Model
{
    use ReplacesUnreadableSecrets;

    public const PROVIDERS = ['github', 'gitlab'];

    protected $attributes = ['provider' => 'github', 'with_report' => true, 'is_active' => true];

    protected function casts(): array
    {
        return ['token' => 'encrypted', 'with_report' => 'boolean', 'is_active' => 'boolean', 'since' => 'datetime', 'checked_at' => 'datetime'];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<User, $this> */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** @return HasMany<AutomationFetch, $this> */
    public function fetches(): HasMany
    {
        return $this->hasMany(AutomationFetch::class);
    }
}
