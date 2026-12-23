<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Một hội thoại Chat AI = một issue trên repo skills. Tin nhắn là thân issue và các comment; hệ thống chỉ giữ bản sao
 * để hiện nhanh, nguồn thật là GitHub (docs/AI-CHAT.md).
 *
 * @property int $id
 * @property int $project_id
 * @property int|null $user_id
 * @property string $title
 * @property string $repo
 * @property string $kind skills | code: loại repo lúc mở hội thoại
 * @property int $issue_number
 * @property string $state
 * @property string|null $pr_url
 * @property string|null $branch_url
 * @property CarbonInterface|null $last_message_at
 * @property CarbonInterface|null $waiting_since lệnh đầu tiên chưa được trả lời; null = không chờ, hoặc đã báo xong
 * @property CarbonInterface|null $synced_at
 * @property CarbonInterface|null $created_at
 * @property Project $project
 * @property User|null $user
 */
#[Fillable(['project_id', 'user_id', 'title', 'repo', 'kind', 'issue_number', 'state', 'pr_url', 'branch_url', 'last_message_at', 'waiting_since', 'synced_at'])]
class AiChat extends Model
{
    protected $attributes = ['state' => 'open', 'kind' => 'skills'];

    protected function casts(): array
    {
        return ['issue_number' => 'integer', 'last_message_at' => 'datetime', 'waiting_since' => 'datetime', 'synced_at' => 'datetime'];
    }

    public function issueUrl(): string
    {
        return rtrim((string) config('services.github.web'), '/')."/{$this->repo}/issues/{$this->issue_number}";
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<AiChatMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(AiChatMessage::class)->orderBy('posted_at')->orderBy('id');
    }
}
