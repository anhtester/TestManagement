<?php

namespace App\Reports;

use App\Models\Project;
use Illuminate\Support\Facades\DB;

/**
 * Xu hướng của từng test case qua các lần chạy tay, theo skills-quality-insights/references/scoring.md mục 4:
 * flip (lật từ 2 lần) · new_fail (vừa fail) · repeated (fail liên tục) · fail_once · fixed (vừa hết fail) · blocked. Skipped bỏ qua.
 *
 * @phpstan-type Trend array{kind: string, last: string, results: list<array{run: int, result: string}>}
 */
class TestTrends
{
    /** Số kết quả gần nhất đem xét */
    public const WINDOW = 10;

    /** @return array<int, Trend> id test case => xu hướng; results mới nhất trước */
    public static function for(Project $project): array
    {
        $byCase = [];

        foreach (DB::table('test_results')->join('test_runs', 'test_runs.id', '=', 'test_results.test_run_id')->where('test_runs.project_id', $project->id)
            ->whereNull('test_runs.deleted_at')->whereIn('result', ['pass', 'fail', 'blocked'])
            ->orderByDesc('executed_at')->orderByDesc('test_results.id')->select(['test_case_id', 'result', 'test_runs.number'])->cursor() as $row) {
            if (count($byCase[(int) $row->test_case_id] ?? []) < self::WINDOW) {
                $byCase[(int) $row->test_case_id][] = ['run' => (int) $row->number, 'result' => (string) $row->result];
            }
        }

        return array_map(fn (array $results) => ['kind' => self::kind(array_column($results, 'result')), 'last' => $results[0]['result'], 'results' => $results], $byCase);
    }

    /** @param  list<string>  $results  mới nhất trước, không có skipped */
    public static function kind(array $results): string
    {
        $real = array_values(array_filter($results, fn (string $r) => $r !== 'blocked'));
        $flips = 0;

        for ($i = 1; $i < count($real); $i++) {
            $flips += $real[$i] !== $real[$i - 1] ? 1 : 0;
        }

        return match (true) {
            $flips >= 2 => 'flip',
            $results[0] === 'blocked' => in_array('pass', $results, true) ? 'blocked' : 'stable',
            $results[0] === 'fail' => match ($real[1] ?? null) {
                null => 'fail_once', 'pass' => 'new_fail', default => 'repeated'
            },
            ($real[1] ?? null) === 'fail' => 'fixed',
            default => 'stable',
        };
    }
}
