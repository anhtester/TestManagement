<?php

namespace App\Models;

use App\AiChat\GitHubError;
use App\Models\Concerns\ReplacesUnreadableSecrets;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Repo trên GitHub mà Chat AI của một dự án làm việc: một repo skills và nhiều repo code. token là fine-grained PAT (Issues: đọc / ghi), mã hoá bằng
 * APP_KEY, không bao giờ trả ra trình duyệt. Khoá AI không nằm ở đây: nó ở GitHub Secrets của repo.
 *
 * @property int $id
 * @property int $project_id
 * @property string $kind skills | code
 * @property string $repo
 * @property string|null $branch
 * @property string $token
 * @property string $token_hint
 * @property string|null $github_login
 * @property int|null $updated_by
 * @property bool $sync_web tự đưa bản sửa trên web về repo (chỉ repo skills, App\AiChat\WebSync)
 * @property int $web_pending
 * @property string|null $web_seen
 * @property string|null $web_sent
 * @property int $web_attempts
 * @property CarbonInterface|null $web_checked_at
 * @property CarbonInterface|null $web_sent_at
 * @property string|null $web_error
 * @property CarbonInterface|null $updated_at
 */
#[Fillable([
    'project_id', 'kind', 'repo', 'branch', 'token', 'token_hint', 'github_login', 'updated_by', 'sync_web',
    'web_pending', 'web_seen', 'web_sent', 'web_attempts', 'web_checked_at', 'web_sent_at', 'web_error',
])]
#[Hidden(['token'])]
class AiChatSetting extends Model
{
    use ReplacesUnreadableSecrets;

    public const KINDS = ['skills', 'code'];

    protected $attributes = ['kind' => 'skills', 'sync_web' => false, 'web_pending' => 0, 'web_attempts' => 0];

    protected function casts(): array
    {
        return ['token' => 'encrypted', 'sync_web' => 'boolean', 'web_pending' => 'integer', 'web_attempts' => 'integer', 'web_checked_at' => 'datetime', 'web_sent_at' => 'datetime'];
    }

    /** Token để gọi GitHub. Mã hoá bằng APP_KEY khác (khôi phục từ máy chủ khác) thì như token hỏng: dán lại ở Cấu hình */
    public function readToken(): string
    {
        try {
            return (string) $this->getAttribute('token');
        } catch (DecryptException) {
            throw new GitHubError('token_invalid');
        }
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
}
