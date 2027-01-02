<?php

namespace App\Reports;

use App\Automation\AutomationStatus;
use App\Enums\RequirementStatus;
use App\Enums\ReviewStatus;
use App\Enums\WorkItemType;
use App\Models\Checklist;
use App\Models\ChecklistItem;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\TestCase;
use App\Models\WorkItem;
use App\Queries\LatestResults;
use App\WorkItems\Statuses;
use Illuminate\Support\Facades\DB;

/**
 * Ma trận truy vết tính trực tiếp Epic → Story → REQ → TC → kết quả → Bug. Mức độ phủ theo skills-coverage-traceability:
 * excluded (loại trừ có căn cứ) · none (chưa có TC) · checklist (chỉ có checklist) · manual (thủ công) · partial (automate một
 * phần) · automated (mọi TC đều có script). Test case Deprecated không tính là đang phủ.
 *
 * Bốn chỉ số của từng requirement (đợt 5, theo Squash TM): có test case · mọi test case đã duyệt · mọi test case đã chạy · mọi
 * test case đạt ở lần chạy gần nhất. Cộng dồn lên Story, Epic, module bằng số requirement đạt từng chỉ số. Lọc theo mốc release,
 * môi trường thì "đã chạy", "đạt" chỉ tính các lần chạy thuộc mốc / môi trường đó (theo Xray).
 *
 * @phpstan-type CaseRow array{key: string, platform: string, result: string|null, automated: bool, flaky: bool, bugs: int, approved: bool}
 * @phpstan-type Row array{id: int, key: string, title: string|null, status: string, module_id: int, platforms: list<string>, story: array{number: int, key: string, code: string|null, title: string|null}|null, epic: array{number: int, key: string, title: string|null}|null, coverage: string, metrics: array{tested: bool, reviewed: bool, executed: bool, passed: bool}, test_cases: list<CaseRow>, checklist_items: int, open_bugs: list<array{number: int, key: string, severity: string|null}>}
 */
class Traceability
{
    public const COVERAGE = ['none', 'checklist', 'manual', 'partial', 'automated', 'excluded'];

    /** Bốn chỉ số theo thứ tự hiện */
    public const METRICS = ['tested', 'reviewed', 'executed', 'passed'];

    /**
     * @param  list<int>|null  $moduleIds
     * @return list<Row> theo thứ tự mã
     */
    public static function requirements(Project $project, ?array $moduleIds = null, ?Milestone $milestone = null, ?string $environment = null): array
    {
        // đọc thẳng từng dòng, không dựng model: dự án vài nghìn requirement thì riêng việc dựng model đã mất hơn nửa giây
        $requirements = Requirement::query()->where('project_id', $project->id)->when($moduleIds !== null, fn ($q) => $q->whereIn('module_id', $moduleIds))
            ->orderByRaw('length(req_id)')->orderBy('req_id')->toBase()->get(['id', 'req_id', 'title', 'status', 'module_id', 'platforms', 'story_id']);
        $stories = self::stories($project);
        $cases = self::cases($project, $milestone, $environment);
        $checked = self::checklistItems($project);
        $linked = [];

        foreach (DB::table('requirement_test_case')->whereIn('requirement_id', Requirement::query()->where('project_id', $project->id)
            ->when($moduleIds !== null, fn ($q) => $q->whereIn('module_id', $moduleIds))->select('id'))->get(['requirement_id', 'test_case_id']) as $link) {
            if (isset($cases[(int) $link->test_case_id])) {
                $linked[(int) $link->requirement_id][] = $cases[(int) $link->test_case_id];
            }
        }

        return array_values($requirements->map(function (object $r) use ($stories, $linked, $checked): array {
            $own = $linked[(int) $r->id] ?? [];
            usort($own, fn (array $a, array $b): int => $a['order'] <=> $b['order']);
            $cases = array_column($own, 'row');
            $open = [];

            foreach ($own as $case) {
                $open += $case['open'];
            }

            $status = RequirementStatus::from((string) $r->status);
            $items = $checked[$r->req_id] ?? 0;
            $story = $stories[(int) $r->story_id] ?? ['story' => null, 'epic' => null];

            return [
                'id' => (int) $r->id, 'key' => (string) $r->req_id, 'title' => $r->title, 'status' => $status->value, 'module_id' => (int) $r->module_id, 'platforms' => json_decode((string) $r->platforms, true) ?? [],
                'story' => $story['story'], 'epic' => $story['epic'],
                'coverage' => self::coverage($status, $cases, $items), 'metrics' => self::metrics($cases), 'test_cases' => $cases, 'checklist_items' => $items, 'open_bugs' => array_values($open),
            ];
        })->all());
    }

