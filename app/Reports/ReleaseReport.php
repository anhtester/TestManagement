<?php

namespace App\Reports;

use App\Automation\AutomationStatus;
use App\Enums\Priority;
use App\Enums\WorkItemType;
use App\Models\Checklist;
use App\Models\ChecklistRun;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\TestCase;
use App\Models\WorkItem;
use App\Planning\ExitCriteria;
use App\Queries\LatestResults;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Báo cáo go / no-go của một mốc, theo skills-test-summary-reporter của repo skills:
 * - đơn vị là module × nền tảng; số của đơn vị là kết quả mới nhất của TỪNG test case tính trong mốc;
 * - vùng chưa test nêu trước mọi tỷ lệ; BLOCKED không phải Pass; Skipped là nợ kiểm thử, không vào mẫu số;
 * - automation và checklist báo riêng, không cộng vào số chạy tay;
 * - hệ thống khuyến nghị, người có quyền release.decide quyết định.
 *
 * @phpstan-type Counts array{pass: int, fail: int, blocked: int, skipped: int, untested: int, total: int}
 */
class ReleaseReport
{
    private const EMPTY = ['pass' => 0, 'fail' => 0, 'blocked' => 0, 'skipped' => 0, 'untested' => 0, 'total' => 0];

    /** @return array<string, mixed> */
    public static function build(Project $project, Milestone $milestone): array
    {
        $modules = $project->modules()->get()->keyBy('id');
        $cases = TestCase::query()->where('project_id', $project->id)->where('is_deprecated', false)->toBase()
            ->get(['id', 'tc_id', 'module_id', 'platform', 'priority', 'risk_level']);
        $scope = self::scope($milestone, $cases);
        $cases = $cases->filter(fn ($c) => isset($scope["{$c->module_id}|{$c->platform}"]));
        $latest = LatestResults::for($project, null, $milestone);
        $total = $high = self::EMPTY;

        $counts = [];

        foreach ($cases as $c) {
            $kind = $latest->get((int) $c->id)->result ?? 'untested';
            $unit = "{$c->module_id}|{$c->platform}";

            $counts[$unit] ??= self::EMPTY;

            foreach ([$kind, 'total'] as $field) {
                $counts[$unit][$field]++;
                $total[$field]++;
                in_array($c->priority, [Priority::Critical->value, Priority::High->value], true) && $high[$field]++;
            }
        }

        $units = array_map(fn (string $key, array $pair) => [...$pair, 'counts' => $counts[$key] ?? self::EMPTY], array_keys($scope), $scope);
        $units = array_values(array_map(fn (array $u) => [
            'module' => ($m = $modules->get($u['module_id'])) === null ? null : ['prefix' => $m->prefix, 'name' => $m->name], 'platform' => $u['platform'], 'counts' => $u['counts'],
            'rate' => self::rate($u['counts']), 'state' => $u['counts']['total'] === 0 ? 'no_cases' : ($u['counts']['untested'] === $u['counts']['total'] ? 'not_run' : 'run'),
        ], array_filter($units, fn (array $u) => $modules->has($u['module_id']))));
        usort($units, fn ($a, $b) => [$a['module']['prefix'] ?? '', $a['platform']] <=> [$b['module']['prefix'] ?? '', $b['platform']]);
        $bugs = self::bugs($project, $scope);
        $critical = self::criticalRequirements($cases, $latest);
        $ran = count(array_filter($units, fn (array $u) => $u['state'] === 'run'));
        $done = $total['pass'] + $total['fail'] + $total['blocked'];
        $criteria = self::criteria($milestone, [
            'critical_bugs' => $bugs['severity']['critical'] ?? 0,
            'major_bugs' => $bugs['severity']['major'] ?? 0,
            'high_pass' => self::rate($high),
            'pass' => self::rate($total),
            'blocked' => $done === 0 ? null : ceil(round($total['blocked'] / $done * 1000, 6)) / 10, // tối đa cho phép: làm tròn lên, 5,04% không được qua ngưỡng 5%
            'critical_requirements' => $critical['total'] === 0 ? null : self::percent($critical['passed'], $critical['total']),
            'units_run' => $units === [] ? null : self::percent($ran, count($units)),
        ]);

        return [
            // chưa khai phạm vi: mốc tính cả dự án, nên số tổng mở được danh sách của cả dự án
            'scoped' => ($milestone->scope ?? []) !== [], 'units' => $units, 'total' => $total, 'rate' => self::rate($total), 'criteria' => $criteria, 'recommendation' => self::recommend($criteria, $done),
            'units_run' => $ran, 'bugs' => $bugs, 'critical_requirements' => $critical, 'coverage' => self::coverage($project, $scope),
            'automation' => self::automation($project, $cases), 'checklists' => self::checklists($project, $milestone),
            'criteria_changed_late' => $milestone->criteria_changed_at !== null,
        ];
    }

