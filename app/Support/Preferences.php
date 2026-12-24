<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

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

    /** Số dòng mỗi trang của danh sách */
    public const PER_PAGES = [25, 50, 100];

    /** Trang mở ra khi bấm mục Ticket của dự án */
    public const TICKET_VIEWS = ['board', 'backlog', 'list'];

    /**
     * Bố cục trang Tổng quan: mỗi vùng là danh sách mã widget theo thứ tự hiện; stats là các thẻ số liệu.
     * Danh sách widget khai ở resources/js/lib/dashboard-layout.ts, nơi bỏ mã không còn và thêm widget mới vào bản lưu cũ.
     */
    public const DASHBOARD_LISTS = ['top', 'left', 'right', 'hidden', 'stats', 'stats_hidden'];

    /** Chặn phình cột preferences nếu bị gọi bừa */
    private const DASHBOARD_MAX = 40;

    private const DASHBOARD_ID = '/^[a-z][a-z_-]{0,39}$/';

    /** Cỡ chữ gốc (px); tiêu đề, số lớn cộng thêm từ số này (tokens.css, --fs-base). */
    public const TEXT_SIZE = 15;

    public const TEXT_SIZE_MIN = 12;

    public const TEXT_SIZE_MAX = 24;

    /** @return array{lang: string, theme: string, primary: string, accent: string, sidebar: string, density: string, text_size: int, text_weight: string, per_page: int, ticket_view: string, dashboard: array<string, list<string>>|null} */
    public static function defaults(): array
    {
        return [
            // không đọc app.locale: HandlePreferences đã đổi nó theo ngôn ngữ của người đang xem
            'lang' => in_array(config('app.default_locale'), self::LOCALES, true) ? config('app.default_locale') : 'vi',
            'theme' => 'system',
            'primary' => 'blue',
            'accent' => 'blue',
            'sidebar' => 'default',
            'density' => 'default',
            'text_size' => self::TEXT_SIZE,
            'text_weight' => 'default',
            'per_page' => 50,
            'ticket_view' => 'board',
            // null: bố cục mặc định
            'dashboard' => null,
            // Admin đặt sẵn cho người mới ở Cài đặt chung (GeneralSettings::apply)
            ...self::sanitize((array) config('app.look', [])),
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
            'per_page' => ['sometimes', 'integer', 'in:'.implode(',', self::PER_PAGES)],
            'ticket_view' => ['sometimes', 'string', 'in:'.implode(',', self::TICKET_VIEWS)],
            'dashboard' => ['sometimes', 'nullable', 'array:'.implode(',', self::DASHBOARD_LISTS)],
            'dashboard.*' => ['array', 'list', 'max:'.self::DASHBOARD_MAX],
            'dashboard.*.*' => ['string', 'regex:'.self::DASHBOARD_ID],
        ];
    }

    /**
     * Giữ lại các khoá hợp lệ, bỏ giá trị lạ (cookie bị sửa tay, dữ liệu cũ).
     *
     * @param  array<string, mixed>  $values
     * @return array{lang?: string, theme?: string, primary?: string, accent?: string, sidebar?: string, density?: string, text_size?: int, text_weight?: string, per_page?: int, ticket_view?: string, dashboard?: array<string, list<string>>|null}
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
            'ticket_view' => self::TICKET_VIEWS,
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

        if (in_array((int) ($values['per_page'] ?? 0), self::PER_PAGES, true)) {
            $clean['per_page'] = (int) $values['per_page'];
        }

        if (array_key_exists('dashboard', $values)) {
            $clean['dashboard'] = is_array($values['dashboard']) ? self::dashboard($values['dashboard']) : null;
        }

        return $clean;
    }

    /**
     * @param  array<mixed>  $lists
     * @return array<string, list<string>>
     */
    private static function dashboard(array $lists): array
    {
        $clean = [];

        foreach (self::DASHBOARD_LISTS as $list) {
            $ids = array_filter((array) ($lists[$list] ?? []), fn ($id) => is_string($id) && preg_match(self::DASHBOARD_ID, $id) === 1);
            $clean[$list] = array_slice(array_values(array_unique($ids)), 0, self::DASHBOARD_MAX);
        }

        return $clean;
    }

    /**
     * Phần ghi vào cookie. Bố cục Tổng quan là của riêng tài khoản: để trong cookie thì người khác đăng nhập trên cùng máy
     * sẽ nhận bố cục của người trước.
     *
     * @param  array<string, mixed>  $values
     */
    public static function toCookie(array $values): string
    {
        return (string) json_encode(Arr::except($values, 'dashboard'));
    }

    /** @return array{lang?: string, theme?: string, primary?: string, accent?: string, sidebar?: string, density?: string, text_size?: int, text_weight?: string, per_page?: int, ticket_view?: string, dashboard?: array<string, list<string>>|null} */
    public static function fromCookie(Request $request): array
    {
        $raw = $request->cookie(self::COOKIE);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($decoded) ? self::sanitize(Arr::except($decoded, 'dashboard')) : [];
    }

    /** @return array{lang: string, theme: string, primary: string, accent: string, sidebar: string, density: string, text_size: int, text_weight: string, per_page: int, ticket_view: string, dashboard: array<string, list<string>>|null} */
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

    /** Số dòng mỗi trang người đang xem đã chọn */
    public static function perPage(Request $request): int
    {
        return ($request->attributes->get('preferences') ?? self::resolve($request))['per_page'];
    }
}
