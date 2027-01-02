<?php

namespace App\Export;

use App\Models\BugRetest;
use App\Models\Project;
use App\Models\WorkItem;

/**
 * Bug ra file BUG_*.md đúng mẫu skills-bug-reporter, nhập lại được mà không đổi gì (BugDocument, ExecutionIngest).
 * - Bug tạo trên web chưa có mã BUG_…: cấp mã cố định từ module, thời điểm tạo, TC ID; dòng "Ticket" để nhập lại khớp đúng bug.
 * - Mô tả do file cũ sinh ra (REQ, test data, Evidence, Ghi chú thêm) được trả lại đúng chỗ; mô tả viết trên web nằm ở mục "Mô tả".
 */
final class BugMarkdown
{
    /** Nhãn ở mục Thông tin chung mà BugDocument gom vào mô tả */
    private const INFO = ['REQ ID liên quan', 'Requirement', 'Test data đã dùng'];

    /** Mục "## …" mà BugDocument gom vào mô tả */
    private const SECTIONS = ['Evidence', 'Ghi chú thêm'];

    private const SEVERITY = ['critical' => '🔴 Critical', 'major' => '🟠 Major', 'minor' => '🟡 Minor', 'trivial' => '🟢 Trivial'];

    private const PRIORITY = ['critical' => 'P1', 'high' => 'P2', 'medium' => 'P3', 'low' => 'P4'];

    public static function code(WorkItem $bug): string
    {
        if ($bug->external_code !== null && preg_match('/^BUG_\w+$/', $bug->external_code)) {
            return $bug->external_code;
        }

        $tc = $bug->bug?->testCase?->tc_id;
        $suffix = $tc !== null && preg_match('/_(TC_?\d+)$/', $tc, $m) ? '_'.str_replace('_', '', $m[1]) : '';

        // mã bug chỉ gồm chữ, số, gạch dưới: thư mục module có gạch nối (user-profile) phải đổi, không thì đọc lại bị cắt cụt
        // tên file theo hợp đồng của repo skills; nhiều bug tạo cùng một giây (API, đồng bộ issue) thì kèm số ticket để không đè lên nhau
        $number = in_array($bug->created_at?->getTimestamp(), $bug->project->sharedBugSeconds(), true) ? "_n{$bug->number}" : '';

        return 'BUG_'.str_replace('-', '_', self::folder($bug)).'_'.($bug->created_at?->getTimestamp() ?? $bug->id).$number.$suffix;
    }

    /**
     * Mã trong file có đúng là của bug tạo trên web này không. Số ticket thôi chưa đủ: dự án khác cùng mã dự án cũng có CRM-12.
     * So thời điểm tạo, vì thư mục module và test case của bug có thể đã đổi sau khi xuất. Số ticket trong mã chỉ có khi nhiều bug tạo cùng một giây.
     */
    public static function isCodeOf(WorkItem $bug, string $code): bool
    {
        return preg_match('/_(\d+)(?:_n(\d+))?(?:_TC\d+)?$/', $code, $m) === 1 && (int) $m[1] === ($bug->created_at?->getTimestamp() ?? $bug->id)
            && (($m[2] ?? '') === '' || (int) $m[2] === $bug->number);
    }

    /** docs/bugs/<module>/<nền tảng>/BUG_….md như cây thư mục của repo skills */
    public static function path(Project $project, WorkItem $bug): string
    {
        $platform = $bug->bug?->platform->value ?? 'web';

        return MarkdownExport::branch($project, 'bugs').self::folder($bug)."/{$platform}/".self::code($bug).'.md';
    }

    /** Ô "Retest report" của một lần retest: mã lần chạy (nếu có), không thì "-" */
    public static function report(BugRetest $retest): string
    {
        $run = $retest->testResult?->run;

        return self::cell($run === null ? null : RunMarkdown::code($run));
    }

    /**
     * Cùng công thức với BugDocument khi nhập, để xuất rồi nhập lại không sinh lần retest mới. Lần retest nhập từ file có hai
     * dấu: của file gốc, và của file xuất ra (ô "Retest report" gốc không được giữ nên file xuất ghi khác). File xuất trước
     * 24-12-2026 ghi "-" khi lần chạy tạo trên web: vẫn nhận ra.
     *
     * @return list<string>
     */
    public static function fingerprints(BugRetest $retest): array
    {
        $sign = fn (string $report): string => sha1($retest->retested_on->format('Y-m-d').'|'.$retest->result->value.'|'.$report);

        return array_values(array_unique(array_filter([$retest->fingerprint, $sign(self::report($retest)), $sign(self::cell($retest->testResult?->run?->external_code))])));
    }

