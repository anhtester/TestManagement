<?php

namespace App\Auth;

use App\Models\SocialAccount;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Support\Str;
use Laravel\Socialite\AbstractUser;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Contracts\User as SocialUser;
use Laravel\Socialite\Facades\Socialite;

/**
 * Đăng nhập bằng Google, Microsoft, GitHub, GitLab (OAuth, Laravel Socialite). Admin bật / tắt từng nhà cung cấp và nhập Client ID /
 * Secret ở Quản trị → Đăng nhập SSO; Secret mã hoá, không trả ra trình duyệt.
 *
 * Chỉ người đã có tài khoản mới vào được (khớp email đã xác minh hoặc đã nối trước), trừ email thuộc tên miền Admin
 * cho phép tự tạo tài khoản. Tài khoản bị khoá không vào được; người bật 2FA vẫn phải nhập mã.
 */
final class Sso
{
    public const PROVIDERS = ['google', 'microsoft', 'github', 'gitlab'];

    /**
     * Nhà cung cấp đang bật và đã có đủ Client ID / Secret: hiện nút ở trang đăng nhập
     *
     * @return list<string>
     */
    public static function enabled(): array
    {
        return array_values(array_filter(self::PROVIDERS, fn (string $p) => self::on($p)));
    }

    public static function on(string $provider): bool
    {
        return in_array($provider, self::PROVIDERS, true)
            && SystemSetting::flag("sso.{$provider}.on")
            && SystemSetting::get("sso.{$provider}.client_id") !== null
            && SystemSetting::secret("sso.{$provider}.secret") !== null
            && ($provider !== 'microsoft' || SystemSetting::get('sso.microsoft.tenant') !== null);
    }

    public static function callbackUrl(string $provider): string
    {
        return url("/auth/{$provider}/callback");
    }

    /**
     * Driver của Socialite với Client ID / Secret lấy từ cấu hình trên web (nạp vào config lúc chạy). GitHub mặc định
     * xin quyền user:email: Socialite tự lấy email chính đã xác minh.
     */
    public static function driver(string $provider): Provider
    {
        config(["services.{$provider}" => [
            ...(array) config("services.{$provider}"),
            'client_id' => SystemSetting::get("sso.{$provider}.client_id"),
            'client_secret' => SystemSetting::secret("sso.{$provider}.secret"),
            'redirect' => self::callbackUrl($provider),
            ...($provider === 'gitlab' ? ['host' => SystemSetting::get('sso.gitlab.host') ?? config('services.gitlab.url')] : []),
            ...($provider === 'microsoft' ? ['tenant' => SystemSetting::get('sso.microsoft.tenant')] : []),
        ]]);

        return Socialite::driver($provider);
    }

    /** Email nhà cung cấp đã xác minh; không chắc thì null (không dùng để khớp tài khoản) */
    public static function verifiedEmail(string $provider, SocialUser $social): ?string
    {
        $email = $social->getEmail();

        if ($email === null || $email === '') {
            return null;
        }

        // không đọc được dữ liệu gốc thì coi như chưa xác minh
        if ($provider === 'google' && (! $social instanceof AbstractUser || ($social->getRaw()['email_verified'] ?? false) !== true)) {
            return null;
        }

        // GitLab chỉ ghi confirmed_at khi chủ tài khoản đã bấm link trong thư
        if ($provider === 'gitlab' && (! $social instanceof AbstractUser || blank($social->getRaw()['confirmed_at'] ?? null))) {
            return null;
        }

        // khách mời của tenant: email do nơi khác quản lý. Đọc không ra thì cũng không dùng để khớp
        if ($provider === 'microsoft' && (! $social instanceof AbstractUser || ! str_contains($email, '@')
            || blank($social->getRaw()['userPrincipalName'] ?? null) || str_contains(Str::upper((string) $social->getRaw()['userPrincipalName']), '#EXT#'))) {
            return null;
        }

        return Str::lower(trim($email));
    }

    /**
     * Tên miền email được tự tạo tài khoản khi đăng nhập lần đầu, VD ["example.org"]; trống là không tự tạo
     *
     * @return list<string>
     */
    public static function domains(): array
    {
        return self::normalizeDomains((string) SystemSetting::get('sso.domains', ''));
    }

    /**
     * "@example.org, example.com" → ["example.org", "example.com"]
     *
     * @return list<string>
     */
    public static function normalizeDomains(string $raw): array
    {
        $parts = array_map(fn (string $d) => Str::lower(trim($d, " \t\n\r@")), preg_split('/[\s,;]+/', $raw) ?: []);

        return array_values(array_unique(array_filter($parts)));
    }

    /**
     * Người dùng ứng với tài khoản bên ngoài vừa đăng nhập: đã nối trước, hoặc khớp email đã xác minh (nối luôn),
     * hoặc tạo mới nếu email thuộc tên miền được phép. Không có thì trả lý do.
     *
     * @return array{0: User|null, 1: string|null}
     */
    public static function resolve(string $provider, SocialUser $social): array
    {
        $id = (string) $social->getId();
        $account = SocialAccount::query()->where('provider', $provider)->where('provider_id', $id)->first();
        $email = self::verifiedEmail($provider, $social);
        $user = $account?->user;

        if ($user === null && $email !== null) {
            $user = User::query()->where('email', $email)->first();

            // ai cũng đổi được email trong Hồ sơ thành email của người khác: chưa xác minh thì chủ thật của email không được
            // đưa vào tài khoản đó. Người đang chờ nhận lời mời thì Admin đã nhập đúng email này
            if ($user !== null && $user->email_verified_at === null && ($user->invited_at === null || $user->invitation_accepted_at !== null)) {
                return [null, 'unverified'];
            }
        }

        if ($user === null && $email !== null && in_array(Str::after($email, '@'), self::domains(), true)) {
            $user = new User;
            $user->forceFill([
                'name' => $social->getName() ?: Str::before($email, '@'),
                'email' => $email,
                'password' => Str::password(32),
                'email_verified_at' => now(),
            ])->save();
            activity('user')->performedOn($user)->event('sso_signup')->withProperties(['provider' => $provider])->log('sso_signup');
        }

        if ($user === null) {
            return [null, $email === null ? 'no_email' : 'no_account'];
        }

        if ($user->disabled_at !== null) {
            return [null, 'disabled'];
        }

        // vào bằng email đã xác minh là chứng minh được hộp thư: coi như đã nhận lời mời
        if ($user->invited_at !== null && $user->invitation_accepted_at === null) {
            $user->forceFill(['invitation_accepted_at' => now(), 'email_verified_at' => $user->email_verified_at ?? now()])->save();
        }

        // đã nối một tài khoản khác của cùng nhà cung cấp thì giữ nguyên: vào được nhờ khớp email, không thay tài khoản người dùng tự nối
        if ($account !== null || ! $user->socialAccounts()->where('provider', $provider)->exists()) {
            self::link($user, $provider, $social);
        }

        return [$user, null];
    }

    /** Nối tài khoản bên ngoài vào người dùng; đã nối với người khác thì trả false */
    public static function link(User $user, string $provider, SocialUser $social): bool
    {
        $id = (string) $social->getId();
        $other = SocialAccount::query()->where('provider', $provider)->where('provider_id', $id)->where('user_id', '!=', $user->id)->exists();

        if ($other) {
            return false;
        }

        SocialAccount::query()->updateOrCreate(['user_id' => $user->id, 'provider' => $provider], [
            'provider_id' => $id, 'email' => $social->getEmail(), 'nickname' => $social->getNickname() ?? $social->getName(),
            'last_login_at' => now(),
        ]);

        return true;
    }
}