    /**
     * Chỉ đếm requirement đã có test case, cùng kết quả với đếm từ requirements(): trang mốc release và Tổng quan chỉ cần con số,
     * không cần kết quả chạy, automation và bug của từng test case (dự án lớn thì riêng phần đó mất nửa giây).
     *
     * @param  list<int>  $moduleIds
     * @return array{total: int, covered: int, missing: list<string>}
     */
    public static function covered(Project $project, array $moduleIds): array
    {
        $in = fn () => Requirement::query()->where('project_id', $project->id)->whereIn('module_id', $moduleIds);
        $linked = array_flip(array_map(intval(...), DB::table('requirement_test_case')->whereIn('requirement_id', $in()->select('id'))
            ->whereIn('test_case_id', TestCase::query()->where('project_id', $project->id)->where('is_deprecated', false)->select('id'))
            ->distinct()->pluck('requirement_id')->all()));
        [$total, $missing] = [0, []];

        foreach ($in()->orderByRaw('length(req_id)')->orderBy('req_id')->toBase()->get(['id', 'req_id', 'status']) as $r) {
            $has = isset($linked[(int) $r->id]);

            if (! $has && self::coverage(RequirementStatus::from((string) $r->status), [], 0) === 'excluded') {
                continue;
            }

            $total++;
            $has || $missing[] = (string) $r->req_id;
        }

        return ['total' => $total, 'covered' => $total - count($missing), 'missing' => array_slice($missing, 0, 50)];
    }

    /**
     * Test case đang dùng, mỗi cái tính một lần dù gắn nhiều requirement. order: thứ tự theo mã; open: bug đang mở.
     *
     * @return array<int, array{order: int, row: CaseRow, open: array<int, array{number: int, key: string, severity: string|null}>}> theo id test case
     */
    private static function cases(Project $project, ?Milestone $milestone, ?string $environment): array
    {
        $latest = LatestResults::for($project, null, $milestone, environment: $environment);
        $scripts = AutomationStatus::for($project);
        $bugs = self::openBugs($project);
        $cases = TestCase::query()->where('project_id', $project->id)->where('is_deprecated', false)->toBase()->get(['id', 'tc_id', 'platform', 'review_status'])->all();
        // so ở PHP: collation của CSDL xếp chữ hoa, chữ thường, gạch dưới khác với so từng ký tự
        usort($cases, fn (object $a, object $b): int => [strlen($a->tc_id), $a->tc_id] <=> [strlen($b->tc_id), $b->tc_id]);
        $rows = [];

        foreach ($cases as $order => $c) {
            $open = $bugs[(int) $c->id] ?? [];
            $rows[(int) $c->id] = ['order' => $order, 'open' => $open, 'row' => [
                'key' => (string) $c->tc_id, 'platform' => (string) $c->platform, 'result' => $latest->get((int) $c->id)?->result,
                'automated' => isset($scripts[$c->tc_id]), 'flaky' => $scripts[$c->tc_id]['flaky'] ?? false, 'bugs' => count($open),
                'approved' => $c->review_status === ReviewStatus::Approved->value,
            ]];
        }

        return $rows;
    }

    /** @return array<int, array{story: array{number: int, key: string, code: string|null, title: string|null}, epic: array{number: int, key: string, title: string|null}|null}> theo id Story */
    private static function stories(Project $project): array
    {
        return WorkItem::query()->where('project_id', $project->id)->where('type', WorkItemType::Story)->with('parent:id,number,title')->get(['id', 'number', 'external_code', 'title', 'parent_id'])
            ->mapWithKeys(fn (WorkItem $s) => [$s->id => [
                'story' => ['number' => $s->number, 'key' => "{$project->code}-{$s->number}", 'code' => $s->external_code, 'title' => $s->title],
                'epic' => $s->parent === null ? null : ['number' => $s->parent->number, 'key' => "{$project->code}-{$s->parent->number}", 'title' => $s->parent->title],
            ]])->all();
    }

    /**
     * @param  list<CaseRow>  $cases
     * @return array{tested: bool, reviewed: bool, executed: bool, passed: bool}
     */
    private static function metrics(array $cases): array
    {
        $tested = $cases !== [];
        $all = fn (callable $test): bool => $tested && array_filter($cases, fn (array $c) => ! $test($c)) === [];

        return [
            'tested' => $tested,
            'reviewed' => $all(fn (array $c) => $c['approved']),
            'executed' => $all(fn (array $c) => $c['result'] !== null),
            'passed' => $all(fn (array $c) => $c['result'] === 'pass'),
        ];
    }

