<?php

namespace App\Ingest;

use App\Enums\Platform;
use App\Enums\Resolution;
use App\Enums\RetestResult;
use App\Enums\Severity;

/**
 * BUG_*.md của repo skills (skills-bug-reporter), và danh mục docs/bugs/README.md (chỉ lấy cột Trạng thái).
 */
class BugDocument extends TableDocument
{
    public static function matches(string $markdown): bool
    {
        return (bool) preg_match('/^#\s+\[BUG\]/mu', $markdown) || (bool) preg_match('/^\|\s*Mã bug\s*\|.*\|\s*Trạng thái\s*\|/mu', $markdown);
    }

    public function __construct(string $path, string $markdown, ?Platform $platform = null)
    {
        $this->path = $path;
        $tables = MarkdownTables::read($markdown);

        if (! preg_match('/^#\s+\[BUG\]\s*(.+)$/mu', $markdown, $m)) {
            $this->readIndex($tables);

            return;
        }

        $title = mb_substr(MarkdownTables::plain($m[1]), 0, 500);
        [$info, $sections] = self::split($markdown);
        $code = self::code($info['ID'] ?? '') ?? self::code(basename($path, '.md')) ?? '';
        $this->platform = $platform ?? self::platform(preg_match('/`?(web|mobile|api)\b/i', $info['Nền tảng'] ?? '', $m) ? $m[1] : '') ?? $this->platformFromPath();
        $caseLine = $info['Test case liên quan'] ?? '';
        $runs = [];

        foreach ($info as $label => $value) {
            // lần chạy xác nhận lại đứng sau lần chạy gốc: ưu tiên lần sau
            if (str_starts_with($label, 'Execution run') && preg_match('/\b(?:run|retest)_\w+/', $value, $m)) {
                array_unshift($runs, $m[0]);
            }
        }

        $this->bugs[] = [
            'key' => mb_substr($code, 0, 120), 'line' => 1, 'title' => $title,
            'tc_id' => preg_match('/[A-Z][A-Z0-9]*_[A-Z][A-Z0-9]*_TC_\d+/', $caseLine, $m) ? $m[0] : null,
            // file do TestManagement xuất: mã ticket để khớp bug tạo trên web (chưa có mã BUG_… lưu sẵn)
            'ticket' => preg_match('/\b([A-Z][A-Z0-9]*)-(\d+)\b/', $info['Ticket'] ?? '', $t) ? ['code' => $t[1], 'number' => (int) $t[2]] : null,
            'runs' => $runs,
            // tên cột Kanban nếu file do TestManagement xuất; file của repo skills ghi kiểu khác thì theo danh mục bug
            'status' => $info['Trạng thái'] ?? null,
            'resolution' => Resolution::tryFrom(MarkdownTables::plain($info['Kết luận'] ?? ''))?->value,
            'attributes' => [
                'severity' => Severity::fromCell($info['Severity'] ?? '')?->value,
                'priority' => preg_match('/\bP([1-4])\b/', $info['Priority'] ?? '', $m) ? ['critical', 'high', 'medium', 'low'][(int) $m[1] - 1] : null,
                // file do TestManagement xuất mà không có dòng Nền tảng: bug chưa ghi nền tảng, thư mục web/ chỉ là chỗ để file
                'platform' => isset($info['Ticket']) && ! isset($info['Nền tảng']) && $platform === null ? null : $this->platform?->value,
                'environment' => self::short($info['Môi trường'] ?? null, 500),
                'build' => self::short($info['Build / Version'] ?? $info['Build'] ?? null, 255),
                'found_on' => self::date($info['Ngày phát hiện'] ?? ''),
                'steps' => $sections['Steps to Reproduce'] ?? null,
                'expected' => $sections['Expected Result'] ?? null,
                'actual' => $sections['Actual Result'] ?? null,
                'description' => self::description($info, $sections),
            ],
            'retests' => $this->retests($tables),
            'error' => match (true) {
                ! preg_match('/^BUG_\w+$/', $code) => Message::get('bad_bug_id'),
                $title === '' => Message::get('empty_cell', ['column' => '[BUG]']),
                default => null,
            },
        ];
    }

    /** @param  list<array{line: int, headers: list<string>, headings: array<int, string>, rows: list<array{line: int, cells: array<string, string>, error: string|null, repaired: bool}>}>  $tables */
    private function readIndex(array $tables): void
    {
        foreach ($tables as $table) {
            foreach (array_intersect(['Mã bug', 'Trạng thái'], $table['headers']) === ['Mã bug', 'Trạng thái'] ? $table['rows'] : [] as $row) {
                $state = mb_strtolower(MarkdownTables::plain($row['cells']['Trạng thái'] ?? ''));

                if (($code = self::code($row['cells']['Mã bug'])) !== null) {
                    $this->bugStatuses[$code] = match (true) {
                        str_contains($state, 'retest') || str_contains($state, 'đã fix') => 'testing',
                        str_contains($state, 'đang mở') => 'todo',
                        str_contains($state, 'đóng') => 'done',
                        default => 'todo',
                    };
                }
            }
        }
    }

