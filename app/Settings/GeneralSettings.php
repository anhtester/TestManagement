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

    /** @return array{name: string, timezone: string, upload_mb: int, look: array<string, int|string>} */
    public static function current(): array
    {
        return [
            'name' => (string) config('app.name'),
            'timezone' => (string) config('app.local_timezone'),
            'upload_mb' => max(1, intdiv((int) config('uploads.max_kb'), 1024)),
            'look' => array_intersect_key(Preferences::defaults(), array_flip(self::LOOK)),
        ];
    }

    /**
     * @param  array{name: string, timezone: string, upload_mb: int, look: array<string, int|string>}  $data
     * @return array<string, int|string> những mục thật sự đổi, để ghi nhật ký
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

    /** Địa chỉ logo; đổi logo là đổi địa chỉ, nên trình duyệt giữ bản cũ bao lâu cũng được */
    public static function logoUrl(): ?string
    {
        $path = SystemSetting::get('general.logo');

        return $path === null ? null : '/brand/'.basename($path);
    }

    public static function putLogo(string $bytes): void
    {
        $path = self::LOGO_DIR.'/'.Str::random(24).'.webp';
        Storage::disk(config('uploads.disk'))->put($path, $bytes);
        self::removeLogo();
        SystemSetting::put('general.logo', $path);
    }

    public static function removeLogo(): void
    {
        SecureUpload::delete(SystemSetting::get('general.logo'));
        SystemSetting::put('general.logo', null);
    }

    /** Máy chủ nhận tối đa bao nhiêu MB mỗi lần gửi (php.ini); 0 = không giới hạn */
    public static function serverUploadMb(): int
    {
        $max = UploadedFile::getMaxFilesize();

        return $max >= PHP_INT_MAX ? 0 : (int) floor($max / 1024 / 1024);
    }

    /**
     * @param  array{name: string, timezone: string, upload_mb: int, look: array<string, int|string>}  $data
     * @return array<string, int|string>
     */
    private static function flat(array $data): array
    {
        return ['name' => $data['name'], 'timezone' => $data['timezone'], 'upload_mb' => $data['upload_mb'], ...$data['look']];
    }
}
