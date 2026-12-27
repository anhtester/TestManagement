<?php

namespace App\Notify;

use App\Models\SystemSetting;
use App\Models\User;
use App\Settings\GeneralSettings;
use App\Support\Preferences;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Mime\Email;

/**
 * Màu và logo của email. Màu theo màu đang chọn của người nhận (Cài đặt → Giao diện); người chưa có tài khoản thì theo giao
 * diện mặc định của hệ thống. Mẫu thư ở resources/views/vendor/mail và vendor/notifications.
 */
final class MailLook
{
    /** Cùng giá trị với design/ui-kit/tokens.css; email không đọc được biến CSS nên phải chép ra đây (MailLookTest đối chiếu) */
    public const COLORS = [
        'blue' => ['accent' => '#1565C0', 'accent-bg' => '#EAF2FD', 'accent-line' => '#BBD5F7', 'sel-1' => '#1A6FC9', 'sel-2' => '#1557A8'],
        'teal' => ['accent' => '#0F766E', 'accent-bg' => '#E3F6F3', 'accent-line' => '#A7E3DA', 'sel-1' => '#0E7C73', 'sel-2' => '#0B6B63'],
        'green' => ['accent' => '#217E1E', 'accent-bg' => '#EBF7EA', 'accent-line' => '#BCE5BB', 'sel-1' => '#24851F', 'sel-2' => '#1B6B19'],
        'indigo' => ['accent' => '#4338CA', 'accent-bg' => '#ECEDFE', 'accent-line' => '#C7CCFB', 'sel-1' => '#4F46E5', 'sel-2' => '#3730A3'],
        'violet' => ['accent' => '#6D28D9', 'accent-bg' => '#F1EBFE', 'accent-line' => '#D9C8FB', 'sel-1' => '#7C3AED', 'sel-2' => '#5B21B6'],
    ];

    private const LOGO = 'app-logo.png';

    /** Chiều cao logo trong thư; ảnh nhúng to gấp đôi để nét trên màn hình mật độ cao */
    private const LOGO_HEIGHT = 40;

    private const LOGO_MAX_WIDTH = 260;

    private static string $accent = 'blue';

    /** Đặt màu cho thư sắp gửi; gọi trước khi dựng thư */
    public static function for(mixed $notifiable): void
    {
        $default = rescue(fn () => Preferences::defaults()['accent'], 'blue', report: false);
        $accent = $notifiable instanceof User ? ($notifiable->preferences['accent'] ?? $default) : $default;
        self::$accent = isset(self::COLORS[$accent]) ? $accent : 'blue';
    }

    public static function color(string $name): string
    {
        return self::COLORS[self::$accent][$name];
    }

    /**
     * Logo để đặt vào đầu thư; null = chưa có logo, thư vẽ dấu tick và tên hệ thống.
     *
     * @return array{src: string, width: int, height: int, name: bool}|null
     */
    public static function logo(): ?array
    {
        $image = self::png();

        return $image === null ? null : [
            'src' => 'cid:'.self::LOGO, 'width' => $image['width'], 'height' => $image['height'],
            'name' => (bool) rescue(fn () => GeneralSettings::showName(), true, report: false),
        ];
    }

    /** Nhúng logo vào chính lá thư: hộp thư không tải được ảnh từ máy nội bộ, và nhiều nơi chặn ảnh ngoài */
    public static function embed(Email $email): void
    {
        if (! str_contains((string) $email->getHtmlBody(), 'cid:'.self::LOGO)) {
            return;
        }

        $image = self::png();

        if ($image !== null) {
            $email->embed($image['bytes'], self::LOGO, 'image/png');
        }
    }

    /** @return array{bytes: string, width: int, height: int}|null */
    private static function png(): ?array
    {
        return rescue(function (): ?array {
            $path = SystemSetting::get('general.logo');
            $bytes = $path === null ? null : Storage::disk(config('uploads.disk'))->get($path);
            // logo lưu dạng webp, Outlook không đọc được: đổi sang png
            $source = $bytes === null || ! function_exists('imagecreatefromstring') ? false : imagecreatefromstring($bytes);

            if ($source === false) {
                return null;
            }

            [$w, $h] = [imagesx($source), imagesy($source)];
            $scale = min(self::LOGO_HEIGHT / $h, self::LOGO_MAX_WIDTH / $w);
            [$width, $height] = [max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale))];
            $image = imagecreatetruecolor($width * 2, $height * 2);
            imagealphablending($image, false);
            imagesavealpha($image, true);
            imagecopyresampled($image, $source, 0, 0, 0, 0, $width * 2, $height * 2, $w, $h);
            ob_start();
            imagepng($image);

            return ['bytes' => (string) ob_get_clean(), 'width' => $width, 'height' => $height];
        }, null, report: false);
    }
}
