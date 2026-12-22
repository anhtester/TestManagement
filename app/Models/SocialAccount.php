<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tài khoản Google / GitHub đã nối với một người dùng (Cài đặt → Bảo mật → Đăng nhập bằng tài khoản khác).
 *
 * @property int $id
 * @property int $user_id
 * @property string $provider
 * @property string $provider_id
 * @property string|null $email
 * @property string|null $nickname
 * @property CarbonInterface|null $last_login_at
 * @property CarbonInterface|null $created_at
 * @property-read User $user
 */
#[Fillable(['user_id', 'provider', 'provider_id', 'email', 'nickname', 'last_login_at'])]
class SocialAccount extends Model
{
    protected function casts(): array
    {
        return ['last_login_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
