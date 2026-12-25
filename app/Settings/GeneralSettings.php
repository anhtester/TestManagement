<?php

namespace App\Settings;

use App\Models\SystemSetting;
use App\Support\Preferences;
use App\Support\SecureUpload;
use DateTimeZone;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Quản trị → Cài đặt chung: tên, logo, múi giờ, dung lượng tệp, ngôn ngữ và giao diện cho người mới.
 * Admin có lưu thì đè lên .env, chưa lưu thì dùng .env. Nạp vào config ở đầu mỗi yêu cầu (ApplyGeneralSettings) và mỗi
 * lệnh chạy nền (AppServiceProvider), nên mọi chỗ đọc config như cũ.
 */
final class GeneralSettings
{
    public const MAX_UPLOAD_MB = 100;

    public const LOGO_DIR = 'branding';

    /** logo: hiện ở menu, trang đăng nhập · icon: ô vuông khi thu gọn menu và trên thẻ trình duyệt */
    public const IMAGES = ['logo', 'icon'];

    /** Phần của cài đặt cá nhân mà Admin đặt sẵn được cho người mới */
    public const LOOK = ['lang', 'theme', 'primary', 'accent', 'sidebar', 'density', 'text_size', 'text_weight'];

    public static function apply(): void
    {
        $look = json_decode((string) SystemSetting::get('general.look'), true);
        $look = is_array($look) ? Preferences::sanitize($look) : [];

        config(array_filter([
            'app.name' => SystemSetting::get('general.name'),
            'app.local_timezone' => SystemSetting::get('general.timezone'),
            'uploads.max_kb' => ((int) SystemSetting::get('general.upload_mb')) * 1024 ?: null,
            'app.look' => $look ?: null,
        ], fn ($value) => $value !== null));

        if (isset($look['lang'])) {
            App::setLocale($look['lang']);
        }
    }

    /** Có hiện tên cạnh logo không; logo ngang đã có chữ sẵn thì tắt. Chưa có logo thì luôn hiện tên. */
    public static function showName(): bool
    {
        return SystemSetting::get('general.logo') === null || SystemSetting::get('general.show_name') !== '0';
    }

    /** Project Manager gửi được lời mời cho người chưa có tài khoản không; mặc định chỉ Admin (docs/PLAN.md mục 9.1) */
    public static function managersInvite(): bool
    {
        return SystemSetting::get('general.managers_invite') === '1';
    }

    /** @return array{name: string, show_name: bool, managers_invite: bool, timezone: string, upload_mb: int, look: array<string, int|string>} */
    public static function current(): array
    {
        return [
            'name' => (string) config('app.name'),
            'show_name' => SystemSetting::get('general.show_name') !== '0',
            'managers_invite' => self::managersInvite(),
            'timezone' => (string) config('app.local_timezone'),
            'upload_mb' => max(1, intdiv((int) config('uploads.max_kb'), 1024)),
            'look' => array_intersect_key(Preferences::defaults(), array_flip(self::LOOK)),
        ];
    }

    /**
     * @param  array{name: string, show_name: bool, managers_invite: bool, timezone: string, upload_mb: int, look: array<string, int|string>}  $data
     * @return array<string, bool|int|string> những mục thật sự đổi, để ghi nhật ký
     */
    public static function save(array $data): array
    {
        $before = self::current();
        $changed = array_diff_assoc(self::flat($data), self::flat($before));

        foreach (['name', 'timezone', 'upload_mb'] as $key) {
            if ($data[$key] !== $before[$key]) {
                SystemSetting::put("general.{$key}", (string) $data[$key]);
            }
        }

        foreach (['show_name', 'managers_invite'] as $key) {
            if ($data[$key] !== $before[$key]) {
                SystemSetting::put("general.{$key}", $data[$key] ? '1' : '0');
            }
        }

        if ($data['look'] != $before['look']) {
            SystemSetting::put('general.look', (string) json_encode($data['look']));
        }

        return $changed;
    }

    /** @return list<string> */
    public static function timezones(): array
    {
        return DateTimeZone::listIdentifiers();
    }

    /** Địa chỉ ảnh; đổi ảnh là đổi địa chỉ, nên trình duyệt giữ bản cũ bao lâu cũng được */
    public static function imageUrl(string $kind = 'logo'): ?string
    {
        $path = SystemSetting::get("general.{$kind}");

        return $path === null ? null : '/brand/'.basename($path);
    }

    /** Ảnh cho ô vuông: icon riêng; chưa có thì dùng logo, trừ logo ngang vì thu vào ô vuông sẽ không đọc được */
    public static function squareUrl(): ?string
    {
        return self::imageUrl('icon') ?? (SystemSetting::get('general.logo_wide') === '1' ? null : self::imageUrl());
    }

    public static function putImage(string $kind, string $bytes, bool $wide): void
    {
        $path = self::LOGO_DIR.'/'.Str::random(24).'.webp';
        Storage::disk(config('uploads.disk'))->put($path, $bytes);
        self::removeImage($kind);
        SystemSetting::put("general.{$kind}", $path);

        if ($kind === 'logo') {
            SystemSetting::put('general.logo_wide', $wide ? '1' : '0');
        }
    }

    public static function removeImage(string $kind): void
    {
        SecureUpload::delete(SystemSetting::get("general.{$kind}"));
        SystemSetting::put("general.{$kind}", null);
    }

    /** Máy chủ nhận tối đa bao nhiêu MB mỗi lần gửi (php.ini); 0 = không giới hạn */
    public static function serverUploadMb(): int
    {
        $max = UploadedFile::getMaxFilesize();

        return $max >= PHP_INT_MAX ? 0 : (int) floor($max / 1024 / 1024);
    }

    /**
     * @param  array{name: string, show_name: bool, managers_invite: bool, timezone: string, upload_mb: int, look: array<string, int|string>}  $data
     * @return array<string, bool|int|string>
     */
    private static function flat(array $data): array
    {
        return ['name' => $data['name'], 'show_name' => $data['show_name'], 'managers_invite' => $data['managers_invite'], 'timezone' => $data['timezone'], 'upload_mb' => $data['upload_mb'], ...$data['look']];
    }
}
