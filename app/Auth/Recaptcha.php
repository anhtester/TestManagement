<?php

namespace App\Auth;

use App\Models\SystemSetting;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Google reCAPTCHA v2 (ô "Tôi không phải là người máy") ở form đăng nhập bằng mật khẩu và form Quên mật khẩu, một công tắc cho cả hai. Mặc định tắt; Admin nhập khoá và bật ở
 * Quản trị → Đăng nhập SSO. Đăng nhập SSO, passkey không đi qua đây.
 *
 * Google không trả lời, hoặc khoá hỏng sau khi đã bật, thì vẫn cho qua và ghi log: lỗi của captcha không được khoá mọi
 * người ở ngoài, còn dò mật khẩu đã có giới hạn số lần sai lo. RECAPTCHA_OFF=true trong .env tắt hẳn khi ô captcha không hiện được.
 */
final class Recaptcha
{
    public const OK = 'ok';

    /** Chưa tick, đã dùng rồi, hoặc quá 2 phút */
    public const FAILED = 'failed';

    /** Secret key sai */
    public const KEYS = 'keys';

    public const UNREACHABLE = 'unreachable';

    private const URL = 'https://www.google.com/recaptcha/api/siteverify';

    /** Khoá để hiện ô captcha; null là không dùng captcha. Secret không giải mã được (APP_KEY đã đổi) cũng vậy, SystemSetting ghi log */
    public static function siteKey(): ?string
    {
        if (config('services.recaptcha.off')) {
            return null;
        }

        try {
            $on = SystemSetting::flag('recaptcha.on') && SystemSetting::secret('recaptcha.secret') !== null;

            return $on ? SystemSetting::get('recaptcha.site_key') : null;
        } catch (QueryException) {
            return null; // chưa có bảng cài đặt (bản cài cũ, đang nâng cấp): trang vẫn phải mở được
        }
    }

    public static function verify(string $token, string $secret): string
    {
        try {
            $response = Http::asForm()->timeout(5)->post(self::URL, ['secret' => $secret, 'response' => $token]);
        } catch (Throwable) {
            return self::UNREACHABLE;
        }

        if (! $response->successful() || ! is_bool($response->json('success'))) {
            return self::UNREACHABLE;
        }

        return match (true) {
            $response->json('success') => self::OK,
            in_array('invalid-input-secret', (array) $response->json('error-codes'), true) => self::KEYS,
            default => self::FAILED,
        };
    }

    /** Kiểm trước khi so mật khẩu hay gửi link đặt lại. Fortify so mật khẩu hai lần trong một yêu cầu, mà mã captcha chỉ dùng được một lần. */
    public static function check(Request $request): void
    {
        if (self::siteKey() === null || $request->attributes->get('recaptcha') === true) {
            return;
        }

        $token = $request->input('captcha');

        if (! is_string($token) || $token === '') {
            throw ValidationException::withMessages(['captcha' => __('auth.captcha_needed')]);
        }

        $result = self::verify($token, (string) SystemSetting::secret('recaptcha.secret'));

        if ($result === self::FAILED) {
            throw ValidationException::withMessages(['captcha' => __('auth.captcha_failed')]);
        }

        if ($result !== self::OK) {
            Log::warning("reCAPTCHA bỏ qua: {$result}");
        }

        $request->attributes->set('recaptcha', true);
    }
}
