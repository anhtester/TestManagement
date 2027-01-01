<?php

namespace App\Ingest;

use App\Enums\Platform;
use App\Enums\TestOutcome;
use App\Export\RunMarkdown;

/**
 * execution_report.md của repo skills (skills-manual-test-executor): bảng thông tin, bảng kết quả từng TC, chi tiết FAIL,
 * bảng BLOCKED. Ảnh và video nằm ở thư mục cạnh file nên không theo vào đây; tải lên ở màn lần chạy.
 */
class ReportDocument extends TableDocument
{
    /** Dòng của bảng thông tin => trường của lần chạy */
    private const INFO = [
        'Môi trường' => 'environment', 'Trình duyệt' => 'device', 'Thiết bị' => 'device', 'Người thực hiện' => 'executor',
        'Build' => 'build', 'Build / Version' => 'build', 'App' => 'build', 'Ứng dụng' => 'build',
    ];

    private const CASE_ID = '/^[A-Z][A-Z0-9]*_[A-Z][A-Z0-9]*_TC_\d+$/';

    public static function matches(string $markdown): bool
    {
        return (bool) preg_match('/^\|\s*\*{0,2}Run ID\*{0,2}\s*\|\s*`?(?:run|retest)_/mu', $markdown);
    }

    public function __construct(string $path, string $markdown, ?Platform $platform = null)
    {
        $this->path = $path;
        $info = $details = $blocked = $lines = $pending = [];
        $tables = MarkdownTables::read($markdown);

        foreach ($tables as $table) {
            $headers = $table['headers'];

            if (count($headers) === 2 && ! in_array('TC ID', $headers, true)) {
                [$rows, $first] = [[], $headers[0]];

                foreach ($table['rows'] as $row) {
                    $rows[MarkdownTables::plain($row['cells'][$first] ?? '')] = $row['cells'][$headers[1]] ?? '';
                }

                if (isset($rows['Run ID'])) {
                    $info = $rows;
                    $lines['run'] = $table['line'];
                } elseif (preg_match('/^(?:FAIL|BLOCKED|SKIPPED)\b.*?([A-Z][A-Z0-9]*_[A-Z][A-Z0-9]*_TC_\d+)/u', MarkdownTables::plain((string) end($table['headings'])), $m)) {
                    $details[$m[1]] = $rows;
                }
            } elseif (in_array('TC ID', $headers, true) && in_array('Nguyên nhân chặn', $headers, true)) {
                foreach ($table['rows'] as $row) {
                    $blocked[self::caseId($row['cells']['TC ID'] ?? '')] = $row['cells'];
                }
            } elseif (in_array('TC ID', $headers, true) && in_array(RunMarkdown::PENDING, $headers, true)) {
                foreach ($table['rows'] as $row) {
                    if (preg_match(self::CASE_ID, $id = self::caseId($row['cells']['TC ID'] ?? ''))) {
                        $pending[] = ['key' => $id, 'line' => $row['line'], 'title' => mb_substr(MarkdownTables::plain($row['cells']['Test Scenario'] ?? ''), 0, 200)];
                    }
                }
            }
        }

        $code = preg_match('/\b(?:run|retest)_\w+/', MarkdownTables::plain($info['Run ID'] ?? ''), $m) ? $m[0] : '';
        $title = preg_match('/^#\s+(.+)$/mu', $markdown, $m) ? MarkdownTables::plain($m[1]) : $code;
        $this->platform = $platform ?? self::platform((string) preg_replace('/[\s·,(].*$/u', '', MarkdownTables::plain($info['Nền tảng'] ?? ''))) ?? $this->platformFromPath();
        $attributes = [];

        foreach (self::INFO as $label => $field) {
            if (! isset($attributes[$field]) && ($value = self::cell($info[$label] ?? '')) !== null) {
                $attributes[$field] = mb_substr($value, 0, in_array($field, ['environment', 'device'], true) ? 500 : 255);
            }
        }

        [$attributes['started_at'], $attributes['finished_at']] = self::period($info['Bắt đầu → Kết thúc'] ?? '');
        $attributes['note'] = self::cell($info['Phạm vi'] ?? '');
        // lần chạy checklist: mã mục CL-smoke_20261014-03 đứng ở cột TC ID, không cộng vào kết quả bộ test case
        $checklist = preg_match('/\bCL-[^\s`|]+/u', MarkdownTables::plain(($info['Loại nguồn'] ?? '').' '.($info['Mã checklist'] ?? '')), $m) ? $m[0] : null;
        $this->run = [
            'checklist' => $checklist,
            // file do TestManagement xuất: mã lần chạy trong hệ thống, để khớp lần chạy tạo trên web (chưa có Run ID lưu sẵn)
            'local' => preg_match('/\b([A-Z][A-Z0-9]*)-R(\d+)\b/', MarkdownTables::plain($info['Lần chạy'] ?? ''), $l) ? ['code' => $l[1], 'number' => (int) $l[2]] : null,
            'code' => mb_substr($code, 0, 120), 'line' => $lines['run'] ?? 1,
            'name' => mb_substr(trim((string) preg_replace('/^(?:Execution|Retest) Report\s*[—–-]\s*/iu', '', $title)), 0, 255),
            'attributes' => $attributes,
            // chỉ file do TestManagement xuất mới có: lần chạy chưa kết thúc, test case chưa chạy
            'status' => MarkdownTables::plain($info[RunMarkdown::STATUS] ?? '') === 'open' ? 'open' : null,
            'pending' => $pending,
            'error' => $this->platform === null ? Message::get('no_platform') : null,
        ];

        foreach ($tables as $table) {
            if (in_array('TC ID', $table['headers'], true) && in_array('Kết quả', $table['headers'], true)) {
                array_push($this->results, ...array_map(fn (array $row) => $this->result($row, $details, $blocked, $checklist !== null), $table['rows']));
            }
        }
    }

