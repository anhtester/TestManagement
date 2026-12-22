<?php

namespace App\Reports;

use App\Automation\AutomationStatus;
use App\Enums\RequirementStatus;
use App\Models\Checklist;
use App\Models\ChecklistItem;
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
 * @phpstan-type CaseRow array{key: string, platform: string, result: string|null, automated: bool, flaky: bool, bugs: int}
 * @phpstan-type Row array{id: int, key: string, title: string|null, status: string, module_id: int, platforms: list<string>, story: array{number: int, key: string, code: string|null, title: string|null}|null, epic: array{number: int, key: string, title: string|null}|null, coverage: string, test_cases: list<CaseRow>, checklist_items: int, open_bugs: list<array{number: int, key: string, severity: string|null}>}
 */
class Traceability
{
    public const COVERAGE = ['none', 'checklist', 'manual', 'partial', 'automated', 'excluded'];

    /**
     * @param  list<int>|null  $moduleIds
     * @return list<Row> theo thứ tự mã
     */
    public static function requirements(Project $project, ?array $moduleIds = null): array
    {
        $requirements = Requirement::query()->where('project_id', $project->id)->when($moduleIds !== null, fn ($q) => $q->whereIn('module_id', $moduleIds))
            ->with(['story.parent', 'testCases' => fn ($q) => $q->where('is_deprecated', false)->select(['test_cases.id', 'tc_id', 'platform'])])
            ->orderByRaw('length(req_id)')->orderBy('req_id')->get(['id', 'req_id', 'title', 'status', 'module_id', 'platforms', 'story_id']);
        $latest = LatestResults::for($project);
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
                ];
            })->all());
            $story = $r->story;
            $epic = $story?->parent;
            $items = $checked[$r->req_id] ?? 0;

            return [
                'id' => $r->id, 'key' => $r->req_id, 'title' => $r->title, 'status' => $r->status->value, 'module_id' => $r->module_id, 'platforms' => $r->platforms ?? [],
                'story' => $story === null ? null : ['number' => $story->number, 'key' => "{$project->code}-{$story->number}", 'code' => $story->external_code, 'title' => $story->title],
                'epic' => $epic === null ? null : ['number' => $epic->number, 'key' => "{$project->code}-{$epic->number}", 'title' => $epic->title],
                'coverage' => self::coverage($r->status, $cases, $items), 'test_cases' => $cases, 'checklist_items' => $items, 'open_bugs' => array_values($open),
            ];
        })->all());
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
        $pairs = ['total' => 0, 'covered' => 0];

        foreach ($rows as $row) {
            foreach ($row['test_cases'] as $c) {
                $cases[$c['key']] = $c;
            }

            if ($row['coverage'] !== 'excluded') {
                $have = array_unique(array_column($row['test_cases'], 'platform'));
                $pairs['total'] += count($row['platforms']);
                $pairs['covered'] += count(array_intersect($row['platforms'], $have));
            }
        }

        $results = array_count_values(array_map(fn (array $c) => $c['result'] ?? 'untested', $cases));

        return [
            'coverage' => $counts, 'in_scope' => $in, 'covered' => $counts['manual'] + $counts['partial'] + $counts['automated'], 'platforms' => $pairs,
            'cases' => count($cases), 'automated' => count(array_filter(array_column($cases, 'automated'))),
            'results' => [...['pass' => 0, 'fail' => 0, 'blocked' => 0, 'skipped' => 0, 'untested' => 0], ...$results, 'total' => count($cases)],
        ];
    }
}
