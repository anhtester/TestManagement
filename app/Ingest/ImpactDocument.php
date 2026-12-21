<?php

namespace App\Ingest;

use App\Enums\Platform;

/**
 * impact_<TICKET>.md của repo skills (workflow update-requirements-from-ticket): bảng "Tóm tắt" nói requirement nào thêm, sửa,
 * bỏ; bảng "Test case cần xử lý" nói test case nào phải xem lại. Mã viết tắt ("REQ-CUST-42, 43", "→ 81") được viết đủ lại.
 *
 * @phpstan-type CaseEntry array{tc_key: string|null, action: string, requirements: string|null, reason: string|null}
 */
class ImpactDocument extends TableDocument
{
    /** Tiền tố đầy đủ gần nhất đã gặp (REQ-CUST-), để hiểu các số viết tắt đứng sau */
    private ?string $base = null;

    public static function matches(string $markdown): bool
    {
        return (bool) preg_match('/^#{1,3}\s+Impact Report\s+[—–-]/mu', $markdown);
    }

    public function __construct(string $path, string $markdown, ?Platform $platform = null)
    {
        $this->path = $path;
        $this->platform = $platform;
        $heading = preg_match('/^#{1,3}\s+Impact Report\s+[—–-]\s*(.+)$/mu', $markdown, $m) ? MarkdownTables::plain($m[1]) : '';
        $code = mb_substr(trim((string) preg_replace('/\s+·\s+.*$/u', '', $heading)), 0, 100);
        $module = preg_match('/Module\s+([A-Z][A-Z0-9]*)\b/u', $heading, $m) ? $m[1] : null;
        $note = preg_match('/^>\s*\*\*Nguồn thay đổi:\*\*\s*(.+)$/mu', $markdown, $m) ? trim($m[1]) : null;
        $requirements = $cases = [];
        $line = 1;

        foreach (MarkdownTables::read($markdown) as $table) {
            if (in_array('Nhóm', $table['headers'], true) && in_array('REQ', $table['headers'], true)) {
                $line = $table['line'];

                foreach ($table['rows'] as $row) {
                    $kind = self::kind($row['cells']['Nhóm'] ?? '');

                    foreach ($kind === null ? [] : $this->requirementKeys($row['cells']['REQ'] ?? '') as $key) {
                        $requirements[$key] ??= $kind;
                    }
                }
            } elseif (in_array('TC ID', $table['headers'], true) && in_array('Hành động', $table['headers'], true)) {
                foreach ($table['rows'] as $row) {
                    array_push($cases, ...$this->cases($row['cells']));
                }
            }
        }

        // "Module AUTH" của hệ thống BK: tiền tố REQ cho biết module chắc chắn hơn tiêu đề
        $module ??= $this->base === null ? null : explode('-', trim($this->base, '-'))[substr_count(trim($this->base, '-'), '-')];
        $this->change = [
            'code' => $code, 'line' => $line, 'module' => $module, 'title' => mb_substr(mb_ucfirst($note === null ? $heading : (string) preg_replace('/\.\s.*$/us', '', MarkdownTables::plain($note))), 0, 500),
            'description' => $note, 'changed_on' => preg_match('/\b(\d{2})-(\d{2})-(\d{4})\b/', $heading.' '.$note, $d) && checkdate((int) $d[2], (int) $d[1], (int) $d[3]) ? "{$d[3]}-{$d[2]}-{$d[1]}" : null,
            'requirements' => $requirements, 'cases' => $cases,
            'error' => $code === '' ? Message::get('empty_cell', ['column' => 'Impact Report']) : ($requirements === [] && $cases === [] ? Message::get('no_table') : null),
        ];
    }

    private static function kind(string $cell): ?string
    {
        return match (true) {
            str_contains($cell, '⚪') => 'unverified',
            str_contains($cell, '🟢') => 'added',
            str_contains($cell, '🟡') => 'changed',
            str_contains($cell, '🔴') => 'removed',
            default => null, // ⏸️ trùng, ✏️ biên tập câu chữ: không ảnh hưởng test case
        };
    }

    /**
     * @param  array<string, string>  $cells
     * @return list<CaseEntry>
     */
    private function cases(array $cells): array
    {
        $action = $cells['Hành động'] ?? '';
        $text = fn (string $cell): ?string => in_array(trim($cell), ['', '—', '-'], true) ? null : trim($cell);
        $common = ['requirements' => implode(', ', $this->requirementKeys($cells['REQ liên quan'] ?? '')) ?: $text($cells['REQ liên quan'] ?? ''), 'reason' => $text($cells['Lý do'] ?? '')];
        $keys = self::caseKeys($cells['TC ID'] ?? '');

        if (preg_match('/không tác động|không viết/iu', $action)) {
            return [];
        }

        if ($keys === []) {
            return preg_match('/➕|viết mới/iu', $action) ? [['tc_key' => null, 'action' => 'create', ...$common]] : [];
        }

        $kind = preg_match('/🗑|deprecated/iu', $action) ? 'deprecate' : 'review';

        return array_map(fn (string $key) => ['tc_key' => $key, 'action' => $kind, ...$common], $keys);
    }

    /**
     * "REQ-PRJ-79 → 81", "`REQ-CUST-42`, `43`" → đủ từng mã, giữ số chữ số như trong tài liệu.
     *
     * @return list<string>
     */
    private function requirementKeys(string $cell): array
    {
        $cell = (string) preg_replace('/\([^)]*\)/u', '', MarkdownTables::plain($cell));
        preg_match_all('/(REQ(?:-[A-Z0-9]*[A-Z][A-Z0-9]*)+-)?(?<![\w-])?(\d{1,4})(?:\s*(?:→|->|–)\s*(?:REQ(?:-[A-Z0-9]*[A-Z][A-Z0-9]*)+-)?(\d{1,4}))?(?!\w)/u', $cell, $found, PREG_SET_ORDER);
        $keys = [];

        foreach ($found as $m) {
            $this->base = $m[1] !== '' ? $m[1] : $this->base;

            if ($this->base === null) {
                continue;
            }

            foreach (self::range($m[2], $m[3] ?? '') as $number) {
                $keys[] = $this->base.$number;
            }
        }

        return array_values(array_unique($keys));
    }

    /**
     * "BK_AUTH_TC_062 · 075" → hai mã đầy đủ.
     *
     * @return list<string>
     */
    private static function caseKeys(string $cell): array
    {
        $keys = [];
        $base = null;
        preg_match_all('/([A-Z][A-Z0-9]*_[A-Z][A-Z0-9]*_TC_)?(?<!\w)?(\d{2,5})(?:\s*(?:→|->|–)\s*(?:[A-Z][A-Z0-9]*_[A-Z][A-Z0-9]*_TC_)?(\d{2,5}))?/u', MarkdownTables::plain($cell), $found, PREG_SET_ORDER);

        foreach ($found as $m) {
            $base = $m[1] !== '' ? $m[1] : $base;

            foreach ($base === null ? [] : self::range($m[2], $m[3] ?? '') as $number) {
                $keys[] = $base.$number;
            }
        }

        return array_values(array_unique($keys));
    }

    /** @return list<string> */
    private static function range(string $from, string $to): array
    {
        return array_map(fn (int $n) => str_pad((string) $n, strlen($from), '0', STR_PAD_LEFT), range((int) $from, min(max((int) $from, (int) $to), (int) $from + 499)));
    }
}
