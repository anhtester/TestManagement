<?php

namespace App\Models;

use App\Models\Concerns\ReplacesUnreadableSecrets;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Nơi nhận thông báo riêng của một người ngoài app: chat Telegram (address = chat id) hoặc Slack (address = Incoming
 * Webhook URL). address mã hoá bằng APP_KEY, không trả ra trình duyệt; label là phần hiện ra (@username, đuôi webhook).
 * Đang chờ nối Telegram: link_code còn hạn, address trống.
 *
 * @property int $id
 * @property int $user_id
 * @property string $channel
 * @property string|null $address
 * @property string|null $label
 * @property string|null $link_code
 * @property CarbonInterface|null $link_expires_at
 * @property CarbonInterface|null $linked_at
 * @property-read User $user
 */
#[Fillable(['user_id', 'channel', 'address', 'label', 'link_code', 'link_expires_at', 'linked_at'])]
#[Hidden(['address', 'link_code'])]
class UserChannel extends Model
{
    use ReplacesUnreadableSecrets;

    protected function casts(): array
    {
        return ['address' => 'encrypted', 'link_expires_at' => 'datetime', 'linked_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Địa chỉ mã hoá bằng APP_KEY khác thì không gửi tới được: coi như chưa nối */
    public function linked(): bool
    {
        return $this->linked_at !== null && rescue(fn () => $this->address, report: false) !== null;
    }
}