    /**
     * Cặp module × nền tảng của mốc. Chưa khai phạm vi thì lấy mọi cặp đang có test case.
     *
     * @param  Collection<int, \stdClass>  $cases
     * @return array<string, array{module_id: int, platform: string}>
     */
    private static function scope(Milestone $milestone, Collection $cases): array
    {
        $pairs = ($milestone->scope ?? []) !== [] ? $milestone->scope
            : $cases->map(fn ($c) => ['module_id' => (int) $c->module_id, 'platform' => (string) $c->platform])->all();
        $scope = [];

        foreach ($pairs as $pair) {
            $scope["{$pair['module_id']}|{$pair['platform']}"] = ['module_id' => (int) $pair['module_id'], 'platform' => (string) $pair['platform']];
        }

        return $scope;
    }

    /**
     * Pass rate = Pass / (Pass + Fail + Blocked).
     *
     * @param  array<string, int>  $counts
     */
    public static function rate(array $counts): ?float
    {
        $done = $counts['pass'] + $counts['fail'] + $counts['blocked'];

        return $done === 0 ? null : self::percent($counts['pass'], $done);
    }

    /** Làm tròn xuống: 94,96% không được hiện thành đạt ngưỡng 95% */
    public static function percent(int $part, int $whole): float
    {
        return $whole === 0 ? 0.0 : floor($part / $whole * 1000) / 10;
    }

    /**
     * Bug đang mở trong phạm vi của mốc: bộ lọc "Phạm vi mốc" của danh sách ticket, khớp số ở báo cáo.
     *
     * @return list<int>
     */
    public static function openBugIds(Project $project, Milestone $milestone): array
    {
        $cases = TestCase::query()->where('project_id', $project->id)->where('is_deprecated', false)->toBase()->get(['module_id', 'platform']);

        return array_values(self::scopedBugs($project, self::scope($milestone, $cases))->modelKeys());
    }

    /**
     * Bug không ghi module hay nền tảng vẫn tính: thiếu dữ liệu không phải là an toàn.
     *
     * @param  array<string, array{module_id: int, platform: string}>  $scope
     * @return EloquentCollection<int, WorkItem>
     */
    private static function scopedBugs(Project $project, array $scope): EloquentCollection
    {
        $inScope = array_flip(array_column($scope, 'module_id'));

        return WorkItem::query()->where('project_id', $project->id)->where('type', WorkItemType::Bug)->open()
            ->with(['bug.testCase', 'module'])->orderByDesc('number')->get()
            ->each(fn (WorkItem $b) => $b->setRelation('project', $project)) // tên trạng thái đọc từ dự án: không lấy lại dự án cho từng bug
            ->filter(function (WorkItem $b) use ($scope, $inScope): bool {
                $module = $b->module_id ?? $b->bug?->testCase?->module_id;
                $platform = $b->bug?->platform;
                $platform = $platform instanceof \BackedEnum ? $platform->value : $platform;

                return $module === null || ($platform === null ? isset($inScope[$module]) : isset($scope["{$module}|{$platform}"]));
            });
    }

