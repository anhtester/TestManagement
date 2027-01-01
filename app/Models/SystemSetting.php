<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

/**
 * Cài đặt toàn hệ thống do Admin chỉnh trên web (kênh thông báo, token Telegram bot). Giá trị bí mật lưu bằng
 * secret() / putSecret(): mã hoá bằng APP_KEY, không bao giờ trả ra trình duyệt.
 *
 * @property string $key
 * @property string|null $value
 */
#[Fillable(['key', 'value'])]
class SystemSetting extends Model
{
    /** @var array<string, string|null>|null */
    private static ?array $cache = null;

    public static function get(string $key, ?string $default = null): ?string
    {
        self::$cache ??= self::query()->pluck('value', 'key')->all();

        return self::$cache[$key] ?? $default;
    }

    public static function flag(string $key): bool
    {
        return self::get($key) === '1';
    }

    public static function put(string $key, ?string $value): void
    {
        if ($value === null) {
            self::query()->where('key', $key)->delete();
        } else {
            self::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        }

        self::$cache = null;
    }

    /** null: chưa nhập, hoặc mã hoá bằng APP_KEY khác (khôi phục bản sao lưu của máy chủ khác): coi như chưa nhập, Admin nhập lại */
    public static function secret(string $key): ?string
    {
        $value = self::get($key);

        try {
            return $value === null ? null : Crypt::decryptString($value);
        } catch (DecryptException) {
            Log::warning("Không giải mã được {$key}: APP_KEY đã đổi, coi như chưa nhập.");

            return null;
        }
    }

    /**
     * Khoá có trong database mà không giải mã được: trang cài đặt nhắc Admin nhập lại.
     *
     * @param  array<string, string>  $labels  khoá => tên hiện cho Admin
     */
    public static function warnUnreadable(array $labels): void
    {
        $lost = array_filter($labels, fn (string $key): bool => self::get($key) !== null && self::secret($key) === null, ARRAY_FILTER_USE_KEY);

        if ($lost !== []) {
            Inertia::flash('toast', ['type' => 'warning', 'message' => __('admin.secret_unreadable', ['names' => implode(', ', $lost)])]);
        }
    }

    public static function putSecret(string $key, ?string $value): void
    {
        self::put($key, $value === null ? null : Crypt::encryptString($value));
    }

    /** Test và lệnh chạy lâu đọc lại từ database */
    public static function forget(): void
    {
        self::$cache = null;
    }
}