    /** @param  list<CaseRow>  $cases */
    private static function coverage(RequirementStatus $status, array $cases, int $checklistItems): string
    {
        $scripts = count(array_filter(array_column($cases, 'automated')));

        return match (true) {
            // đã gỡ, hoặc chưa làm / chưa kiểm chứng: tài liệu đã nói lý do không có test case
            $cases === [] && in_array($status, [RequirementStatus::Deprecated, RequirementStatus::Unverified], true) => 'excluded',
            $cases === [] => $checklistItems > 0 ? 'checklist' : 'none',
            $scripts === 0 => 'manual',
            $scripts < count($cases) => 'partial',
            default => 'automated',
        };
    }

    /** @return array<int, array<int, array{number: int, key: string, severity: string|null}>> id test case => bug đang mở */
    private static function openBugs(Project $project): array
    {
        $bugs = [];

        foreach (DB::table('bug_details')->join('work_items', 'work_items.id', '=', 'bug_details.work_item_id')->where('work_items.project_id', $project->id)
            ->whereNull('work_items.deleted_at')->whereNotIn('work_items.status', Statuses::for($project)->closedKeys())->whereNotNull('bug_details.test_case_id')
            ->orderBy('number')->get(['number', 'severity', 'test_case_id']) as $b) {
            $bugs[(int) $b->test_case_id][(int) $b->number] = ['number' => (int) $b->number, 'key' => "{$project->code}-{$b->number}", 'severity' => $b->severity];
        }

        return $bugs;
    }

    /** @return array<string, int> REQ ID => số mục checklist */
    private static function checklistItems(Project $project): array
    {
        return ChecklistItem::query()->whereIn('checklist_id', Checklist::query()->where('project_id', $project->id)->select('id'))->get(['id', 'req_ids'])
            ->flatMap(fn (ChecklistItem $i) => $i->req_ids ?? [])->countBy()->all();
    }

    /**
     * Requirement trong phạm vi khai một nền tảng mà chưa có test case nào ở đó
     *
     * @param  Row  $row
     */
    public static function missesPlatform(array $row): bool
    {
        return $row['coverage'] !== 'excluded' && array_diff($row['platforms'], array_column($row['test_cases'], 'platform')) !== [];
    }

    /**
     * Số REQ theo mức độ phủ, tỷ lệ phủ trên phần trong phạm vi (đã trừ loại trừ), độ phủ từng nền tảng mà REQ khai.
     *
     * @param  list<Row>  $rows
     * @return array<string, mixed>
     */
    public static function summary(array $rows): array
    {
        $counts = [...array_fill_keys(self::COVERAGE, 0), ...array_count_values(array_column($rows, 'coverage'))];
        $in = count($rows) - $counts['excluded'];
        $cases = [];
        $pairs = ['total' => 0, 'covered' => 0, 'gaps' => 0];

        foreach ($rows as $row) {
            foreach ($row['test_cases'] as $c) {
                $cases[$c['key']] = $c;
            }

            if ($row['coverage'] !== 'excluded') {
                $have = array_unique(array_column($row['test_cases'], 'platform'));
                $pairs['total'] += count($row['platforms']);
                $pairs['covered'] += count(array_intersect($row['platforms'], $have));
                $pairs['gaps'] += self::missesPlatform($row) ? 1 : 0;
            }
        }

        $results = array_count_values(array_map(fn (array $c) => $c['result'] ?? 'untested', $cases));
        // bốn chỉ số: chỉ tính requirement trong phạm vi (đã trừ loại trừ)
        $scoped = array_filter($rows, fn (array $r) => $r['coverage'] !== 'excluded');
        $metrics = array_map(fn (string $m) => count(array_filter($scoped, fn (array $r) => $r['metrics'][$m])), array_combine(self::METRICS, self::METRICS));

        return [
            'coverage' => $counts, 'in_scope' => $in, 'metrics' => $metrics, 'covered' => $counts['manual'] + $counts['partial'] + $counts['automated'], 'platforms' => $pairs,
            'cases' => count($cases), 'automated' => count(array_filter(array_column($cases, 'automated'))),
            'results' => [...['pass' => 0, 'fail' => 0, 'blocked' => 0, 'skipped' => 0, 'untested' => 0], ...$results, 'total' => count($cases)],
        ];
    }
}