    /**
     * Bug đang mở trong phạm vi. Bug không ghi module hay nền tảng vẫn tính: thiếu dữ liệu không phải là an toàn.
     *
     * @param  array<string, array{module_id: int, platform: string}>  $scope
     * @return array{total: int, severity: array<string, int>, unrated: int, items: list<array<string, mixed>>}
     */
    private static function bugs(Project $project, array $scope): array
    {
        $bugs = self::scopedBugs($project, $scope);
        $order = ['critical' => 0, 'major' => 1, 'minor' => 2, 'trivial' => 3];
        $severity = fn (WorkItem $b): ?string => $b->bug?->severity?->value;

        return [
            'total' => $bugs->count(), 'severity' => $bugs->countBy(fn (WorkItem $b) => $severity($b) ?? '')->forget('')->all(),
            'unrated' => $bugs->filter(fn (WorkItem $b) => $severity($b) === null)->count(),
            'items' => array_values($bugs->sortBy(fn (WorkItem $b) => $order[$severity($b) ?? ''] ?? 1.5)->take(30)->map(fn (WorkItem $b) => [
                'number' => $b->number, 'key' => "{$project->code}-{$b->number}", 'title' => $b->title, 'severity' => $severity($b), 'status' => $b->status, 'status_info' => $b->statuses()->info($b->status),
                'module' => ($b->module ?? $b->bug?->testCase?->module)?->name, 'tc_id' => $b->bug?->testCase?->tc_id,
            ])->all()),
        ];
    }

    /**
     * Requirement mức Critical = có test case chấm Risk Level hoặc Priority là Critical (requirement không có mức riêng).
     *
     * @param  Collection<int, \stdClass>  $cases
     * @param  Collection<int, object{test_case_id: int, result: string, executed_at: string|null, run_number: int, result_id: int}>  $latest
     * @return array{total: int, passed: int, missing: list<string>}
     */
    private static function criticalRequirements(Collection $cases, Collection $latest): array
    {
        $byId = $cases->keyBy('id');
        $passed = $critical = [];

        foreach (DB::table('requirement_test_case')->join('requirements', 'requirements.id', '=', 'requirement_id')->whereNull('requirements.deleted_at')
            ->where('requirements.status', '!=', 'deprecated')->whereIn('test_case_id', $byId->keys())->get(['req_id', 'test_case_id']) as $row) {
            $case = $byId->get($row->test_case_id);

            if ($case !== null && in_array('critical', [$case->risk_level, $case->priority], true)) {
                $critical[$row->req_id] = true;
            }

            if (($latest->get((int) $row->test_case_id)?->result) === 'pass') {
                $passed[$row->req_id] = true;
            }
        }

        $missing = array_keys(array_diff_key($critical, $passed));
        sort($missing, SORT_NATURAL);

        return ['total' => count($critical), 'passed' => count($critical) - count($missing), 'missing' => array_slice($missing, 0, 50)];
    }

    /**
     * @param  array<string, float|int|null>  $actual
     * @return list<array<string, mixed>>
     */
    private static function criteria(Milestone $milestone, array $actual): array
    {
        $out = [];

        foreach ($milestone->criteria ?? ExitCriteria::defaults() as $c) {
            if (! $c['on']) {
                continue;
            }

            $verdict = $milestone->verdicts[$c['id']] ?? [];
            $value = $actual[$c['id']] ?? null;
            [, $kind, $unit] = ExitCriteria::DEFAULTS[$c['id']] ?? [null, 'manual', null];
            $status = match (true) {
                $kind === 'manual' => $verdict['manual'] ?? 'pending',
                $value === null => 'no_data',
                default => ($kind === 'max' ? $value <= $c['threshold'] : $value >= $c['threshold']) ? 'met' : 'unmet',
            };
            $out[] = [
                'id' => $c['id'], 'text' => $c['text'], 'kind' => $kind, 'unit' => $unit, 'threshold' => $c['threshold'], 'actual' => $value,
                'status' => in_array($status, ['unmet', 'not_met'], true) && isset($verdict['waiver']) ? 'waived' : $status, 'waiver' => $verdict['waiver'] ?? null,
            ];
        }

        return $out;
    }

