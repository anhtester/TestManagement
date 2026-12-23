<?php

namespace App\Queries;

use App\Automation\AutomationStatus;
use App\Enums\Platform;
use App\Models\AutomationRun;
use App\Models\Project;
use App\Models\TestCase;
use App\Support\Search;
use App\Support\Sort;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Lọc lần chạy CI và trạng thái automate từng test case, dùng chung cho web, REST API và MCP. */
class AutomationQuery
{
    public const KINDS = ['automated', 'planned', 'manual'];

    /** @return array<string, list<mixed>> */
    public static function runRules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'platform' => ['nullable', Rule::enum(Platform::class)],
            'result' => ['nullable', Rule::in(['fail', 'flaky'])],
        ];
    }

    /** @return array<string, list<mixed>> */
    public static function caseRules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'module' => ['nullable', 'string', 'max:30'],
            'platform' => ['nullable', Rule::enum(Platform::class)],
            'kind' => ['nullable', Rule::in(self::KINDS)],
            'flaky' => ['nullable', Rule::in(['yes'])],
            'last' => ['nullable', Rule::in(['pass', 'fail', 'skipped'])],
        ];
    }

    /**
     * @param  array<string, string>  $filters
     * @return Builder<AutomationRun>
     */
    public static function runs(Project $project, array $filters): Builder
    {
        $f = fn (string $key) => $filters[$key] ?? '';
        $words = Search::words($f('q'));
        $query = AutomationRun::query()->where('project_id', $project->id)
            ->when($f('platform') !== '', fn ($q) => $q->where('platform', $f('platform')))
            ->when($f('result') === 'fail', fn ($q) => $q->whereHas('results', fn ($r) => $r->where('result', 'fail')))
            ->when($f('result') === 'flaky', fn ($q) => $q->whereHas('results', fn ($r) => $r->where('is_flaky', true)))
            ->orderByDesc('started_at')->orderByDesc('id');

        if ($words !== []) {
            $query->whereIn('id', AutomationRun::query()->where('project_id', $project->id)->toBase()
                ->get(['id', 'number', 'name', 'external_code', 'branch', 'commit', 'build'])
                ->filter(fn ($r) => Search::matches($words, "{$project->code}-A{$r->number}", $r->name, $r->external_code, $r->branch, $r->commit, $r->build))->pluck('id'));
        }

        return $query;
    }

    /** @return array<string, string|Closure> cột cho sắp trên bảng lần chạy ở web */
    public static function runSortColumns(): array
    {
        return [
            'run' => 'number',
            'flaky' => function (Builder $query, string $dir): void {
                $query->orderBy(DB::table('automation_results')->selectRaw('count(*)')
                    ->whereColumn('automation_results.automation_run_id', 'automation_runs.id')->where('is_flaky', true), Sort::direction($dir));
            },
            'platform' => Sort::blankLast('platform'),
            'duration' => 'duration_ms',
            'date' => 'started_at',
        ];
    }

    /** @return array<string, Closure(array<string, mixed>): (int|string|null)> cột cho sắp trên bảng test case ở web */
    public static function caseSortColumns(): array
    {
        return [
            'case' => fn (array $r): string => $r['key'],
            'kind' => fn (array $r): ?int => self::rankOf(['manual', 'planned', 'automated'], $r['kind']),
            'last' => fn (array $r): ?int => self::rankOf(['pass', 'skipped', 'fail'], $r['state']['last'] ?? null),
            'priority' => fn (array $r): ?int => self::rankOf(['low', 'medium', 'high', 'critical'], $r['priority']),
            'platform' => fn (array $r): ?string => $r['platform'],
        ];
    }

    /** @param  list<string>  $lowToHigh */
    private static function rankOf(array $lowToHigh, mixed $value): ?int
    {
        $i = array_search($value, $lowToHigh, true);

        return $i === false ? null : $i;
    }

    /**
     * Test case đang dùng kèm trạng thái automate. Deprecated chỉ hiện khi script vẫn còn chạy (script đó cần gỡ) và không lọc theo trạng thái automate.
     *
     * @param  array<string, string>  $filters
     * @return array{rows: list<array<string, mixed>>, summary: array<string, int>}
     */
    public static function cases(Project $project, array $filters): array
    {
        $states = AutomationStatus::for($project);
        $f = fn (string $key) => $filters[$key] ?? '';
        $words = Search::words($f('q'));
        $summary = ['total' => 0, 'automated' => 0, 'planned' => 0, 'manual' => 0, 'flaky' => 0, 'failing' => 0, 'deprecated' => 0];
        $rows = [];
        $cases = TestCase::query()->where('test_cases.project_id', $project->id)->join('modules', 'modules.id', '=', 'test_cases.module_id')
            ->when($f('module') !== '', fn ($q) => $q->where('modules.prefix', $f('module')))
            ->when($f('platform') !== '', fn ($q) => $q->where('test_cases.platform', $f('platform')))
            ->orderBy('modules.prefix')->orderByRaw('length(tc_id)')->orderBy('tc_id')->toBase()
            ->get(['test_cases.id', 'tc_id', 'scenario', 'priority', 'automation', 'platform', 'is_deprecated', 'modules.prefix']);

        foreach ($cases as $case) {
            $state = $states[$case->tc_id] ?? null;

            if ($case->is_deprecated && $state === null) {
                continue;
            }

            $kind = AutomationStatus::kind($case->automation, $state !== null);

            if ($case->is_deprecated) {
                $summary['deprecated']++;
            } else {
                $summary['total']++;
                $summary[$kind]++;
                $summary['flaky'] += $state !== null && $state['flaky'] ? 1 : 0;
                $summary['failing'] += $state !== null && $state['last'] === 'fail' ? 1 : 0;
            }

            // số trên thẻ không tính Deprecated: bấm thẻ (kind, last, flaky) thì danh sách phải ra đúng số đó
            if ($case->is_deprecated && $f('kind').$f('flaky').$f('last') !== '') {
                continue;
            }

            if (($f('kind') !== '' && $f('kind') !== $kind) || ($f('flaky') !== '' && ! ($state['flaky'] ?? false))
                || ($f('last') !== '' && $f('last') !== ($state['last'] ?? null)) || ! Search::matches($words, $case->tc_id, $case->scenario)) {
                continue;
            }

            $rows[] = [
                'id' => (int) $case->id, 'key' => $case->tc_id, 'title' => $case->scenario, 'priority' => $case->priority, 'automation' => $case->automation,
                'platform' => $case->platform, 'module' => $case->prefix, 'deprecated' => (bool) $case->is_deprecated, 'kind' => $kind, 'state' => $state,
            ];
        }

        return ['rows' => $rows, 'summary' => $summary];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, string>  $query  giữ bộ lọc trên link trang
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public static function paginate(array $rows, int $page, int $perPage, string $url, array $query = []): LengthAwarePaginator
    {
        return (new LengthAwarePaginator(array_slice($rows, ($page - 1) * $perPage, $perPage), count($rows), $perPage, $page, ['path' => $url]))->appends($query);
    }
}
