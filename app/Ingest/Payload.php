<?php

namespace App\Ingest;

use App\Models\IngestBatch;
use App\Models\IngestBatchItem;
use App\Models\ModuleNote;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\RequirementChange;
use App\Models\TestCase;
use App\Models\User;
use App\Models\WorkItem;
use App\Models\WorkItemComment;
use App\Models\WorkItemLink;
use App\Queries\RequirementQuery;
use App\WorkItems\WorkItemService;

/** Bản ghi → JSON trả cho API / MCP, cùng tên trường với JSON ghi vào (JsonDocument), kèm vài trường chỉ đọc. */
class Payload
{
    /** @return array<string, mixed> */
    public static function requirement(Requirement $r): array
    {
        return [
            'req_id' => $r->req_id,
            'module' => $r->module->prefix,
            'title' => $r->title,
            'description' => $r->description,
            'acceptance_criteria' => $r->acceptance_criteria,
            'status' => $r->status->value,
            'status_note' => $r->status_note,
            'source' => $r->source,
            'platforms' => $r->platforms ?? [],
            'story' => $r->story?->external_code,
            'version' => $r->version,
            'updated_at' => $r->updated_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function batch(IngestBatch $batch): array
    {
        return [
            'batch' => $batch->code,
            'status' => $batch->status,
            'review_reason' => $batch->review_reason,
            'stats' => $batch->stats ?? [],
            'errors' => $batch->messages ?? [],
            'results' => $batch->items()->orderBy('id')->get()->map(fn (IngestBatchItem $i) => [
                'type' => $i->entity_type, 'key' => $i->entity_key, 'row' => $i->row_no, 'result' => $i->result,
                'version' => $i->version_after, 'message' => $i->message,
            ])->all(),
        ];
    }

    /**
     * Lần gọi không để lại lô nào vì không có gì thay đổi.
     *
     * @param  array<string, mixed>  $report
     * @return array<string, mixed>
     */
    public static function unchanged(array $report): array
    {
        return [
            'batch' => null, 'status' => 'unchanged', 'stats' => $report['stats'], 'errors' => $report['errors'],
            'results' => array_map(fn ($row) => [
                'type' => $row['type'], 'key' => $row['key'], 'row' => $row['line'], 'result' => $row['result'], 'version' => null, 'message' => $row['message'],
            ], $report['rows']),
        ];
    }

    /** @return array<string, mixed> */
    public static function note(ModuleNote $n): array
    {
        return [
            ...($n->kind === 'risk' ? [
                'risk_id' => $n->code,
                'module' => $n->module->prefix,
                'title' => $n->title,
                'description' => $n->description,
                'mitigation' => $n->mitigation,
            ] : [
                'amb_id' => $n->code,
                'module' => $n->module->prefix,
                'question' => $n->title,
                'impact' => $n->impact,
                'level' => $n->level?->value,
                'assumption' => $n->assumption,
                'status' => $n->status?->value,
                'status_note' => $n->status_note,
                'conclusion' => $n->conclusion,
            ]),
            'version' => $n->version,
            'updated_at' => $n->updated_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function change(RequirementChange $c): array
    {
        return [
            'module' => $c->module->prefix,
            'date' => $c->changed_on->format('Y-m-d'),
            'type' => $c->type,
            'source' => $c->source,
            'summary' => $c->summary,
            'affected_requirements' => $c->affected_requirements,
            'affected_test_cases' => $c->affected_test_cases,
        ];
    }

    /** @return array<string, mixed> */
    public static function testCase(TestCase $t): array
    {
        return [
            'tc_id' => $t->tc_id,
            'module' => $t->module->prefix,
            'platform' => $t->platform->value,
            'req_ids' => $t->req_ids ?? [],
            'risk_level' => $t->risk_level?->value,
            'scenario' => $t->scenario,
            'pre_condition' => $t->pre_condition,
            'steps' => $t->steps,
            'test_data' => $t->test_data,
            'expected_result' => $t->expected_result,
            'priority' => $t->priority?->value,
            'automation' => $t->automation?->value,
            'auto_type' => $t->auto_type,
            'tags' => $t->tags ?? [],
            'group_code' => $t->group_code,
            'group_name' => $t->group_name,
            'round' => $t->round,
            'is_deprecated' => $t->is_deprecated,
            'review_status' => $t->review_status->value,
            'version' => $t->version,
            'updated_at' => $t->updated_at?->toIso8601String(),
        ];
    }

    /** Quan hệ cần nạp sẵn cho ticket() */
    public const TICKET_RELATIONS = ['parent', 'module', 'assignee', 'labels'];

    /** @return array<string, mixed> */
    public static function ticket(WorkItem $w, Project $project): array
    {
        $parent = $w->parent_id === null ? null : $w->parent;

        return [
            'key' => "{$project->code}-{$w->number}",
            'code' => $w->external_code,
            'type' => $w->type->value,
            'title' => $w->title,
            'status' => $w->status->value,
            'priority' => $w->priority?->value,
            'parent' => $parent === null ? null : "{$project->code}-{$parent->number}",
            'module' => $w->module?->prefix,
            'assignee' => $w->assignee?->name,
            'due_date' => $w->due_date?->format('Y-m-d'),
            'labels' => $w->labels->pluck('name')->all(),
            'updated_at' => $w->updated_at?->toIso8601String(),
        ];
    }

    /**
     * Một ticket đầy đủ: mô tả, ticket con, liên kết, comment; Story kèm requirement.
     *
     * @return array<string, mixed>
     */
    public static function ticketDetail(WorkItem $w, Project $project, User $viewer): array
    {
        $key = fn (WorkItem $other) => "{$project->code}-{$other->number}";
        $links = WorkItemLink::query()->with(['source', 'target'])->where(fn ($q) => $q->where('source_id', $w->id)->orWhere('target_id', $w->id))->get();

        return [
            ...self::ticket($w->load(self::TICKET_RELATIONS), $project),
            'description' => $w->description,
            'reporter' => $w->reporter?->name,
            'children' => $w->children->map(fn (WorkItem $c) => ['key' => $key($c), 'type' => $c->type->value, 'title' => $c->title, 'status' => $c->status->value])->all(),
            'links' => $links->filter(fn (WorkItemLink $l) => $l->getRelation('source') !== null && $l->getRelation('target') !== null)
                ->map(fn (WorkItemLink $l) => $l->source_id === $w->id
                    ? ['type' => $l->type, 'key' => $key($l->target)]
                    : ['type' => WorkItemService::inverse($l->type), 'key' => $key($l->source)])->values()->all(),
            'comments' => $w->comments()->with('user')->orderBy('id')->get()->map(fn (WorkItemComment $c) => [
                'author' => $c->user?->name, 'agent' => $c->agent, 'body' => $c->body, 'created_at' => $c->created_at?->toIso8601String(),
            ])->all(),
            ...($viewer->canInProject($project, 'requirement.view') ? [
                'requirements' => $w->requirements()->withCount(['testCases' => RequirementQuery::inUse(...)])->orderBy('req_id')->get()->map(fn (Requirement $r) => [
                    'req_id' => $r->req_id, 'title' => $r->title, 'status' => $r->status->value, 'test_cases' => $r->test_cases_count,
                ])->all(),
            ] : []),
        ];
    }
}