    /**
     * go: mọi tiêu chí đạt · conditional: phần chưa đạt đều đã được duyệt ngoại lệ · no_go: còn tiêu chí chưa đạt hoặc chưa có
     * dữ liệu · no_data: chưa chạy gì.
     *
     * @param  list<array<string, mixed>>  $criteria
     */
    private static function recommend(array $criteria, int $done): string
    {
        $status = array_column($criteria, 'status');

        return match (true) {
            $done === 0 => 'no_data',
            // chưa có dữ liệu ở vài tiêu chí (không có REQ mức Critical nào) thì không phải là chưa đạt
            array_intersect(['unmet', 'pending', 'not_met'], $status) !== [] => 'no_go',
            in_array('waived', $status, true) => 'conditional',
            default => 'go',
        };
    }

    /**
     * @param  array<string, array{module_id: int, platform: string}>  $scope
     * @return array{total: int, covered: int, missing: list<string>}
     */
    private static function coverage(Project $project, array $scope): array
    {
        $rows = Traceability::requirements($project, array_values(array_unique(array_column($scope, 'module_id'))));
        $in = array_filter($rows, fn (array $r) => $r['coverage'] !== 'excluded');
        $missing = array_filter($in, fn (array $r) => $r['test_cases'] === []);

        return ['total' => count($in), 'covered' => count($in) - count($missing), 'missing' => array_slice(array_column($missing, 'key'), 0, 50)];
    }

    /**
     * @param  Collection<int, \stdClass>  $cases
     * @return array{total: int, automated: int, pass: int, fail: int, flaky: int}
     */
    private static function automation(Project $project, Collection $cases): array
    {
        $states = array_intersect_key(AutomationStatus::for($project), $cases->keyBy('tc_id')->all());
        $last = array_count_values(array_column($states, 'last'));

        return ['total' => $cases->count(), 'automated' => count($states), 'pass' => $last['pass'] ?? 0, 'fail' => $last['fail'] ?? 0, 'flaky' => count(array_filter(array_column($states, 'flaky')))];
    }

    /** @return list<array<string, mixed>> lần rà gần nhất của từng checklist trong mốc */
    private static function checklists(Project $project, Milestone $milestone): array
    {
        return array_values(ChecklistRun::query()->with(['checklist.module', 'results'])
            ->whereIn('checklist_id', Checklist::query()->where('project_id', $project->id)->select('id'))
            ->where(fn ($q) => $q->where('milestone_id', $milestone->id)->orWhere(fn ($w) => $w->whereNull('milestone_id')
                ->when($milestone->starts_on, fn ($x, $from) => $x->where('started_at', '>=', LatestResults::dayStart($from)))))
            ->orderByDesc('started_at')->orderByDesc('id')->get()->unique('checklist_id')
            ->map(function (ChecklistRun $r): array {
                $items = $r->checklist->items()->get()->keyBy('id');
                $counts = $r->results->countBy(fn ($x) => $x->result->value)->all();

                return [
                    'id' => $r->checklist_id, 'code' => $r->checklist->code, 'title' => $r->checklist->title, 'type' => $r->checklist->type, 'platform' => $r->checklist->platform->value,
                    'module' => $r->checklist->module?->name, 'build' => $r->build, 'date' => $r->started_at?->toIso8601String(),
                    'counts' => [...self::EMPTY, ...$counts, 'untested' => $items->count() - $r->results->count(), 'total' => $items->count()],
                    'p1_failed' => $r->results->filter(fn ($x) => $x->result->value === 'fail' && $items->get($x->checklist_item_id)?->priority === 'P1')->count(),
                ];
            })->all());
    }
}
