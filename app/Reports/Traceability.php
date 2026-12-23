<?php

namespace App\Reports;

use App\Automation\AutomationStatus;
use App\Enums\RequirementStatus;
use App\Enums\ReviewStatus;
use App\Models\Checklist;
use App\Models\ChecklistItem;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Requirement;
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
        $requirements = Requirement::query()->where('project_id', $project->id)->when($moduleIds !== null, fn ($q) => $q->whereIn('module_id', $moduleIds))
            ->with(['story.parent', 'testCases' => fn ($q) => $q->where('is_deprecated', false)->select(['test_cases.id', 'tc_id', 'platform', 'review_status'])])
            ->orderByRaw('length(req_id)')->orderBy('req_id')->get(['id', 'req_id', 'title', 'status', 'module_id', 'platforms', 'story_id']);
        $latest = LatestResults::for($project, null, $milestone, environment: $environment);
        $scripts = AutomationStatus::for($project);
        $bugs = self::openBugs($project);
        $checked = self::checklistItems($project);

        return array_values($requirements->map(function (Requirement $r) use ($project, $latest, $scripts, $bugs, $checked): array {
            $open = [];
            $cases = array_values($r->testCases->sortBy(fn ($c) => [strlen($c->tc_id), $c->tc_id])->map(function ($c) use ($latest, $scripts, $bugs, &$open): array {
                $own = $bugs[$c->id] ?? [];
                $open += $own;

                return [
                    'key' => $c->tc_id, 'platform' => $c->platform->value, 'result' => $latest->get($c->id)?->result,
                    'automated' => isset($scripts[$c->tc_id]), 'flaky' => $scripts[$c->tc_id]['flaky'] ?? false, 'bugs' => count($own),
                    'approved' => $c->review_status === ReviewStatus::Approved,
                ];
            })->all());
            $story = $r->story;
            $epic = $story?->parent;
            $items = $checked[$r->req_id] ?? 0;

            return [
                'id' => $r->id, 'key' => $r->req_id, 'title' => $r->title, 'status' => $r->status->value, 'module_id' => $r->module_id, 'platforms' => $r->platforms ?? [],
                'story' => $story === null ? null : ['number' => $story->number, 'key' => "{$project->code}-{$story->number}", 'code' => $story->external_code, 'title' => $story->title],
                'epic' => $epic === null ? null : ['number' => $epic->number, 'key' => "{$project->code}-{$epic->number}", 'title' => $epic->title],
                'coverage' => self::coverage($r->status, $cases, $items), 'metrics' => self::metrics($cases), 'test_cases' => $cases, 'checklist_items' => $items, 'open_bugs' => array_values($open),
            ];
        })->all());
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