    public static function render(Project $project, WorkItem $bug): string
    {
        $d = $bug->bug;
        [$info, $sections] = self::description((string) $bug->description);
        $case = $d?->testCase;
        $run = $d?->testResult?->run;
        $line = fn (string $label, ?string $value) => $value === null || trim($value) === '' ? [] : ["- **{$label}:** ".self::oneLine($value)];
        $L = [
            '# [BUG] '.self::oneLine((string) $bug->title), '', '## Thông tin chung', '',
            ...$line('ID', self::code($bug)),
            ...$line('Ticket', "{$project->code}-{$bug->number}"),
            ...$line('Severity', self::SEVERITY[$d?->severity->value ?? ''] ?? null),
            ...$line('Priority', self::PRIORITY[$bug->priority->value ?? ''] ?? null),
            ...$line('Trạng thái', $bug->statuses()->get($bug->status)?->label()),
            ...$line('Kết luận', $d?->resolution ? "`{$d->resolution->value}`" : null),
            ...$line('Nền tảng', $d?->platform ? "`{$d->platform->value}`" : null),
            ...$line('Môi trường', $d?->environment),
            ...$line('Build / Version', $d?->build),
            ...$line('Test case liên quan', $case ? "`{$case->tc_id}`" : null),
            ...array_merge(...array_map(fn (string $label) => $line($label, $info[$label] ?? null), self::INFO)),
            ...$line('Execution run', $run ? '`'.RunMarkdown::code($run).'`' : null),
            ...$line('Ngày phát hiện', $d?->found_on?->format('d-m-Y')),
        ];

        foreach (['Steps to Reproduce' => $d?->steps, 'Expected Result' => $d?->expected, 'Actual Result' => $d?->actual, ...$sections] as $name => $text) {
            if (trim((string) $text) !== '') {
                $L = [...$L, '', "## {$name}", '', self::inside(trim((string) $text))];
            }
        }

        $L = [...$L, '', '## Lịch sử retest', '', '| Ngày | Build | Kết quả | Retest report | Ghi chú |', '|---|---|---|---|---|'];

        // dòng mới nằm trên cùng, như file của repo skills
        foreach ($bug->retests->sortByDesc(fn (BugRetest $r) => [$r->retested_on->format('Y-m-d'), $r->id]) as $r) {
            $L[] = '| '.$r->retested_on->format('d-m-Y').' | '.self::cell($r->build).' | '.strtoupper($r->result->value).' | '.self::report($r).' | '.self::cell($r->note).' |';
        }

        return implode("\n", $L)."\n";
    }

    /**
     * Danh mục docs/bugs/README.md: BugDocument đọc cột Trạng thái khi nhập vào dự án chưa có bug này.
     *
     * @param  iterable<WorkItem>  $bugs
     */
    public static function index(iterable $bugs): string
    {
        $L = ['# Danh mục bug', '', '| Mã bug | Tiêu đề | Severity | Nền tảng | Trạng thái |', '|---|---|---|---|---|'];

        foreach ($bugs as $b) {
            $state = $b->isClosed() ? 'Đã đóng' : ($b->status === 'testing' || $b->bug?->resolution?->value === 'fixed' ? 'Đã fix, chờ retest' : 'Đang mở');
            $L[] = '| '.self::code($b).' | '.self::cell($b->title).' | '.(self::SEVERITY[$b->bug?->severity->value ?? ''] ?? '-').' | '.($b->bug?->platform->value ?? '-').' | '.$state.' |';
        }

        return implode("\n", $L)."\n";
    }

    /**
     * Tách mô tả: phần do file cũ sinh ra (mọi khúc đều là "**Nhãn:** …" hoặc "## Evidence / Ghi chú thêm") trả về đúng chỗ;
     * còn lại cả mô tả nằm ở mục "Mô tả".
     *
     * @return array{0: array<string, string>, 1: array<string, string>}
     */
    private static function description(string $text): array
    {
        $text = trim($text);

        if ($text === '') {
            return [[], []];
        }

        $labels = implode('|', array_map(fn ($l) => preg_quote($l, '/'), self::INFO));
        $names = implode('|', array_map(fn ($n) => preg_quote($n, '/'), self::SECTIONS));
        $parts = preg_split('/\n\n(?=\*\*(?:'.$labels.'):\*\* |## (?:'.$names.')\n)/u', $text) ?: [];
        [$info, $sections] = [[], []];

        foreach ($parts as $part) {
            if (preg_match('/^\*\*('.$labels.'):\*\* (.*)$/su', $part, $m) && ! str_contains($m[2], "\n")) {
                $info[$m[1]] = $m[2];
            } elseif (preg_match('/^## ('.$names.')\n\n(.*)$/su', $part, $m)) {
                $sections[$m[1]] = $m[2];
            } else {
                return [[], ['Mô tả' => $text]];
            }
        }

        return [$info, $sections];
    }

    /** Tiêu đề cấp hai trong nội dung: file dùng `## ` để chia mục nên viết thành `\\## `, BugDocument đọc lại thì bỏ dấu đó */
    private static function inside(string $text): string
    {
        return (string) preg_replace('/^(\\\\*)(##\\s)/mu', '\\\\$1$2', $text);
    }

    private static function folder(WorkItem $bug): string
    {
        $module = $bug->module ?? $bug->bug?->testCase?->module;

        return $module?->folder ?: ($module ? strtolower($module->prefix) : 'chung');
    }

    private static function oneLine(string $value): string
    {
        return trim((string) preg_replace('/\s*\R\s*/u', ' ', $value));
    }

    private static function cell(?string $value): string
    {
        $value = self::oneLine((string) $value);

        return $value === '' ? '-' : str_replace('|', '\\|', $value);
    }
}
