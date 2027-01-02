<?php

namespace App\Automation;

use App\Enums\Platform;
use App\Models\AutomationRun;
use App\Models\Project;
use App\Support\Search;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Tổng hợp nhiều lần chạy automation: kết quả từng lần đặt cạnh nhau theo test case, không chỉ lần sau cùng.
 * Khoảng xem là N lần chạy gần nhất khớp bộ lọc. Số của mỗi lần lấy từ AutomationStatus::stats nên bằng đúng số ở trang Lần chạy;
 * flaky và kết quả của một test case trong một lần chạy tính cùng luật với AutomationStatus.
 *
 * @phpstan-type Row array{id: string, key: string, title: string|null, module: string|null, known: bool, ran: int, pass: int, fail: int, flaky: bool, cells: list<array{result: string, flaky: bool}|null>}
 */
class RunHistory
{
    public const LAST = [10, 20, 30, 50];

    public const DEFAULT = 20;

    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'last' => ['nullable', Rule::in(array_map(strval(...), self::LAST))],
            'platform' => ['nullable', Rule::enum(Platform::class)],
            'branch' => ['nullable', 'string', 'max:255'],
            'milestone' => ['nullable', 'string', 'max:120'],
            'module' => ['nullable', 'string', 'max:30'],
            'show' => ['nullable', Rule::in(['fail', 'flaky'])],
        ];
    }

    /**
     * Các lần chạy đang xét, cũ trước mới sau.
     *
     * @param  array<string, string>  $filters
     * @return Collection<int, AutomationRun>
     */
    public static function runs(Project $project, array $filters): Collection
    {
        $f = fn (string $key) => $filters[$key] ?? '';

        return AutomationRun::query()->where('project_id', $project->id)
            ->when($f('platform') !== '', fn ($q) => $q->where('platform', $f('platform')))
            ->when($f('branch') !== '', fn ($q) => $q->where('branch', $f('branch')))
            ->when($f('milestone') !== '', fn ($q) => $q->whereHas('milestone', fn ($m) => $m->where('slug', $f('milestone'))))
            ->orderByDesc('started_at')->orderByDesc('id')->limit($f('last') === '' ? self::DEFAULT : (int) $f('last'))
            ->get()->reverse()->values();
    }

    /**
     * @param  Collection<int, AutomationRun>  $runs  cũ trước mới sau
     * @param  array<string, string>  $filters
     * @return array{rows: list<Row>, summary: array{cases: int, failed: int, flaky: int}} summary không tính ô tìm và ô "Chỉ hiện"
     */
    public static function build(Project $project, Collection $runs, array $filters): array
    {
        $f = fn (string $key) => $filters[$key] ?? '';
        $words = Search::words($f('q'));
        $results = DB::table('automation_results')->whereIn('automation_run_id', $runs->modelKeys())->whereNotNull('tc_key')
            ->select(['automation_run_id', 'tc_key', 'title', 'result', 'is_flaky']);
        [$byCase, $titles] = [[], []];

        foreach ($results->cursor() as $r) {
            [$key, $run] = [(string) $r->tc_key, (int) $r->automation_run_id];
            $titles[$key] ??= (string) $r->title;
            $byCase[$key][$run] = AutomationStatus::merge($byCase[$key][$run] ?? null, (string) $r->result, (bool) $r->is_flaky);
        }

        $known = DB::table('test_cases')->join('modules', 'modules.id', '=', 'test_cases.module_id')->where('test_cases.project_id', $project->id)->whereNull('test_cases.deleted_at')
            ->get(['tc_id', 'scenario', 'modules.prefix'])->keyBy('tc_id');
        $summary = ['cases' => 0, 'failed' => 0, 'flaky' => 0];
        $rows = [];

        foreach ($byCase as $key => $inRuns) {
            $key = (string) $key;
            $case = $known->get($key);

            if ($f('module') !== '' && $case?->prefix !== $f('module')) {
                continue;
            }

            $cells = array_values($runs->map(fn (AutomationRun $run) => $inRuns[$run->id] ?? null)->all());
            $seen = array_values(array_filter($cells));
            $count = array_count_values(array_column($seen, 'result'));
            $row = [
                'id' => $key, 'key' => $key, 'title' => $case->scenario ?? $titles[$key], 'module' => $case?->prefix, 'known' => $case !== null,
                'ran' => count($seen), 'pass' => $count['pass'] ?? 0, 'fail' => $count['fail'] ?? 0, 'flaky' => AutomationStatus::unstable($seen),
                'cells' => array_map(fn (?array $c) => $c === null ? null : ['result' => $c['result'], 'flaky' => $c['flaky']], $cells),
            ];
            $summary['cases']++;
            $summary['failed'] += $row['fail'] > 0 ? 1 : 0;
            $summary['flaky'] += $row['flaky'] ? 1 : 0;

            if (($f('show') === 'fail' && $row['fail'] === 0) || ($f('show') === 'flaky' && ! $row['flaky']) || ! Search::matches($words, $key, $row['title'])) {
                continue;
            }

            $rows[] = $row;
        }

        // hay hỏng nhất lên đầu
        usort($rows, fn (array $a, array $b) => [$b['fail'], strlen($a['key']), $a['key']] <=> [$a['fail'], strlen($b['key']), $b['key']]);

        return ['rows' => $rows, 'summary' => $summary];
    }

    /** @return array<string, Closure(array<string, mixed>): (int|float|string|null)> */
    public static function sortColumns(): array
    {
        return [
            'case' => fn (array $r): string => $r['key'],
            'fail' => fn (array $r): int => $r['fail'],
            'rate' => fn (array $r): ?float => $r['pass'] + $r['fail'] === 0 ? null : $r['pass'] / ($r['pass'] + $r['fail']),
        ];
    }
}
