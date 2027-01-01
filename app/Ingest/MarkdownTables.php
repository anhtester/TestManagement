<?php

namespace App\Ingest;

/**
 * Đọc bảng Markdown kèm tiêu đề mục chứa nó. Không biết gì về requirement hay test case.
 *
 * @phpstan-type Row array{line: int, cells: array<string, string>, error: string|null, repaired: bool, group?: string}
 * @phpstan-type Table array{line: int, headers: list<string>, headings: array<int, string>, rows: list<Row>}
 */
class MarkdownTables
{
    /** Số dòng tối đa của một ô bị xuống dòng thật giữa chừng */
    private const MAX_BROKEN = 40;

    /**
     * Nắn những cách viết lệch mà nghĩa vẫn rõ, trước khi đọc bảng: BOM ở đầu file, cả file bọc trong ```markdown, bảng không có
     * dấu | ở hai đầu, ô bị xuống dòng thật thay vì <br>. Số dòng giữ nguyên để thông báo chỉ đúng chỗ.
     *
     * compact: bỏ hẳn các dòng đã gộp vào dòng trên (dùng khi ghi lại file), số dòng khi đó tính theo nội dung trả về.
     */
    public static function repair(string $markdown, bool $compact = false): string
    {
        $markdown = str_replace("\u{FEFF}", '', $markdown);
        $lines = preg_split('/\R/u', $markdown) ?: [];
        $original = $lines;
        $merged = [];
        self::unwrap($lines);
        $fenced = false;
        $width = 0; // số cột của bảng đang đọc, 0 là ngoài bảng
        $bordered = $blank = false; // dòng tên cột có dấu | ở đầu; vừa qua một dòng trống
        $count = count($lines);

        for ($i = 0; $i < $count; $i++) {
            $line = trim($lines[$i]);

            if (preg_match('/^(```|~~~)/', $line)) {
                $fenced = ! $fenced;
                $width = 0;
            }

            if ($fenced || $line === '') {
                $blank = true;

                continue;
            }

            [$apart, $blank] = [$blank, false];
            $next = trim($lines[$i + 1] ?? '');

            if (str_contains($line, '|') && preg_match('/^\|?\s*:?-{2,}:?\s*(?:\|\s*:?-{2,}:?\s*)+\|?$/', $next)) {
                $bordered = str_starts_with($line, '|');
                [$lines[$i], $lines[$i + 1]] = [self::outer($lines[$i]), self::outer($lines[$i + 1])];
                $width = count(self::split($lines[$i]));
                $i++;

                continue;
            }

            if ($width === 0 || ! str_contains($line, '|') || str_starts_with($line, '#')) {
                $width = 0;

                continue;
            }

            // bảng đã xong, đây là đoạn văn có dấu | ("trạng thái `active | locked`"): không biến thành một dòng thiếu ô
            if ($apart && $bordered && ! str_starts_with($line, '|') && ($width < 3 || count(self::split(self::outer($line))) !== $width)) {
                $width = 0;

                continue;
            }

            if (! str_starts_with($line, '|')) {
                $lines[$i] = self::outer($lines[$i]);
            } elseif (! str_ends_with($line, '|') && count(self::split($line)) < $width) {
                self::join($lines, $i, $width, $merged);
            }
        }

        if ($lines === $original) {
            return $markdown;
        }

        return implode(str_contains($markdown, "\r\n") ? "\r\n" : "\n", $compact ? array_diff_key($lines, $merged) : $lines);
    }

    /**
     * Cả file nằm trong một khối ```: AI hay trả lời như vậy rồi người dùng lưu nguyên.
     *
     * @param  array<int, string>  $lines
     */
    private static function unwrap(array &$lines): void
    {
        $used = array_keys(array_filter($lines, fn (string $l) => trim($l) !== ''));
        $fences = array_keys(array_filter($lines, fn (string $l) => (bool) preg_match('/^\s*(```|~~~)/', $l)));

        if (count($fences) < 2 || $fences[0] !== $used[0] || end($fences) !== end($used) || ! preg_match('/^\s*(?:```+|~~~+)\s*(markdown|md)?\s*$/i', $lines[$fences[0]], $m)) {
            return;
        }

        // không ghi là markdown thì phải chắc chỉ có đúng một khối
        if (isset($m[1]) || count($fences) === 2) {
            $lines[$fences[0]] = $lines[end($fences)] = '';
        }
    }

