<?php

namespace App\Reports;

use App\Enums\Resolution;
use App\Enums\RetestResult;
use App\Enums\WorkItemType;
use App\Models\Project;
use App\Models\TestCase;
use App\Models\WorkItem;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Xu hướng lỗi (skills-quality-insights mục 1): lỗi theo tháng, điểm nóng theo module, cụm lỗi cùng requirement, test case vừa
 * fail hay fail liên tục. Dưới ngưỡng cỡ mẫu thì chỉ là quan sát, không gọi là xu hướng.
 */
class DefectTrends
{
    public const MONTHS = 12;

    public const MIN_BUGS = 5;

    public const MIN_MONTHS = 3;

    /** Lỗi mở từ chừng này ngày là lỗi già */
    public const OLD_DAYS = 30;

    /** Bug đóng với các kết luận này không phải lỗi thật */
    public const NOT_DEFECTS = [Resolution::Duplicate, Resolution::CannotReproduce, Resolution::NotABug];

    /** @return array<string, mixed> */
    public static function build(Project $project): array
    {
        $bugs = self::defects($project, ['bug.testCase.module', 'bug.testCase.requirements', 'module', 'retests']);
        $found = self::foundOn(...);
        $monthsWithBugs = $bugs->map(fn (WorkItem $b) => $found($b)->format('Y-m'))->unique()->count();

        return [
            'total' => $bugs->count(), 'open' => $bugs->filter(self::isOpen(...))->count(),
            'enough' => $bugs->count() >= self::MIN_BUGS && $monthsWithBugs >= self::MIN_MONTHS, 'months_with_bugs' => $monthsWithBugs,
            'months' => self::months($bugs, $found), 'modules' => self::modules($bugs, $found), 'clusters' => self::clusters($project, $bugs), 'cases' => self::cases($project, $bugs),
        ];
    }

    /**
     * Số bug phát hiện, số bug đóng của các tháng gần đây, kể cả tháng không có bug (biểu đồ ở Tổng quan).
     *
     * @return list<array{month: string, found: int, closed: int}>
     */
    public static function monthly(Project $project, int $count): array
    {
        return self::months(self::defects($project, ['bug']), self::foundOn(...), $count, true);
    }

    /**
     * Lỗi thật: bỏ bug trùng, không tái hiện, không phải lỗi.
     *
     * @param  list<string>  $with
     * @return Collection<int, WorkItem>
     */
    private static function defects(Project $project, array $with): Collection
    {
        return WorkItem::query()->where('project_id', $project->id)->where('type', WorkItemType::Bug)->with($with)->orderByDesc('number')->get()
            ->each(fn (WorkItem $b) => $b->setRelation('project', $project))
            ->reject(fn (WorkItem $b) => in_array($b->bug?->resolution, self::NOT_DEFECTS, true));
    }

    /** Ngày phát hiện, theo giờ của đội. found_on chỉ là ngày nên giữ nguyên; giờ tạo lưu UTC thì phải đổi. */
    private static function foundOn(WorkItem $b): CarbonImmutable
    {
        $day = $b->bug?->found_on;

        return $day !== null ? CarbonImmutable::parse($day->format('Y-m-d'), self::timezone()) : self::local($b->created_at ?? now());
    }

    private static function local(CarbonInterface $at): CarbonImmutable
    {
        return CarbonImmutable::instance($at)->setTimezone(self::timezone());
    }

    private static function timezone(): string
    {
        return (string) config('app.local_timezone');
    }

    private static function isOpen(WorkItem $b): bool
    {
        return ! $b->isClosed();
    }

    /**
     * Số bug phát hiện và số bug đóng từng tháng, liền mạch từ tháng có dữ liệu đầu tiên trong các tháng gần đây.
     *
     * @param  Collection<int, WorkItem>  $bugs
     * @param  callable(WorkItem): CarbonImmutable  $found
     * @return list<array{month: string, found: int, closed: int}>
     */
    private static function months(Collection $bugs, callable $found, int $count = self::MONTHS, bool $blank = false): array
    {
        $opened = $bugs->countBy(fn (WorkItem $b) => $found($b)->format('Y-m'));
        $closed = $bugs->filter(fn (WorkItem $b) => ! self::isOpen($b) && $b->resolved_at !== null)->countBy(fn (WorkItem $b) => self::local($b->resolved_at)->format('Y-m'));
        $months = [];

        for ($i = $count - 1; $i >= 0; $i--) {
            $month = now(self::timezone())->startOfMonth()->subMonths($i)->format('Y-m');
            $row = ['month' => $month, 'found' => (int) ($opened[$month] ?? 0), 'closed' => (int) ($closed[$month] ?? 0)];

            if ($blank || $months !== [] || $row['found'] + $row['closed'] > 0) {
                $months[] = $row;
            }
        }

        return $months;
    }

