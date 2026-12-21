<?php

namespace App\Ingest;

use App\Enums\Platform;

/**
 * checklist_*.md của repo skills (skills-rbt-manual-testing/references/mode_checklist.md): mã CL-…, mỗi nhóm một bảng mục.
 * Cột Trạng thái và Execution ID chỉ là bản sao để đọc nên không nhập; kết quả lấy từ execution_report.md.
 */
class ChecklistDocument extends TableDocument
{
    private const TYPES = ['smoke' => 'smoke', 'post-hotfix' => 'post_hotfix', 'regression' => 'regression', 'release' => 'release'];

    public static function matches(string $markdown): bool
    {
        return (bool) preg_match('/^\*\*Mã checklist:\*\*\s*`?CL-/mu', $markdown);
    }

    public function __construct(string $path, string $markdown, ?Platform $platform = null)
    {
        $this->path = $path;
        $this->platform = $platform ?? $this->platformFromPath();
        preg_match('/^\*\*Mã checklist:\*\*\s*`?(CL-[^\s`]+)/mu', $markdown, $m, PREG_OFFSET_CAPTURE);
        [$code, $at] = $m[1] ?? ['', 0];
        $code = mb_substr($code, 0, 120);
        $title = preg_match('/^#{1,2}\s+(.+)$/mu', $markdown, $h) ? MarkdownTables::plain($h[1]) : $code;
        $scope = preg_match('/^\*\*Scope:\*\*\s*(.+)$/mu', $markdown, $s) ? trim($s[1]) : null;
        $items = [];

        foreach (MarkdownTables::read($markdown) as $table) {
            if (! in_array('Hạng mục kiểm tra', $table['headers'], true) || ! in_array('#', $table['headers'], true)) {
                continue;
            }

            foreach ($table['rows'] as $row) {
                $c = $row['cells'];
                $no = MarkdownTables::plain($c['#'] ?? '');
                $heading = MarkdownTables::plain((string) end($table['headings']));
                preg_match_all('/\bREQ(?:-[A-Z0-9]+)+-\d+\b/', $c['REQ ID'] ?? '', $req);
                preg_match_all('/\b[A-Z][A-Z0-9]*_[A-Z][A-Z0-9]*_TC_\d+/', $c['TC ID liên quan'] ?? '', $tc);
                $items[] = [
                    'line' => $row['line'], 'no' => (int) $no,
                    'error' => $row['error'] ?? (ctype_digit($no) && ($c['Hạng mục kiểm tra'] ?? '') !== '' ? null : Message::get('empty_cell', ['column' => 'Hạng mục kiểm tra'])),
                    'attributes' => [
                        'group_name' => mb_substr((string) preg_replace('/^Nhóm:\s*/u', '', $heading), 0, 255) ?: null,
                        'title' => $c['Hạng mục kiểm tra'] ?? '', 'expected' => ($c['Kết quả kỳ vọng'] ?? '') ?: null,
                        'priority' => preg_match('/\bP([123])\b/', $c['Priority'] ?? '', $p) ? 'P'.$p[1] : null,
                        'module_prefix' => null, 'req_ids' => array_values(array_unique($req[0])), 'tc_ids' => array_values(array_unique($tc[0])),
                    ],
                ];
            }
        }

        $kind = preg_match('/^CL-(smoke|post-hotfix|regression|release)_/', $code, $k) ? self::TYPES[$k[1]] : null;
        $this->checklist = [
            'code' => $code, 'line' => substr_count(substr($markdown, 0, max(0, $at)), "\n") + 1, 'type' => $kind, 'title' => mb_substr($title, 0, 500),
            'scope' => $scope, 'items' => $items,
            'error' => match (true) {
                $this->platform === null => Message::get('no_platform'),
                $kind === null => Message::get('checklist_code', ['code' => $code]),
                $items === [] => Message::get('no_table'),
                default => null,
            },
        ];
    }
}
