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

    /** Kiểu chia cột của một hàng ở trang Tổng quan (resources/js/lib/dashboard-layout.ts, COLUMNS) */
    public const DASHBOARD_COLUMNS = ['one', 'half', 'wide-left', 'wide-right', 'center', 'three', 'four'];

    /** Danh sách mã nằm ngoài các hàng: widget đang ẩn, thứ tự thẻ số liệu, thẻ đang ẩn */
    private const DASHBOARD_LISTS = ['hidden', 'stats', 'stats_hidden'];

    private const DASHBOARD_ROWS = 20;

    /** Chặn phình cột preferences nếu bị gọi bừa */
    private const DASHBOARD_MAX = 40;

    private const DASHBOARD_ID = '/^[a-z][a-z_-]{0,39}$/';

    /** Tuỳ chỉnh cột: số bảng, số cột mỗi bảng, mã bảng và mã cột (resources/js/hooks/use-columns.ts) */
    private const COLUMN_TABLES = 40;

    private const COLUMN_MAX = 60;

    private const COLUMN_ID = '/^[A-Za-z][A-Za-z0-9_-]{0,39}$/';

    /** Của riêng tài khoản, không ghi vào cookie */
    private const ACCOUNT_ONLY = ['dashboard', 'columns'];

    /** Cỡ chữ gốc (px); tiêu đề, số lớn cộng thêm từ số này (tokens.css, --fs-base). */
    public const TEXT_SIZE = 15;

    public const TEXT_SIZE_MIN = 12;

    public const TEXT_SIZE_MAX = 24;

    /** Ngôn ngữ của người nhận thư, thông báo: chưa chọn thì theo mặc định của hệ thống, không theo người đang bấm gửi */
    public static function langOf(User $user): string
    {
        return (string) ($user->preferences['lang'] ?? self::defaults()['lang']);
    }

    /** @return array{lang: string, theme: string, primary: string, accent: string, sidebar: string, density: string, text_size: int, text_weight: string, per_page: int, ticket_view: string, dashboard: array<string, mixed>|null, columns: array<string, mixed>} */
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
            // bảng nào chưa chỉnh thì không có ở đây
            'columns' => [],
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
            // bố cục Tổng quan: nhiều hàng, mỗi hàng 1 đến 4 ô, mỗi ô một danh sách mã widget
            'dashboard' => ['sometimes', 'nullable', 'array:rows,'.implode(',', self::DASHBOARD_LISTS)],
            'dashboard.rows' => ['array', 'list', 'max:'.self::DASHBOARD_ROWS],
            'dashboard.rows.*' => ['array:columns,cells'],
            'dashboard.rows.*.columns' => ['required', 'string', 'in:'.implode(',', self::DASHBOARD_COLUMNS)],
            'dashboard.rows.*.cells' => ['required', 'array', 'list', 'max:4'],
            'dashboard.rows.*.cells.*' => ['array', 'list', 'max:'.self::DASHBOARD_MAX],
            'dashboard.rows.*.cells.*.*' => $widget = ['string', 'regex:'.self::DASHBOARD_ID],
            ...array_fill_keys(array_map(fn (string $list): string => "dashboard.{$list}", self::DASHBOARD_LISTS), ['array', 'list', 'max:'.self::DASHBOARD_MAX]),
            ...array_fill_keys(array_map(fn (string $list): string => "dashboard.{$list}.*", self::DASHBOARD_LISTS), $widget),
            // tuỳ chỉnh cột: gửi bảng nào đổi bảng đó, null là về mặc định
            'columns' => ['sometimes', 'array', 'max:'.self::COLUMN_TABLES],
            'columns.*' => ['nullable', 'array:order,hidden,pins'],
            'columns.*.order' => $ids = ['array', 'list', 'max:'.self::COLUMN_MAX],
            'columns.*.order.*' => $id = ['string', 'regex:'.self::COLUMN_ID],
            'columns.*.hidden' => $ids,
            'columns.*.hidden.*' => $id,
            'columns.*.pins' => ['array', 'max:'.self::COLUMN_MAX],
            'columns.*.pins.*' => ['string', 'in:left,right'],
        ];
    }

    /**
     * Giữ lại các khoá hợp lệ, bỏ giá trị lạ (cookie bị sửa tay, dữ liệu cũ).
     *
     * @param  array<string, mixed>  $values
     * @return array{lang?: string, theme?: string, primary?: string, accent?: string, sidebar?: string, density?: string, text_size?: int, text_weight?: string, per_page?: int, ticket_view?: string, dashboard?: array<string, mixed>|null, columns?: array<string, mixed>}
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

        if (is_array($values['columns'] ?? null)) {
            $clean['columns'] = self::columns($values['columns']);
        }

        return $clean;
    }

    /**
     * @param  array<mixed>  $layout
     * @return array<string, mixed>
     */
    private static function dashboard(array $layout): array
    {
        $ids = fn (mixed $list): array => array_slice(array_values(array_unique(
            array_filter(is_array($list) ? $list : [], fn ($id) => is_string($id) && preg_match(self::DASHBOARD_ID, $id) === 1),
        )), 0, self::DASHBOARD_MAX);

        // bản lưu trước khi có nhiều hàng (25-12-2026): giữ ba vùng cũ, trình duyệt đổi sang hàng
        if (! isset($layout['rows'])) {
            return array_map($ids, array_intersect_key($layout, array_flip(['top', 'left', 'right', ...self::DASHBOARD_LISTS])));
        }

        $rows = array_filter(is_array($layout['rows']) ? $layout['rows'] : [], fn ($row) => is_array($row)
            && in_array($row['columns'] ?? null, self::DASHBOARD_COLUMNS, true) && is_array($row['cells'] ?? null));

        return [
            'rows' => array_map(fn (array $row): array => ['columns' => $row['columns'], 'cells' => array_map($ids, array_slice(array_values($row['cells']), 0, 4))], array_slice(array_values($rows), 0, self::DASHBOARD_ROWS)),
            ...array_map($ids, array_intersect_key($layout, array_flip(self::DASHBOARD_LISTS))),
        ];
    }

    /**
     * Cột của từng bảng: thứ tự, cột ẩn, cột ghim. Bảng null (về mặc định) giữ lại để merge() biết mà bỏ.
     *
     * @param  array<mixed>  $tables
     * @return array<string, array{order: list<string>, hidden: list<string>, pins: array<string, string>}|null>
     */
    private static function columns(array $tables): array
    {
        $valid = fn (mixed $id): bool => is_string($id) && preg_match(self::COLUMN_ID, $id) === 1;
        $ids = fn (mixed $list): array => array_slice(array_values(array_unique(array_filter(is_array($list) ? $list : [], $valid))), 0, self::COLUMN_MAX);
        $clean = [];

        foreach (array_slice(array_filter($tables, $valid, ARRAY_FILTER_USE_KEY), 0, self::COLUMN_TABLES, true) as $table => $layout) {
            $pins = is_array($layout) && is_array($layout['pins'] ?? null) ? $layout['pins'] : [];
            $clean[$table] = is_array($layout) ? [
                'order' => $ids($layout['order'] ?? null),
                'hidden' => $ids($layout['hidden'] ?? null),
                'pins' => array_slice(array_filter($pins, fn (mixed $side, mixed $id): bool => $valid($id) && in_array($side, ['left', 'right'], true), ARRAY_FILTER_USE_BOTH), 0, self::COLUMN_MAX),
            ] : null;
        }

        return $clean;
    }

    /**
     * Ghép thay đổi vào cài đặt đang có: khoá nào gửi thì đổi khoá đó, riêng tuỳ chỉnh cột đổi từng bảng.
     *
     * @param  array<string, mixed>  $current
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    public static function merge(array $current, array $changes): array
    {
        if (isset($changes['columns'])) {
            $tables = array_filter([...(array) ($current['columns'] ?? []), ...$changes['columns']]);
            $changes['columns'] = array_slice($tables, -self::COLUMN_TABLES, null, true);
        }

        return array_merge($current, $changes);
    }

    /**
     * Phần ghi vào cookie. Bố cục Tổng quan, tuỳ chỉnh cột là của riêng tài khoản: để trong cookie thì người khác đăng nhập trên cùng máy
     * sẽ nhận bố cục của người trước.
     *
     * @param  array<string, mixed>  $values
     */
    public static function toCookie(array $values): string
    {
        return (string) json_encode(Arr::except($values, self::ACCOUNT_ONLY));
    }

    /** @return array{lang?: string, theme?: string, primary?: string, accent?: string, sidebar?: string, density?: string, text_size?: int, text_weight?: string, per_page?: int, ticket_view?: string, dashboard?: array<string, mixed>|null, columns?: array<string, mixed>} */
    public static function fromCookie(Request $request): array
    {
        $raw = $request->cookie(self::COOKIE);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($decoded) ? self::sanitize(Arr::except($decoded, self::ACCOUNT_ONLY)) : [];
    }

    /** @return array{lang: string, theme: string, primary: string, accent: string, sidebar: string, density: string, text_size: int, text_weight: string, per_page: int, ticket_view: string, dashboard: array<string, mixed>|null, columns: array<string, mixed>} */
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