    /** Thêm dấu | ở hai đầu dòng nếu thiếu */
    private static function outer(string $line): string
    {
        $line = trim($line);

        return (str_starts_with($line, '|') ? '' : '| ').$line.(preg_match('/(?<!\\\\)\|$/', $line) ? '' : ' |');
    }

    /**
     * Ô bị xuống dòng thật: gộp các dòng sau vào tới khi đủ số cột. Không đủ được thì để nguyên cho người dùng tự sửa.
     *
     * @param  array<int, string>  $lines
     * @param  array<int, true>  $merged
     */
    private static function join(array &$lines, int $at, int $width, array &$merged): void
    {
        $row = rtrim($lines[$at]);
        $taken = [];

        for ($j = $at + 1; $j < min(count($lines), $at + self::MAX_BROKEN); $j++) {
            $line = trim($lines[$j]);

            if ($line === '') {
                $taken[$j] = true;

                continue;
            }

            if (preg_match('/^(?:\||#{1,6}\s|```|~~~)/', $line)) {
                return;
            }

            $row .= '<br>'.$line;
            $taken[$j] = true;
            $cells = count(self::split($row));

            if ($cells === $width && str_ends_with($line, '|')) {
                $lines[$at] = $row;
                $merged += $taken;

                foreach (array_keys($taken) as $k) {
                    $lines[$k] = '';
                }

                return;
            }

            if ($cells > $width) {
                return;
            }
        }
    }

    /** @return list<Table> */
    public static function read(string $markdown): array
    {
        $lines = preg_split('/\R/u', $markdown) ?: [];
        $tables = [];
        $headings = [];
        $table = null;
        $fenced = false;

        foreach ($lines as $i => $raw) {
            $line = trim($raw);

            if (preg_match('/^(```|~~~)/', $line)) {
                $fenced = ! $fenced;
            }

            // dòng trống lọt vào giữa bảng: các dòng sau vẫn thuộc bảng đó, bỏ đi là mất dữ liệu mà không ai biết
            if ($line === '' && ! $fenced) {
                continue;
            }

            if ($fenced || ! str_starts_with($line, '|')) {
                if ($table !== null) {
                    $tables[] = $table;
                    $table = null;
                }

                if (! $fenced && preg_match('/^(#{1,6})\s+(.*)$/u', $line, $m)) {
                    $level = strlen($m[1]);
                    // mục mới đóng mọi mục con của mục cùng cấp trước đó
                    $headings = array_filter($headings, fn (int $l) => $l < $level, ARRAY_FILTER_USE_KEY);
                    $headings[$level] = trim($m[2]);
                }

                continue;
            }

            // dòng tiêu đề cột = dòng có dòng gạch ngang ngay sau; hai bảng viết liền nhau vẫn tách đúng
            if (isset($lines[$i + 1]) && self::isSeparator($lines[$i + 1])) {
                if ($table !== null) {
                    $tables[] = $table;
                }

                $table = [
                    'line' => $i + 1,
                    // bảng hai cột không tên (chi tiết FAIL của báo cáo): đánh số để không cột nào mất
                    'headers' => self::distinct(array_map(fn (string $h, int $n) => self::plain($h) ?: ($n === 0 ? '' : "#{$n}"), $h = self::split($line), array_keys($h))),
                    'headings' => $headings,
                    'rows' => [],
                ];

                continue;
            }

            if ($table !== null && ! self::isSeparator($line)) {
                $table['rows'][] = self::row($line, $i + 1, $table['headers']);
            }
        }

        if ($table !== null) {
            $tables[] = $table;
        }

        return $tables;
    }

