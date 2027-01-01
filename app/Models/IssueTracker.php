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
 * Kết nối của một dự án với nơi quản lý issue bên ngoài (Jira, GitLab, GitHub), mỗi nơi một kết nối (docs/PLAN.md mục 6.7).
 * token mã hoá bằng APP_KEY, không bao giờ trả ra trình duyệt.
 *
 * @property int $id
 * @property int $project_id
 * @property string $provider
 * @property string|null $base_url
 * @property string $target
 * @property string|null $remote_id id của project bên kia, không đổi khi project đổi tên
 * @property string|null $account
 * @property string $token
 * @property string $token_hint
 * @property string|null $login
 * @property bool $is_active
 * @property bool $push_bugs
 * @property bool $import_issues
 * @property string|null $import_filter
 * @property string|null $bug_type
 * @property CarbonInterface|null $push_from
 * @property CarbonInterface $since
 * @property CarbonInterface|null $imported_at
 * @property CarbonInterface|null $checked_at
 * @property string|null $error
 * @property int|null $updated_by
 * @property CarbonInterface|null $updated_at
 * @property Project $project
 * @property User|null $editor
 */
#[Fillable(['project_id', 'provider', 'base_url', 'target', 'remote_id', 'account', 'token', 'token_hint', 'login', 'is_active', 'push_bugs', 'import_issues', 'import_filter', 'bug_type', 'push_from', 'since', 'imported_at', 'checked_at', 'error', 'updated_by'])]
#[Hidden(['token'])]
class IssueTracker extends Model
{
    use ReplacesUnreadableSecrets;

    public const PROVIDERS = ['jira', 'gitlab', 'github'];

    public const NAMES = ['jira' => 'Jira', 'gitlab' => 'GitLab', 'github' => 'GitHub'];

    protected $attributes = ['is_active' => true, 'push_bugs' => false, 'import_issues' => false];

    protected function casts(): array
    {
        return [
            'token' => 'encrypted', 'is_active' => 'boolean', 'push_bugs' => 'boolean', 'import_issues' => 'boolean',
            'push_from' => 'datetime', 'since' => 'datetime', 'imported_at' => 'datetime', 'checked_at' => 'datetime',
        ];
    }

    public function name(): string
    {
        return self::NAMES[$this->provider] ?? $this->provider;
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

    /** @return HasMany<IssueLink, $this> */
    public function links(): HasMany
    {
        return $this->hasMany(IssueLink::class);
    }
}
