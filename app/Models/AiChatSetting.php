<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Repo skills trên GitHub mà Chat AI của một dự án làm việc. token là fine-grained PAT (Issues: đọc / ghi), mã hoá bằng
 * APP_KEY, không bao giờ trả ra trình duyệt. Khoá AI không nằm ở đây: nó ở GitHub Secrets của repo.
 *
 * @property int $id
 * @property int $project_id
 * @property string $repo
 * @property string|null $branch
 * @property string $token
 * @property string $token_hint
 * @property string|null $github_login
 * @property int|null $updated_by
 * @property CarbonInterface|null $updated_at
 */
#[Fillable(['project_id', 'repo', 'branch', 'token', 'token_hint', 'github_login', 'updated_by'])]
#[Hidden(['token'])]
class AiChatSetting extends Model
{
    protected function casts(): array
    {
        return ['token' => 'encrypted'];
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
