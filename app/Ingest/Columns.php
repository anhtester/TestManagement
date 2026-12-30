<?php

namespace App\Ingest;

/** Nhận ra bảng và tên cột theo config/formats.php. Không biết gì về nội dung từng dòng. */
class Columns
{
    /**
     * Bảng này là bảng gì, null nếu không phải bảng dữ liệu.
     *
     * @param  list<string>  $headers
     */
    public static function type(array $headers): ?string
    {
        foreach (self::tables() as $type => $table) {
            $found = array_values(self::map($type, $headers));

            if (array_diff($table['match']['all'], $found) === [] && count(array_intersect($table['match']['any'], $found)) >= $table['match']['min']) {
                return $type;
            }
        }

        return null;
    }

    /**
     * Tên cột trong file => tên chuẩn. Hai cột cùng nghĩa trong một bảng thì cột mang tên chuẩn (hoặc cột đứng trước)
     * được nhận, cột kia là cột thêm.
     *
     * @param  list<string>  $headers
     * @return array<string, string>
     */
    public static function map(string $type, array $headers): array
    {
        $map = $taken = [];

        // cách viết càng gần tên chuẩn càng được nhận trước: đúng từng chữ, bỏ ký hiệu, bỏ phần trong ngoặc, một vế của "Steps / Các bước"
        foreach (range(0, 3) as $pass) {
            foreach ($headers as $header) {
                $name = self::canonical($type, $header, $pass);

                if ($name !== null && ! isset($map[$header]) && ! isset($taken[$name])) {
                    $map[$header] = $name;
                    $taken[$name] = true;
                }
            }
        }

        return $map;
    }

    /**
     * Cột chuẩn mà bảng không có, tách cột bắt buộc và cột thường.
     *
     * @param  list<string>  $found  tên chuẩn đã thấy
     * @return array{0: list<string>, 1: list<string>}
     */
    public static function missing(string $type, array $found): array
    {
        $table = self::tables()[$type];
        $absent = array_values(array_diff(array_keys($table['columns']), $found, $table['optional'] ?? []));

        return [array_values(array_intersect($absent, $table['core'])), array_values(array_diff($absent, $table['core']))];
    }

    /**
     * Bảng không nhận ra nhưng giống bảng dữ liệu tới mức nên hỏi lại: có mã và ít nhất ba cột quen, hoặc bốn cột quen.
     * Bảng thống kê, ma trận truy vết trong tài liệu cũng có cột mã nên không báo chỉ vì có mã.
     *
     * @param  list<string>  $headers
     */
    public static function nearMiss(array $headers): ?string
    {
        foreach (['test_case', 'requirement'] as $type) {
            $found = self::map($type, $headers);
            $key = self::tables()[$type]['match']['all'][0];

            if (count($found) >= (in_array($key, $found, true) ? 4 : 5)) {
                return $type;
            }
        }

        return null;
    }

    /** Giá trị hệ thống ứng với chữ trong ô; chữ không có trong danh sách thì trả nguyên */
    public static function value(string $column, string $cell): string
    {
        return config('formats.values')[$column][mb_strtolower(trim($cell))] ?? $cell;
    }

    private static function canonical(string $type, string $header, int $pass): ?string
    {
        $columns = self::tables()[$type]['columns'];

        if ($pass === 0) {
            return isset($columns[$header]) ? $header : null;
        }

        $forms = array_filter(array_map(self::plain(...), match ($pass) {
            1 => [$header],
            2 => [(string) preg_replace('/\([^)]*\)/u', '', $header)],
            default => preg_split('~\s*[/|]\s*~u', $header) ?: [],
        }), fn (string $form) => $form !== '');

        foreach ($columns as $name => $aliases) {
            if (array_intersect($forms, array_map(self::plain(...), [$name, ...$aliases])) !== []) {
                return $name;
            }
        }

        return null;
    }

    /** TC-ID, tc_id, 🆔 TC ID → tc id */
    private static function plain(string $name): string
    {
        return trim((string) preg_replace('/[^\p{L}\p{M}\p{N}]+/u', ' ', mb_strtolower($name)));
    }

    /** @return array<string, array{match: array{all: list<string>, any: list<string>, min: int}, core: list<string>, columns: array<string, list<string>>, optional?: list<string>}> */
    private static function tables(): array
    {
        return config('formats.tables');
    }
}
