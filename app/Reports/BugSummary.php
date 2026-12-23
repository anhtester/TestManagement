<?php

namespace App\Reports;

use App\Enums\Severity;
use App\Enums\WorkItemType;
use App\Models\Project;
use App\Models\WorkItem;
use App\WorkItems\Statuses;
use Illuminate\Support\Collection;

/**
 * Tổng hợp bug (đợt 5, tham khảo TestRail "Defects Summary"): đếm bug theo module, mức độ, trạng thái, người phụ trách,
 * test case hoặc requirement; mỗi nhóm có số đang mở / đã đóng, mức độ của bug đang mở và danh sách bug.
 * Một bug gắn test case thuộc nhiều requirement thì có mặt ở từng requirement đó.
 */
class BugSummary
{
    public const BY = ['module', 'severity', 'status', 'assignee', 'test_case', 'requirement'];

    /** Số bug liệt kê trong mỗi nhóm; còn lại ghi "và N bug khác" */
    public const LISTED = 20;

    /** @return array{totals: array<string, mixed>, groups: list<array<string, mixed>>} */
    public static function build(Project $project, string $by, bool $openOnly): array
    {
        $statuses = Statuses::for($project);
        $bugs = WorkItem::query()->where('project_id', $project->id)->where('type', WorkItemType::Bug)
            ->with(['bug.testCase.module', 'bug.testCase.requirements', 'module', 'assignee'])->orderByDesc('number')->get()
            ->map(fn (WorkItem $b) => $b->setRelation('project', $project));
        $isOpen = fn (WorkItem $b): bool => ! $statuses->isClosed($b->status);
        $shown = $openOnly ? $bugs->filter($isOpen) : $bugs;
        $groups = [];

        foreach ($shown as $b) {
            foreach (self::keys($b, $by, $statuses) as [$key, $label, $link]) {
                $groups[$key] ??= ['key' => $key, 'label' => $label, 'link' => $link, 'bugs' => []];
                $groups[$key]['bugs'][] = $b;
            }
        }

        $rows = array_map(function (array $g) use ($isOpen, $project): array {
            /** @var Collection<int, WorkItem> $own */
            $own = collect($g['bugs']);
            $open = $own->filter($isOpen);

            return [
                'key' => $g['key'], 'label' => $g['label'], 'link' => $g['link'],
                'total' => $own->count(), 'open' => $open->count(), 'closed' => $own->count() - $open->count(),
                'severity' => self::severities($open),
                'bugs' => $own->take(self::LISTED)->map(fn (WorkItem $b) => [
                    'number' => $b->number, 'key' => "{$project->code}-{$b->number}", 'title' => $b->title,
                    'open' => $isOpen($b), 'severity' => $b->bug?->severity?->value,
                ])->values()->all(),
            ];
        }, array_values($groups));
        // nhiều bug đang mở trước; mức độ theo thứ tự nặng → nhẹ
        usort($rows, fn (array $a, array $b) => $by === 'severity'
            ? array_search($a['key'], [...array_column(Severity::cases(), 'value'), ''], true) <=> array_search($b['key'], [...array_column(Severity::cases(), 'value'), ''], true)
            : [$b['open'], $b['total'], $a['label']] <=> [$a['open'], $a['total'], $b['label']]);
        $open = $bugs->filter($isOpen);

        return [
            'totals' => ['total' => $bugs->count(), 'open' => $open->count(), 'closed' => $bugs->count() - $open->count(), 'severity' => self::severities($open)],
            'groups' => $rows,
        ];
    }

    /**
     * Nhóm của một bug: khoá, tên hiện, bộ lọc của trang Danh sách ticket ra đúng các bug đó
     *
     * @return list<array{0: string, 1: string|null, 2: array<string, string>}>
     */
    private static function keys(WorkItem $b, string $by, Statuses $statuses): array
    {
        $case = $b->bug?->testCase;

        return array_values(match ($by) {
            'module' => [($m = $b->module ?? $case?->module) === null ? ['', null, ['module' => 'none']] : [$m->prefix, $m->prefix.' · '.$m->name, ['module' => $m->prefix]]],
            'severity' => [($s = $b->bug?->severity?->value) === null ? ['', null, ['severity' => 'none']] : [$s, $s, ['severity' => $s]]],
            'status' => [[$b->status, $statuses->get($b->status)?->label() ?? $b->status, ['status' => $b->status]]],
            'assignee' => [$b->assignee === null ? ['', null, ['assignee' => 'none']] : [(string) $b->assignee->id, $b->assignee->name, ['assignee' => (string) $b->assignee->id]]],
            'test_case' => [$case === null ? ['', null, ['tc_id' => 'none']] : [$case->tc_id, $case->tc_id.' · '.$case->scenario, ['tc_id' => $case->tc_id]]],
            default => $case === null || $case->requirements->isEmpty() ? [['', null, ['req_id' => 'none']]]
                : $case->requirements->map(fn ($r) => [$r->req_id, $r->req_id.' · '.$r->title, ['req_id' => $r->req_id]])->values()->all(),
        });
    }

    /**
     * @param  Collection<int, WorkItem>  $bugs
     * @return array<string, int>
     */
    private static function severities(Collection $bugs): array
    {
        return [...array_fill_keys(array_column(Severity::cases(), 'value'), 0), ...$bugs->countBy(fn (WorkItem $b) => $b->bug->severity->value ?? '')->forget('')->all()];
    }
}