    /**
     * Hai cột trùng tên: cột sau thêm số ("Note (2)"), không thì cột sau đè mất chữ của cột trước.
     *
     * @param  list<string>  $headers
     * @return list<string>
     */
    public static function distinct(array $headers): array
    {
        $used = [];

        foreach ($headers as $i => $name) {
            for ($n = 2, $unique = $name; isset($used[$unique]) || ($n > 2 && in_array($unique, $headers, true)); $n++) {
                $unique = "{$name} ({$n})";
            }

            $used[$unique] = true;
            $headers[$i] = $unique;
        }

        return $headers;
    }

    /** Bỏ dấu đậm, nghiêng, code, gạch ngang của một ô ngắn (mã, tên cột, trạng thái) */
    public static function plain(string $cell): string
    {
        return trim((string) preg_replace('/\*\*|__|~~|`|(?<![\w*])\*(?!\*)|(?<!\*)\*(?![\w*])/u', '', $cell));
    }

    /**
     * @param  list<string>  $headers
     * @return Row
     */
    private static function row(string $line, int $number, array $headers): array
    {
        $cells = self::split($line);
        $repaired = false;

        // dấu | nằm trong `code` mà quên viết \|: coi cả đoạn code là một khối rồi thử lại
        if (count($cells) !== count($headers)) {
            $again = self::split($line, codeIsAtomic: true);

            if (count($again) === count($headers)) {
                [$cells, $repaired] = [$again, true];
            }
        }

        // ô trống thừa ở cuối, hoặc cả dòng chỉ có một ô (dòng tên nhóm): không mất chữ nào khi nắn cho đủ cột
        if (count($cells) > count($headers) && implode('', array_slice($cells, count($headers))) === '') {
            $cells = array_slice($cells, 0, count($headers));
        } elseif (count($cells) === 1) {
            $cells = array_pad($cells, count($headers), '');
        }

        $ok = count($cells) === count($headers);

        return [
            'line' => $number,
            // lệch cột thì vẫn trả ô đầu để người dùng biết là dòng nào
            'cells' => $ok ? array_combine($headers, $cells) : [$headers[0] => $cells[0] ?? ''],
            'error' => $ok ? null : Message::get(count($cells) < count($headers) ? 'columns_short' : 'columns_mismatch', ['got' => count($cells), 'want' => count($headers)]),
            'repaired' => $repaired,
        ];
    }

    private static function isSeparator(string $line): bool
    {
        return (bool) preg_match('/^\s*\|(\s*:?-+:?\s*\|)+\s*$/', $line);
    }

    /** @return list<string> */
    private static function split(string $line, bool $codeIsAtomic = false): array
    {
        $line = trim($line);

        if (! $codeIsAtomic) {
            $line = (string) preg_replace('/^\||(?<!\\\\)\|$/', '', $line);

            return array_map(fn (string $c) => str_replace('\\|', '|', trim($c)), preg_split('/(?<!\\\\)\|/', $line) ?: []);
        }

        $cells = [''];
        $inCode = false;
        $length = strlen($line);

        // mọi ký tự cần xét đều là ASCII nên duyệt theo byte không làm hỏng chữ tiếng Việt
        for ($i = str_starts_with($line, '|') ? 1 : 0; $i < $length; $i++) {
            $char = $line[$i];

            if ($char === '\\' && ($line[$i + 1] ?? '') === '|') {
                $cells[count($cells) - 1] .= '|';
                $i++;

                continue;
            }

            if ($char === '`') {
                $inCode = ! $inCode;
            }

            if ($char === '|' && ! $inCode) {
                $cells[] = '';

                continue;
            }

            $cells[count($cells) - 1] .= $char;
        }

        // dấu | cuối dòng sinh thêm một ô rỗng
        if (count($cells) > 1 && trim($cells[count($cells) - 1]) === '') {
            array_pop($cells);
        }

        return array_map(trim(...), $cells);
    }
}
