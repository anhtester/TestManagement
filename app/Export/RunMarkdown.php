<?php

namespace App\Export;

use App\Enums\TestOutcome;
use App\Models\Project;
use App\Models\TestResult;
use App\Models\TestRun;

/**
 * Lần chạy ra execution_report.md đúng mẫu skills-manual-test-executor; nhập lại vào chính lần chạy đó mà không đổi gì
 * (ReportDocument, ExecutionIngest). Lần chạy tạo trên web chưa có Run ID của repo: cấp run_<thời điểm tạo>, kèm dòng
 * "Lần chạy" (mã trong hệ thống) để nhập lại khớp đúng. Lần chạy chưa kết thúc ghi thêm trạng thái, test case chưa chạy nằm
 * ở bảng riêng: file của repo skills không có hai phần này. Xuống dòng trong ô ghi bằng <br>, bộ đọc đổi lại thành xuống dòng.
 */
final class RunMarkdown
{
    /** Dòng trạng thái ở bảng thông tin; không có là lần chạy đã kết thúc */
    public const STATUS = 'Trạng thái lần chạy';

    /** Cột chỉ có ở bảng test case chưa chạy, để bộ đọc nhận ra */
    public const PENDING = 'Chưa chạy';

    private const OUTCOME = ['pass' => '✅ PASS', 'fail' => '❌ FAIL', 'blocked' => '⚠️ BLOCKED', 'skipped' => '⏭️ SKIPPED'];

    public static function code(TestRun $run): string
    {
        return $run->external_code !== null && preg_match('/^(?:run|retest)_\w+$/', $run->external_code)
            // tạo trên web: ngày giờ tạo theo giờ của đội kèm số lần chạy, để nhiều lần chạy tạo cùng lúc không trùng thư mục
            ? $run->external_code : 'run_'.($run->created_at?->copy()->setTimezone((string) config('app.local_timezone'))->format('Ymd_Hi') ?? 'web').'_r'.$run->number;
    }

    public static function path(Project $project, TestRun $run): string
    {
        $folder = $run->module?->folder ?: ($run->module ? strtolower($run->module->prefix) : 'chung');

        return MarkdownExport::branch($project, 'executions')."{$folder}/{$run->platform->value}/".self::code($run).'/execution_report.md';
    }

    public static function render(Project $project, TestRun $run): string
    {
        $tz = (string) config('app.local_timezone');
        $start = $run->started_at?->copy()->setTimezone($tz);
        $end = $run->finished_at?->copy()->setTimezone($tz);
        $period = $start === null ? null : $start->format('d-m-Y H:i').($end === null ? '' : ' → '.$end->format('d-m-Y H:i'));
        [$results, $pending] = $run->results->sortBy(fn (TestResult $r) => [strlen((string) $r->testCase?->tc_id), $r->testCase?->tc_id])
            ->values()->partition(fn (TestResult $r) => $r->result !== null);
        $pending = $pending->filter(fn (TestResult $r) => $r->testCase !== null && $r->testCase->deleted_at === null);
        $counts = $results->countBy(fn (TestResult $r) => $r->result->value);
        $row = fn (string $label, ?string $value) => $value === null || trim($value) === '' ? [] : ["| {$label} | ".self::cell($value).' |'];

        $L = [
            '# Execution Report - '.self::line((string) ($run->name ?: $run->key())), '',
            '| Thông tin | Nội dung |', '|---|---|',
            '| Run ID | '.self::code($run).' |',
            "| Lần chạy | {$project->code}-R{$run->number} |",
            '| Nền tảng | `'.$run->platform->value.'` |',
            ...$row('Môi trường', $run->environment),
            ...$row('Thiết bị', $run->device),
            ...$row('Build', $run->build),
            ...$row('Người thực hiện', $run->executor),
            ...$row('Bắt đầu → Kết thúc', $period),
            ...$row('Phạm vi', $run->note),
            ...$row(self::STATUS, $run->status === 'done' ? null : $run->status),
            '', '## 1. Tổng quan', '',
            '| Tổng | ✅ PASS | ❌ FAIL | ⚠️ BLOCKED | ⏭️ SKIPPED |', '|---|---|---|---|---|',
            '| '.$results->count().' | '.implode(' | ', array_map(fn ($k) => $counts[$k] ?? 0, array_keys(self::OUTCOME))).' |',
            '', '## 2. Kết quả từng TC', '',
            '| TC ID | Test Scenario | Kết quả | Bước fail | Ghi chú |', '|---|---|---|---|---|',
        ];

        foreach ($results as $r) {
            $L[] = '| '.$r->testCase?->tc_id.' | '.self::cell(self::line((string) $r->testCase?->scenario)).' | '.self::OUTCOME[$r->result->value]
                .' | '.self::cell($r->failed_step).' | '.self::cell($r->note).' |';
        }

        $failed = $results->filter(fn (TestResult $r) => $r->result === TestOutcome::Fail && trim((string) $r->actual) !== '')->values();

        if ($failed->isNotEmpty()) {
            $L = [...$L, '', '## 3. Chi tiết TC FAIL'];

            foreach ($failed as $i => $r) {
                $L = [...$L, '', '### FAIL #'.($i + 1).' - '.$r->testCase?->tc_id.' · '.self::line((string) $r->testCase?->scenario), '', '| | |', '|---|---|',
                    ...($r->failed_step ? ['| Bước fail | '.self::cell($r->failed_step).' |'] : []), '| **Actual** | '.self::cell($r->actual).' |'];
            }
        }

        // repo skills không có phần này: Blocked, Skipped mà có Actual thì ghi riêng, không thì nhập lại mất
        $stuck = $results->filter(fn (TestResult $r) => in_array($r->result, [TestOutcome::Blocked, TestOutcome::Skipped], true) && trim((string) $r->actual) !== '')->values();

        if ($stuck->isNotEmpty()) {
            $L = [...$L, '', '## '.($failed->isNotEmpty() ? '4' : '3').'. Chi tiết TC BLOCKED, SKIPPED'];

            foreach ($stuck as $i => $r) {
                $L = [...$L, '', '### '.strtoupper($r->result->value).' #'.($i + 1).' - '.$r->testCase?->tc_id.' · '.self::line((string) $r->testCase?->scenario), '', '| | |', '|---|---|',
                    '| **Actual** | '.self::cell($r->actual).' |'];
            }
        }

        if ($pending->isNotEmpty()) {
            $L = [...$L, '', '## '.(3 + ($failed->isNotEmpty() ? 1 : 0) + ($stuck->isNotEmpty() ? 1 : 0)).'. Test case chưa chạy', '', '| TC ID | Test Scenario | '.self::PENDING.' |', '|---|---|---|'];

            foreach ($pending as $r) {
                $L[] = '| '.$r->testCase?->tc_id.' | '.self::cell(self::line((string) $r->testCase?->scenario)).' | x |';
            }
        }

        return implode("\n", $L)."\n";
    }

    private static function line(string $value): string
    {
        return trim((string) preg_replace('/\s*\R\s*/u', ' ', $value));
    }

    /** Một ô bảng: xuống dòng thành <br>, | thành \| */
    private static function cell(?string $value): string
    {
        $value = trim((string) $value);

        return $value === '' ? '-' : str_replace(['|', "\r\n", "\n"], ['\\|', '<br>', '<br>'], $value);
    }
}
