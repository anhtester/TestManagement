<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Lời mời đặt mật khẩu: chỉ lưu bản băm của mã, có hạn, dùng một lần, gửi lại thì lời mời cũ bị thu hồi. */
/**
 * @property int $id
 * @property int $user_id
 * @property CarbonInterface $expires_at
 * @property CarbonInterface|null $accepted_at
 * @property CarbonInterface|null $revoked_at
 */
#[Fillable(['user_id', 'token_hash', 'expires_at', 'sent_by'])]
class UserInvitation extends Model
{
    public const VALID_HOURS = 48;

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'accepted_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isUsable(): bool
    {
        // đã vào bằng đường khác (SSO, Quên mật khẩu) thì link trong thư mời hết tác dụng: mở link là đặt lại được mật khẩu, bỏ qua 2FA
        return $this->accepted_at === null && $this->revoked_at === null && $this->expires_at->isFuture() && $this->user->invitation_accepted_at === null;
    }
}