    /**
     * @param  array{line: int, cells: array<string, string>, error: string|null, repaired: bool}  $row
     * @param  array<string, array<string, string>>  $details
     * @param  array<string, array<string, string>>  $blocked
     * @return array{key: string, line: int, title: string, attributes: array<string, string|null>, error: string|null}
     */
    private function result(array $row, array $details, array $blocked, bool $isChecklist): array
    {
        $c = $row['cells'];
        $id = self::caseId($c['TC ID'] ?? '');
        $outcome = TestOutcome::fromCell(MarkdownTables::plain($c['Kết quả'] ?? ''));
        $detail = $details[$id] ?? [];
        $why = $blocked[$id] ?? null;
        $note = array_filter([
            self::cell($c['Ghi chú'] ?? ''),
            $why === null ? null : self::cell($why['Nguyên nhân chặn']),
            $why === null ? null : self::cell($why['Cần gì để chạy được'] ?? ''),
            self::cell($detail['🔧 Ghi chú kỹ thuật'] ?? ''),
        ]);

        return [
            'key' => mb_substr($id, 0, $isChecklist ? 120 : 60), 'line' => $row['line'],
            'title' => mb_substr(MarkdownTables::plain($c['Test Scenario'] ?? $c['Hạng mục kiểm tra'] ?? ''), 0, 200),
            // phần file không ghi thì không có khoá: nhập lại phải giữ nguyên trong hệ thống, không xoá
            'attributes' => array_diff_key([
                'result' => $outcome?->value,
                'failed_step' => ($step = self::cell($c['Bước fail'] ?? $c['Bước/biến thể fail'] ?? '')) === null ? null : mb_substr(MarkdownTables::plain($step), 0, 255),
                'actual' => self::cell($detail['Actual'] ?? ''),
                'note' => $note === [] ? null : implode("\n\n", $note),
            ], array_filter([
                'failed_step' => ! isset($c['Bước fail']) && ! isset($c['Bước/biến thể fail']), 'actual' => ! isset($detail['Actual']), 'note' => ! isset($c['Ghi chú']) && $note === [],
            ])),
            'error' => $row['error'] ?? match (true) {
                ! preg_match($isChecklist ? '/^CL-.+-\d{2,3}$/u' : self::CASE_ID, $id) => Message::get('bad_tc_id'),
                $outcome === null => Message::get('bad_value', ['column' => 'Kết quả', 'value' => mb_substr($c['Kết quả'] ?? '', 0, 30)]),
                default => null,
            },
        ];
    }

    private static function caseId(string $cell): string
    {
        $plain = MarkdownTables::plain($cell);

        return preg_match('/[A-Z][A-Z0-9]*_[A-Z][A-Z0-9]*_TC_\d+/', $plain, $m) ? $m[0] : $plain;
    }

    /** Ô trống là null; <br> là xuống dòng (ô bảng không chứa được xuống dòng thật) */
    private static function cell(string $cell): ?string
    {
        return in_array(trim($cell), ['', '—', '-', '–'], true) ? null : trim((string) preg_replace('/<br\s*\/?>/i', "\n", trim($cell)));
    }

    /** Chữ đang lưu đọc lại từ file xuất ra thì thành thế nào: để biết ô trong file có thật sự khác không */
    public static function stored(string $field, ?string $text): ?string
    {
        $text = self::cell(str_replace("\r\n", "\n", (string) $text));

        return $field === 'failed_step' && $text !== null ? mb_substr(MarkdownTables::plain($text), 0, 255) : $text;
    }

    /**
     * "14-10-2026 04:04 → 04:49 (~45 phút)". Báo cáo ghi giờ máy tester; múi giờ theo config('app.local_timezone').
     *
     * @return array{0: string|null, 1: string|null} giờ UTC
     */
    private static function period(string $cell): array
    {
        if (! preg_match('/(\d{2})-(\d{2})-(\d{4})\s+(\d{2}:\d{2})(?:\s*(?:→|->|–)\s*(?:(\d{2})-(\d{2})-(\d{4})\s+)?(\d{2}:\d{2}))?/u', $cell, $m) || ! checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return [null, null];
        }

        $at = fn (string $date, string $time) => now()->parse("{$date} {$time}", (string) config('app.local_timezone'))->utc();
        $start = $at("{$m[3]}-{$m[2]}-{$m[1]}", $m[4]);

        if (! isset($m[8])) {
            return [$start->toDateTimeString(), null];
        }

        $end = $at($m[5] !== '' ? "{$m[7]}-{$m[6]}-{$m[5]}" : "{$m[3]}-{$m[2]}-{$m[1]}", $m[8]);

        return [$start->toDateTimeString(), ($end < $start ? $end->addDay() : $end)->toDateTimeString()]; // chạy qua nửa đêm
    }
}
