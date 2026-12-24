<?php

namespace App\Automation;

use App\Enums\Automation;
use App\Models\Project;
use Illuminate\Support\Facades\DB;

/**
 * Trạng thái automate của từng test case, tính trực tiếp từ kết quả CI:
 * - có script = đã có kết quả mang testId đúng TC ID; "dự kiến" = cột Automation ghi Yes / Partial mà chưa có script;
 * - không ổn định (flaky) = trong WINDOW lần chạy gần nhất có lần fail rồi pass khi chạy lại, hoặc lật Pass ↔ Fail từ 2 lần
 *   (cùng ngưỡng với skills-quality-insights/references/scoring.md mục 4).
 *
 * @phpstan-type State array{last: string, flaky: bool, flips: int, runs: int, pass: int, history: list<array{run: int, result: string, flaky: bool}>, run: int, at: string}
 */
class AutomationStatus
{
    /** Số lần chạy gần nhất đem xét flaky */
    public const WINDOW = 10;

    /**
     * @param  list<string>|null  $keys  null: mọi test case của project
     * @return array<string, State> theo TC ID; history mới nhất trước
     */
    public static function for(Project $project, ?array $keys = null): array
    {
        $rows = DB::table('automation_results')->join('automation_runs', 'automation_runs.id', '=', 'automation_results.automation_run_id')
            ->where('automation_runs.project_id', $project->id)->whereNull('automation_runs.deleted_at')->whereNotNull('tc_key')
            ->when($keys !== null, fn ($q) => $q->whereIn('tc_key', $keys))
            ->orderByDesc('automation_runs.started_at')->orderByDesc('automation_runs.id')
            ->select(['tc_key', 'automation_runs.number', 'automation_runs.started_at', 'result', 'is_flaky']);
        $byCase = [];

        // một test case trong một lần chạy có thể có nhiều dòng (nhiều trình duyệt, nhiều script): lấy mức xấu nhất
        foreach ($rows->cursor() as $row) {
            $key = (string) $row->tc_key;
            $n = (int) $row->number;

            if (! isset($byCase[$key][$n]) && count($byCase[$key] ?? []) >= self::WINDOW) {
                continue;
            }

            $byCase[$key][$n] = [...self::merge($byCase[$key][$n] ?? null, (string) $row->result, (bool) $row->is_flaky), 'run' => $n, 'at' => (string) $row->started_at];
        }

        return array_map(function (array $runs): array {
            $runs = array_values($runs);
            $ran = self::ran($runs);

            return [
                'last' => $runs[0]['result'], 'flips' => self::flips($runs), 'runs' => count($ran),
                'flaky' => self::unstable($runs),
                'pass' => count(array_filter($ran, fn (array $r) => $r['result'] === 'pass')),
                'history' => array_map(fn (array $r) => ['run' => $r['run'], 'result' => $r['result'], 'flaky' => $r['flaky']], $runs),
                'run' => $runs[0]['run'], 'at' => now()->parse($runs[0]['at'])->toIso8601String(),
            ];
        }, $byCase);
    }

    /**
     * Gộp thêm một dòng kết quả vào kết quả của test case trong một lần chạy.
     *
     * @param  array{result: string, flaky: bool}|null  $seen
     * @return array{result: string, flaky: bool}
     */
    public static function merge(?array $seen, string $result, bool $flaky): array
    {
        return ['result' => self::worst($seen['result'] ?? 'skipped', $result), 'flaky' => ($seen['flaky'] ?? false) || $flaky];
    }

    /**
     * Không ổn định: có lần fail rồi pass khi chạy lại, hoặc lật Pass ↔ Fail từ 2 lần.
     *
     * @param  list<array{result: string, flaky: bool}>  $runs  xếp theo thời gian, xuôi hay ngược đều được
     */
    public static function unstable(array $runs): bool
    {
        return self::flips($runs) >= 2 || in_array(true, array_column($runs, 'flaky'), true);
    }

    /** @param  list<array{result: string, flaky: bool}>  $runs */
    private static function flips(array $runs): int
    {
        $ran = self::ran($runs);
        $flips = 0;

        for ($i = 1; $i < count($ran); $i++) {
            $flips += $ran[$i]['result'] !== $ran[$i - 1]['result'] ? 1 : 0;
        }

        return $flips;
    }

    /**
     * @template T of array{result: string, flaky: bool}
     *
     * @param  list<T>  $runs
     * @return list<T>
     */
    private static function ran(array $runs): array
    {
        return array_values(array_filter($runs, fn (array $r) => $r['result'] !== 'skipped'));
    }

    private static function worst(string $a, string $b): string
    {
        foreach (['fail', 'pass'] as $result) {
            if (in_array($result, [$a, $b], true)) {
                return $result;
            }
        }

        return 'skipped';
    }

    /** automated: đã có script · planned: nên automate, chưa có script · manual: chạy tay */
    public static function kind(?string $automation, bool $hasScript): string
    {
        return $hasScript ? 'automated' : (in_array($automation, [Automation::Yes->value, Automation::Partial->value], true) ? 'planned' : 'manual');
    }

    /**
     * Số kết quả của từng lần chạy automation.
     *
     * @param  list<int>  $runIds
     * @return array<int, array<string, int>>
     */
    public static function stats(array $runIds): array
    {
        $stats = array_fill_keys($runIds, ['pass' => 0, 'fail' => 0, 'blocked' => 0, 'skipped' => 0, 'untested' => 0, 'total' => 0, 'flaky' => 0, 'unlinked' => 0]);

        foreach (DB::table('automation_results')->whereIn('automation_run_id', $runIds)->groupBy('automation_run_id', 'result')->select([
            'automation_run_id', 'result', DB::raw('count(*) as total'), DB::raw('sum(case when is_flaky then 1 else 0 end) as flaky'),
            DB::raw('sum(case when tc_key is null then 1 else 0 end) as unlinked'),
        ])->get() as $row) {
            $id = (int) $row->automation_run_id;
            $stats[$id][(string) $row->result] = (int) $row->total;
            $stats[$id]['total'] += (int) $row->total;
            $stats[$id]['flaky'] += (int) $row->flaky;
            $stats[$id]['unlinked'] += (int) $row->unlinked;
        }

        return $stats;
    }
}
