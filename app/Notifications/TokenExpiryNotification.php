<?php

namespace App\Notifications;

use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Notifications\Notification;

/**
 * Token API, token cá nhân, token runner sắp hết hạn (trước 7 ngày) và đã hết hạn: mỗi mốc báo chủ token một lần. Không có tin
 * này thì CI và agent dừng đột ngột. Số ngày còn lại tính lúc đọc (NoticePresenter); token đã thu hồi thì tin tự hết.
 */
class TokenExpiryNotification extends Notification
{
    private const KINDS = ['user', ApiToken::PERSONAL, 'runner'];

    public function __construct(private ApiToken $token, private bool $expired) {}

    /** Chạy mỗi ngày (tokens:remind). Token hết hạn đã lâu thì thôi, để lần chạy đầu không dồn tin cũ. */
    public static function sendDue(): int
    {
        $days = (int) config('ingest.token.remind_days');
        $sent = 0;

        $tokens = ApiToken::query()->whereIn('kind', self::KINDS)->whereNull('revoked_at')
            ->whereBetween('expires_at', [now()->subDays($days), now()->addDays($days)])->with('owner')->get();

        foreach ($tokens as $token) {
            $user = $token->owner;
            $expired = $token->state() === 'expired';
            // token chỉ dùng vài ngày: người tạo vừa chọn hạn đó, không cần nhắc trước
            $short = ! $expired && $token->created_at?->addDays($days)->greaterThanOrEqualTo($token->expires_at);

            if ($short || ! $user instanceof User || $user->isDisabled() || ! $user->wantsNotification('token_expiring') || self::told($user, $token, $expired)) {
                continue;
            }

            $user->notify(new self($token, $expired));
            $sent++;
        }

        return $sent;
    }

    private static function kind(bool $expired): string
    {
        return $expired ? 'token_expired' : 'token_expiring';
    }

    private static function told(User $user, ApiToken $token, bool $expired): bool
    {
        return $user->notifications()->where('data->api_token_id', $token->id)->where('data->kind', self::kind($expired))->exists();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return ['kind' => self::kind($this->expired), 'api_token_id' => $this->token->id, 'actor' => null, 'status' => null];
    }
}
