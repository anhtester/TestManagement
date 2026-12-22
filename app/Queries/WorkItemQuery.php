<?php

namespace App\Queries;

use App\Enums\Priority;
use App\Enums\Severity;
use App\Enums\WorkItemType;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\TestCase;
use App\Models\User;
use App\Models\WorkItem;
use App\Support\Search;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/** Lọc ticket cho Kanban, backlog, danh sách, REST API và MCP. */
class WorkItemQuery
{
    /** Giá trị lọc "không có" của người phụ trách, Epic */
    public const NONE = 'none';

    /** Giá trị lọc "của tôi" */
    public const ME = 'me';

    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', Rule::enum(WorkItemType::class)],
            'status' => ['nullable', 'string', 'max:20'],
            'priority' => ['nullable', Rule::enum(Priority::class)],
            'assignee' => ['nullable', 'string', 'regex:/^(none|me|\d{1,18})$/'],
            'epic' => ['nullable', 'string', 'regex:/^(none|\d{1,9})$/'],   // số của Epic: 12 trong CRM-12
            'label' => ['nullable', 'integer', 'min:1'],
            'module' => ['nullable', 'string', 'max:30'],
            'severity' => ['nullable', Rule::enum(Severity::class)],
            'milestone' => ['nullable', 'string', 'max:120'],        // slug, hoặc none
            'state' => ['nullable', Rule::in(['open', 'closed'])],
            'tc_id' => ['nullable', 'string', 'max:60'],             // bug của test case này
            'confirm' => ['nullable', Rule::in(['waiting'])],         // bug do AI mở, chưa ai xác nhận
        ];
    }

    /**
     * @param  array<string, string>  $filters
     * @return Builder<WorkItem>
     */
    public static function filtered(Project $project, User $user, array $filters): Builder
    {
        $f = fn (string $key) => $filters[$key] ?? '';
        $query = WorkItem::query()->where('work_items.project_id', $project->id)
            ->when($f('type') !== '', fn ($q) => $q->where('type', $f('type')))
            ->when($f('status') !== '', fn ($q) => $q->where('status', $f('status')))
            ->when($f('priority') !== '', fn ($q) => $q->where('priority', $f('priority')))
            ->when($f('assignee') === self::NONE, fn ($q) => $q->whereNull('assignee_id'))
            ->when($f('assignee') === self::ME, fn ($q) => $q->where('assignee_id', $user->id))
            ->when(ctype_digit($f('assignee')), fn ($q) => $q->where('assignee_id', (int) $f('assignee')))
            ->when($f('label') !== '', fn ($q) => $q->whereHas('labels', fn ($l) => $l->whereKey((int) $f('label'))))
            ->when($f('severity') !== '', fn ($q) => $q->whereHas('bug', fn ($b) => $b->where('severity', $f('severity'))))
            ->when($f('confirm') !== '', fn ($q) => $q->where('type', WorkItemType::Bug)->where('source', 'ai')->whereHas('bug', fn ($b) => $b->whereNull('confirmed_at')->whereNull('resolution')))
            ->when($f('milestone') === self::NONE, fn ($q) => $q->whereNull('milestone_id'))
            ->when(! in_array($f('milestone'), ['', self::NONE], true), fn ($q) => $q->whereIn('milestone_id', Milestone::query()->where('project_id', $project->id)->where('slug', $f('milestone'))->select('id')))
            ->when($f('state') !== '', fn ($q) => $f('state') === 'open' ? $q->open() : $q->closed())
            ->when($f('tc_id') !== '', fn ($q) => $q->whereHas('bug', fn ($b) => $b->whereIn('test_case_id', TestCase::query()->where('project_id', $project->id)->where('tc_id', $f('tc_id'))->select('id'))))
            ->when($f('module') !== '', fn ($q) => $q->whereIn('module_id', $project->modules()->reorder()->where('prefix', $f('module'))->select('id')));

        if ($f('epic') !== '') {
            $epics = WorkItem::query()->where('project_id', $project->id)->where('type', WorkItemType::Epic)
                ->when($f('epic') !== self::NONE, fn ($q) => $q->where('number', (int) $f('epic')))->select('id');
            // Subtask thuộc Epic của ticket cha
            $inEpic = fn ($q) => $q->whereIn('parent_id', $epics)
                ->orWhereIn('parent_id', WorkItem::query()->where('project_id', $project->id)->whereIn('parent_id', $epics)->select('id'));
            $f('epic') === self::NONE
                ? $query->where('type', '!=', WorkItemType::Epic)->where(fn ($q) => $q->whereNull('parent_id')->orWhereNot($inEpic))
                : $query->where($inEpic);
        }

        return $f('q') === '' ? $query : $query->whereIn('work_items.id', self::search($project, $f('q')));
    }

    /**
     * Tìm theo mã, tiêu đề, mô tả; không phân biệt dấu (Search).
     *
     * @return list<int>
     */
    private static function search(Project $project, string $q): array
    {
        $words = Search::words($q);
        $found = [];

        foreach (WorkItem::query()->where('project_id', $project->id)->toBase()->select(['id', 'number', 'external_code', 'title', 'description'])->cursor() as $row) {
            if (Search::matches($words, "{$project->code}-{$row->number}", $row->external_code, $row->title, $row->description)) {
                $found[] = (int) $row->id;
            }
        }

        return $found;
    }
}
