<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $ai_chat_id
 * @property int|null $github_id null = thân issue
 * @property int|null $user_id người gửi từ web; null = viết thẳng trên GitHub hoặc agent
 * @property string $author
 * @property bool $is_bot
 * @property string $body chữ người dùng gõ (tin gửi từ web) hoặc nguyên văn comment
 * @property CarbonInterface $posted_at
 * @property CarbonInterface|null $edited_at
 * @property User|null $user
 */
#[Fillable(['ai_chat_id', 'github_id', 'user_id', 'author', 'is_bot', 'body', 'posted_at', 'edited_at'])]
class AiChatMessage extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['github_id' => 'integer', 'is_bot' => 'boolean', 'posted_at' => 'datetime', 'edited_at' => 'datetime'];
    }

    /** @return BelongsTo<AiChat, $this> */
    public function chat(): BelongsTo
    {
        return $this->belongsTo(AiChat::class, 'ai_chat_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