    /**
     * @param  Collection<int, WorkItem>  $bugs
     * @param  callable(WorkItem): CarbonImmutable  $found
     * @return list<array<string, mixed>> điểm mở cao trước
     */
    private static function modules(Collection $bugs, callable $found): array
    {
        $rows = $bugs->groupBy(fn (WorkItem $b) => ($b->module ?? $b->bug?->testCase?->module)->prefix ?? '')->map(function (Collection $own, string $prefix) use ($found): array {
            $open = $own->filter(self::isOpen(...));
            $module = $own->map(fn (WorkItem $b) => $b->module ?? $b->bug?->testCase?->module)->first();

            return [
                'prefix' => $prefix === '' ? null : $prefix, 'name' => $module?->name, 'total' => $own->count(), 'open' => $open->count(),
                'points' => $open->sum(fn (WorkItem $b) => ReleaseRisk::WEIGHT[$b->bug?->severity->value ?? 'minor']),
                'severity' => $open->countBy(fn (WorkItem $b) => $b->bug?->severity->value ?? '')->forget('')->all(),
                'old' => $open->filter(fn (WorkItem $b) => $found($b)->lessThanOrEqualTo(now()->subDays(self::OLD_DAYS)))->count(),
                'not_fixed' => $own->filter(fn (WorkItem $b) => $b->retests->contains(fn ($r) => $r->result === RetestResult::NotFixed))->count(),
            ];
        });

        return array_values($rows->sortByDesc(fn (array $r) => [$r['points'], $r['total']])->all());
    }

    /**
     * Từ hai lỗi cùng trỏ về một requirement.
     *
     * @param  Collection<int, WorkItem>  $bugs
     * @return list<array<string, mixed>>
     */
    private static function clusters(Project $project, Collection $bugs): array
    {
        $byRequirement = [];

        foreach ($bugs as $b) {
            foreach ($b->bug?->testCase->requirements ?? [] as $r) {
                $byRequirement[$r->req_id]['title'] = $r->title;
                $byRequirement[$r->req_id]['bugs'][] = ['number' => $b->number, 'key' => "{$project->code}-{$b->number}", 'title' => $b->title, 'open' => self::isOpen($b)];
            }
        }

        $clusters = array_filter($byRequirement, fn (array $c) => count($c['bugs']) >= 2);
        uasort($clusters, fn (array $a, array $b) => count($b['bugs']) <=> count($a['bugs']));

        return array_map(fn (string $key, array $c) => ['key' => $key, ...$c], array_keys($clusters), $clusters);
    }

    /**
     * Test case đáng xem lại, kèm bug đang mở của nó. Fail mà chưa có bug thì phải phân loại: lỗi app, test case sai hay môi trường.
     *
     * @param  Collection<int, WorkItem>  $bugs
     * @return list<array<string, mixed>>
     */
    private static function cases(Project $project, Collection $bugs): array
    {
        $trends = array_filter(TestTrends::for($project), fn (array $t) => in_array($t['kind'], ['new_fail', 'repeated', 'flip', 'fail_once', 'blocked'], true));
        $open = $bugs->filter(self::isOpen(...))->groupBy(fn (WorkItem $b) => (int) $b->bug?->test_case_id);
        $order = array_flip(['new_fail', 'repeated', 'flip', 'fail_once', 'blocked']);
        $rows = TestCase::query()->where('project_id', $project->id)->where('is_deprecated', false)->whereIn('id', array_keys($trends))->with('module:id,name')->get(['id', 'module_id', 'tc_id', 'scenario', 'platform'])
            ->map(fn (TestCase $c) => [
                'key' => $c->tc_id, 'title' => $c->scenario, 'module' => $c->module->name, 'platform' => $c->platform->value, 'kind' => $trends[$c->id]['kind'],
                'results' => array_reverse($trends[$c->id]['results']),
                'bugs' => array_values($open->get($c->id, collect())->map(fn (WorkItem $b) => ['number' => $b->number, 'key' => "{$project->code}-{$b->number}"])->all()),
            ])->all();
        usort($rows, fn (array $a, array $b) => [$order[$a['kind']], $a['key']] <=> [$order[$b['kind']], $b['key']]);

        return $rows;
    }
}
