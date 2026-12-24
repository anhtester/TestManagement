<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * Cài đặt giao diện của từng người (UI Kit: design/ui-kit/theme.js).
 *
 * Người đã đăng nhập: lưu ở cột users.preferences. Khách: lưu ở cookie "tm_prefs" (JSON).
 * Thứ tự ưu tiên: tài khoản > cookie > mặc định.
 */
class Preferences
{
    public const COOKIE = 'tm_prefs';

    public const LOCALES = ['vi', 'en'];

    public const THEMES = ['light', 'dark', 'system'];

    /** Màu "đang chọn". Cam luôn dành cho hành động chính nên không nằm ở đây. */
    public const ACCENTS = ['blue', 'green', 'teal', 'indigo', 'violet'];

    /** Màu nút chính (tokens.css, [data-primary]). blue = xanh da trời, mặc định */
    public const PRIMARIES = ['blue', 'cyan', 'teal', 'green', 'amber', 'orange', 'red', 'pink', 'violet', 'indigo', 'emerald'];

    public const DENSITIES = ['compact', 'default', 'comfortable'];

    /** Độ đậm của nút, menu, nhãn, tiêu đề (tokens.css, [data-weight]). */
    public const TEXT_WEIGHTS = ['default', 'medium', 'light'];

    /** Cỡ chữ gốc (px); tiêu đề, số lớn cộng thêm từ số này (tokens.css, --fs-base). */
    public const TEXT_SIZE = 15;

    public const TEXT_SIZE_MIN = 12;

    public const TEXT_SIZE_MAX = 24;

    /** @return array{lang: string, theme: string, primary: string, accent: string, sidebar: string, density: string, text_size: int, text_weight: string} */
    public static function defaults(): array
    {
        return [
            'lang' => in_array(config('app.locale'), self::LOCALES, true) ? config('app.locale') : 'vi',
            'theme' => 'system',
            'primary' => 'blue',
            'accent' => 'blue',
            'sidebar' => 'default',
            'density' => 'default',
            'text_size' => self::TEXT_SIZE,
            'text_weight' => 'default',
        ];
    }

    /**
     * Quy tắc kiểm tra cho request cập nhật. Mọi khoá đều tuỳ chọn: gửi khoá nào đổi khoá đó.
     *
     * @return array<string, array<int, string>>
     */
    public static function rules(): array
    {
        return [
            'lang' => ['sometimes', 'string', 'in:'.implode(',', self::LOCALES)],
            'theme' => ['sometimes', 'string', 'in:'.implode(',', self::THEMES)],
            'primary' => ['sometimes', 'string', 'in:'.implode(',', self::PRIMARIES)],
            'accent' => ['sometimes', 'string', 'in:'.implode(',', self::ACCENTS)],
            'sidebar' => ['sometimes', 'string', 'regex:/^(default|#[0-9A-Fa-f]{6})$/'],
            'density' => ['sometimes', 'string', 'in:'.implode(',', self::DENSITIES)],
            'text_size' => ['sometimes', 'integer', 'between:'.self::TEXT_SIZE_MIN.','.self::TEXT_SIZE_MAX],
            'text_weight' => ['sometimes', 'string', 'in:'.implode(',', self::TEXT_WEIGHTS)],
        ];
    }

    /**
     * Giữ lại các khoá hợp lệ, bỏ giá trị lạ (cookie bị sửa tay, dữ liệu cũ).
     *
     * @param  array<string, mixed>  $values
     * @return array{lang?: string, theme?: string, primary?: string, accent?: string, sidebar?: string, density?: string, text_size?: int, text_weight?: string}
     */
    public static function sanitize(array $values): array
    {
        $clean = [];
        $allowed = [
            'lang' => self::LOCALES,
            'theme' => self::THEMES,
            'primary' => self::PRIMARIES,
            'accent' => self::ACCENTS,
            'density' => self::DENSITIES,
            'text_weight' => self::TEXT_WEIGHTS,
        ];

        foreach ($allowed as $key => $options) {
            if (isset($values[$key]) && in_array($values[$key], $options, true)) {
                $clean[$key] = $values[$key];
            }
        }

        if (isset($values['sidebar']) && is_string($values['sidebar'])
            && preg_match('/^(default|#[0-9A-Fa-f]{6})$/', $values['sidebar'])) {
            $clean['sidebar'] = $values['sidebar'] === 'default' ? 'default' : strtoupper($values['sidebar']);
        }

        $size = filter_var($values['text_size'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => self::TEXT_SIZE_MIN, 'max_range' => self::TEXT_SIZE_MAX],
        ]);

        if ($size !== false) {
            $clean['text_size'] = $size;
        }

        return $clean;
    }

    /** @return array{lang?: string, theme?: string, primary?: string, accent?: string, sidebar?: string, density?: string, text_size?: int, text_weight?: string} */
    public static function fromCookie(Request $request): array
    {
        $raw = $request->cookie(self::COOKIE);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($decoded) ? self::sanitize($decoded) : [];
    }

    /** @return array{lang: string, theme: string, primary: string, accent: string, sidebar: string, density: string, text_size: int, text_weight: string} */
    public static function resolve(Request $request): array
    {
        /** @var User|null $user */
        $user = $request->user();

        return array_merge(
            self::defaults(),
            self::fromCookie($request),
            $user ? self::sanitize($user->preferences ?? []) : [],
        );
    }
}