    /**
     * Bảng "Lịch sử retest", cũ trước mới sau (trong file dòng mới nằm trên cùng).
     *
     * @param  list<array{line: int, headers: list<string>, headings: array<int, string>, rows: list<array{line: int, cells: array<string, string>, error: string|null, repaired: bool}>}>  $tables
     * @return list<array<string, string|null>>
     */
    private function retests(array $tables): array
    {
        $found = [];

        foreach ($tables as $table) {
            foreach (in_array('Retest report', $table['headers'], true) ? $table['rows'] : [] as $row) {
                $c = $row['cells'];
                $result = RetestResult::fromCell(MarkdownTables::plain($c['Kết quả'] ?? ''));
                $date = self::date($c['Ngày'] ?? '');

                if ($row['error'] !== null || $result === null || $date === null) {
                    $this->errors[] = Message::get('bad_retest', ['line' => $row['line']]);

                    continue;
                }

                $report = trim($c['Retest report'] ?? '');
                $found[] = [
                    'retested_on' => $date, 'result' => $result->value, 'build' => self::short($c['Build'] ?? null, 255),
                    'note' => self::short($c['Ghi chú'] ?? null, 5000),
                    // sửa câu chữ của ghi chú không biến thành lần retest mới
                    'fingerprint' => sha1("{$date}|{$result->value}|{$report}"),
                    'run' => preg_match('/\b(?:run|retest)_\w+/', $report, $m) ? $m[0] : null,
                ];
            }
        }

        return array_reverse($found);
    }

    /**
     * Các dòng "- **Nhãn:** giá trị" ở mục Thông tin chung, và nội dung từng mục "## …".
     *
     * @return array{0: array<string, string>, 1: array<string, string>}
     */
    private static function split(string $markdown): array
    {
        $info = $sections = [];
        $current = null;
        $fenced = false;

        foreach (preg_split('/\R/u', (string) preg_replace('/<!--.*?-->/su', '', $markdown)) ?: [] as $line) {
            if (preg_match('/^\s*(```|~~~)/', $line)) {
                $fenced = ! $fenced;
            }

            if (! $fenced && preg_match('/^##\s+(.+)$/u', $line, $m)) {
                $current = trim($m[1]);

                continue;
            }

            if ($current === 'Thông tin chung') {
                preg_match('/^\s*[-*]\s+\*\*(.+?):?\*\*:?\s*(.*)$/u', $line, $m) && $info[trim($m[1])] = trim($m[2]);
            } elseif ($current !== null) {
                $sections[$current] = ($sections[$current] ?? '').preg_replace('/^\\\\(\\\\*##\s)/u', '$1', $line)."\n"; // BugMarkdown::inside
            }
        }

        return [$info, array_filter(array_map(trim(...), $sections), fn (string $s) => $s !== '')];
    }

    /**
     * Phần không có trường riêng: test data, REQ, evidence, ghi chú.
     *
     * @param  array<string, string>  $info
     * @param  array<string, string>  $sections
     */
    private static function description(array $info, array $sections): ?string
    {
        // file do TestManagement xuất: mô tả viết trên web nằm nguyên ở mục này
        if (isset($sections['Mô tả'])) {
            return mb_substr($sections['Mô tả'], 0, 50000);
        }

        $parts = [];

        foreach (['REQ ID liên quan', 'Requirement', 'Test data đã dùng'] as $label) {
            if (isset($info[$label]) && $info[$label] !== '') {
                $parts[] = "**{$label}:** {$info[$label]}";
            }
        }

        foreach (['Evidence', 'Ghi chú thêm'] as $name) {
            if (isset($sections[$name])) {
                $parts[] = "## {$name}\n\n{$sections[$name]}";
            }
        }

        return $parts === [] ? null : mb_substr(implode("\n\n", $parts), 0, 50000);
    }

    /** Mã bug trong một ô. File xuất cũ có thể ghi gạch nối trong tên module (BUG_user-profile_…): đổi thành gạch dưới. */
    private static function code(string $text): ?string
    {
        return preg_match('/\bBUG_\w+(?:-\w+)*/', $text, $m) ? str_replace('-', '_', $m[0]) : null;
    }

    private static function short(?string $value, int $max): ?string
    {
        $value = trim((string) $value);

        return in_array($value, ['', '—', '-', '–'], true) ? null : mb_substr($value, 0, $max);
    }

    private static function date(string $cell): ?string
    {
        return preg_match('/(\d{2})-(\d{2})-(\d{4})/', $cell, $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3]) ? "{$m[3]}-{$m[2]}-{$m[1]}" : null;
    }
}
