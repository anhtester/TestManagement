<?php

namespace App\Reports;

use App\Models\TestResult;
use App\Models\TestRun;

/**
 * So sánh hai lần chạy (đợt 5, tham khảo TestRail "Comparison for Cases"): test case nào đổi kết quả giữa lần A và lần B.
 * regressed: đang đạt thành hỏng (Fail, Blocked) · fixed: hỏng thành đạt · changed: đổi kiểu khác · same: không đổi ·
 * only_a / only_b: chỉ có ở một lần chạy.
 */
class RunComparison
{
    public const CHANGES = ['regressed', 'fixed', 'changed', 'same', 'only_a', 'only_b'];

    private const BROKEN = ['fail', 'blocked'];

    /** @return array{rows: list<array<string, mixed>>, counts: array<string, int>} */
    public static function build(TestRun $a, TestRun $b): array
    {
        $load = fn (TestRun $run) => $run->results()->with('testCase:id,tc_id,scenario,module_id', 'testCase.module:id,prefix')->get()->keyBy('test_case_id');
        [$left, $right] = [$load($a), $load($b)];
        $rows = [];

        foreach ($left->keys()->merge($right->keys())->unique() as $caseId) {
            /** @var TestResult|null $x */
            $x = $left->get($caseId);
            /** @var TestResult|null $y */
            $y = $right->get($caseId);
            $case = ($x ?? $y)?->testCase;

            if ($case === null) {
                continue; // test case đã xoá hẳn
            }

            $ra = $x?->result?->value;
            $rb = $y?->result?->value;
            $rows[] = [
                'key' => $case->tc_id, 'title' => $case->scenario, 'module' => $case->module?->prefix,
                'a' => $x === null ? false : $ra, 'b' => $y === null ? false : $rb,
                'change' => self::change($x !== null, $y !== null, $ra, $rb),
            ];
        }

        usort($rows, fn (array $p, array $q) => [array_search($p['change'], self::CHANGES, true), strlen($p['key']), $p['key']]
            <=> [array_search($q['change'], self::CHANGES, true), strlen($q['key']), $q['key']]);

        return ['rows' => $rows, 'counts' => [...array_fill_keys(self::CHANGES, 0), ...array_count_values(array_column($rows, 'change'))]];
    }

    private static function change(bool $inA, bool $inB, ?string $a, ?string $b): string
    {
        return match (true) {
            ! $inB => 'only_a',
            ! $inA => 'only_b',
            $a === $b => 'same',
            $a === 'pass' && in_array($b, self::BROKEN, true) => 'regressed',
            in_array($a, self::BROKEN, true) && $b === 'pass' => 'fixed',
            default => 'changed',
        };
    }
}
