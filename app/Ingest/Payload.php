<?php

namespace App\Ingest;

use App\Enums\WorkItemType;
use App\Models\BugRetest;
use App\Models\IngestBatch;
use App\Models\IngestBatchItem;
use App\Models\IssueLink;
use App\Models\ModuleNote;
use App\Models\Project;
use App\Models\ProjectDocument;
use App\Models\Requirement;
use App\Models\RequirementChange;
use App\Models\TestCase;
use App\Models\TestResult;
use App\Models\TestRun;
use App\Models\User;
use App\Models\WorkItem;
use App\Models\WorkItemComment;
use App\Models\WorkItemLink;
use App\Queries\RequirementQuery;
use App\TestRuns\TestRunService;
use App\WorkItems\TicketTypes;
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
            'extra' => (object) ($r->extra ?? []),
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
                'type' => $row['type'], 'key' => $row['key'], 'row' => $row['line'], 'result' => $row['result'], 'version' => null, 'message' => $row['message'] ?? (implode(' ', $row['warnings'] ?? []) ?: null),
            ], $report['rows']),
        ];
    }

    /**
     * Kết quả một file của lần đồng bộ Markdown (REST /files, công cụ tm_push_files): số đếm và các dòng bị chặn.
     *
     * @param  array{report: array<string, mixed>, review_reason: string|null}  $result
     * @return array<string, mixed>
     */
    public static function file(array $result, bool $dryRun): array
    {
        $report = $result['report'];

        return [
            'path' => $report['path'],
            // ignored: không có bảng nào, hoặc thuộc hệ thống khác; denied: người sở hữu token thiếu quyền
            'status' => match (true) {
                $report['status'] !== 'ready' => $report['status'],
                $result['review_reason'] !== null => 'pending_review',
                $dryRun => 'ready',
                $report['batch'] !== null => 'applied',
                default => $report['stats']['blocked'] > 0 ? 'blocked' : 'unchanged',
            },
            'message' => $report['message'],
            'review_reason' => $result['review_reason'],
            'batch' => $report['batch'],
            'stats' => $report['stats'],
            'new_modules' => $report['new_modules'],
            'errors' => $report['errors'],
            // không chặn gì: cột lạ đã giữ, cột thiếu, bảng không nhận ra, dòng có giá trị lạ
            'warnings' => [...($report['notices'] ?? []), ...self::rowWarnings($report['rows'])],
            'blocked' => array_values(array_map(
                fn (array $row) => ['line' => $row['line'], 'key' => $row['key'], 'message' => $row['message']],
                array_filter($report['rows'], fn (array $row) => $row['result'] === 'blocked'),
            )),
        ];
    }

    /**
     * Nhắc nhở ở từng dòng, gộp theo nội dung để một cột lạ không thành trăm dòng chữ.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<string>
     */
    private static function rowWarnings(array $rows): array
    {
        $keys = [];

        foreach ($rows as $row) {
            foreach ($row['warnings'] as $warning) {
                $keys[$warning][] = $row['key'];
            }
        }

        return array_map(
            fn (string $warning, array $list) => implode(', ', array_slice($list, 0, 5)).(count($list) > 5 ? '…' : '').': '.$warning,
            array_keys($keys), $keys,
        );
    }

    /** @return array<string, mixed> */
    public static function document(ProjectDocument $d): array
    {
        return [
            'path' => $d->path,
            'title' => $d->title,
            'module' => $d->module?->prefix,
            'version' => $d->version,
            'updated_at' => $d->updated_at?->toIso8601String(),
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
                'assignee' => $n->assignee?->name,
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
            'time' => $c->changed_time,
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
            'extra' => (object) ($t->extra ?? []),
            'review_status' => $t->review_status->value,
            'review_note' => $t->review_note,
            'approved_version' => $t->approved_version,
            'version' => $t->version,
            'updated_at' => $t->updated_at?->toIso8601String(),
        ];
    }

    /** Quan hệ cần nạp sẵn cho ticket() */
    public const TICKET_RELATIONS = ['parent', 'module', 'assignee', 'labels', 'milestone'];

    /** @return array<string, mixed> */
    public static function ticket(WorkItem $w, Project $project): array
    {
        $parent = $w->parent_id === null ? null : $w->parent;

        return [
            'key' => "{$project->code}-{$w->number}",
            'code' => $w->external_code,
            'type' => $w->typeKey(), 'type_name' => TicketTypes::for($project)->label($w->typeKey()),
            'title' => $w->title,
            'status' => $w->status, 'status_name' => $w->statuses()->get($w->status)?->label(), 'closed' => $w->isClosed(),
            'priority' => $w->priority?->value,
            'parent' => $parent === null ? null : "{$project->code}-{$parent->number}",
            'module' => $w->module?->prefix,
            'assignee' => $w->assignee?->name,
            'due_date' => $w->due_date?->format('Y-m-d'),
            'milestone' => $w->milestone?->slug,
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
            ...($w->type === WorkItemType::Bug ? ['bug' => self::bug($w, $project, $viewer)] : []),
            'reporter' => $w->reporter?->name,
            'attachments' => $w->attachments->pluck('original_name')->all(),
            'children' => $w->children->map(fn (WorkItem $c) => ['key' => $key($c), 'type' => $c->typeKey(), 'title' => $c->title, 'status' => $c->status])->all(),
            // issue tương ứng ở Jira, GitLab, GitHub
            'external_issues' => $w->issueLinks()->with('tracker')->get()->map(fn (IssueLink $l) => [
                'provider' => $l->tracker->provider, 'key' => $l->external_key, 'url' => $l->url, 'status' => $l->remote_status,
            ])->all(),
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

    /** @return array<string, mixed> */
    public static function run(TestRun $r, Project $project): array
    {
        return [
            'key' => "{$project->code}-R{$r->number}", 'code' => $r->external_code, 'name' => $r->name, 'platform' => $r->platform->value,
            'status' => $r->status, 'module' => $r->module?->prefix, 'environment' => $r->environment, 'build' => $r->build, 'device' => $r->device,
            'started_at' => $r->started_at?->toIso8601String(), 'finished_at' => $r->finished_at?->toIso8601String(),
        ];
    }

    /**
     * @param  string|null  $only  chỉ các kết quả này; untested: chưa chạy
     * @param  list<int>|null  $ids  chỉ các kết quả này
     * @return array<string, mixed>
     */
    public static function runDetail(TestRun $r, Project $project, ?string $only = null, ?array $ids = null): array
    {
        $results = $r->results()->with(['testCase', 'assignee', 'attachments'])
            ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))
            ->when($only === 'untested', fn ($q) => $q->whereNull('result'))
            ->when($ids === null && $only !== null && $only !== 'untested', fn ($q) => $q->where('result', $only))->orderBy('id')->get();

        return [
            ...self::run($r->load('module'), $project), 'note' => $r->note,
            'stats' => TestRunService::stats([$r->id])[$r->id],
            'results' => $results->map(fn (TestResult $x) => [
                'tc_id' => $x->testCase?->tc_id, 'scenario' => $x->testCase?->scenario, 'result' => $x->result?->value,
                'failed_step' => $x->failed_step, 'actual' => $x->actual, 'note' => $x->note, 'assignee' => $x->assignee?->name,
                'executed_at' => $x->executed_at?->toIso8601String(), 'evidence' => $x->attachments->pluck('original_name')->all(),
            ])->all(),
        ];
    }

    /** @return array<string, mixed> */
    private static function bug(WorkItem $w, Project $project, User $viewer): array
    {
        $bug = $w->bug?->load(['testCase', 'run']);
        $sees = $viewer->canInProject($project, 'test_case.view');

        return [
            'severity' => $bug?->severity?->value, 'resolution' => $bug?->resolution?->value,
            'tc_id' => $sees ? $bug?->testCase?->tc_id : null, 'req_ids' => $sees ? $bug->testCase->req_ids ?? [] : [],
            'run' => $sees && $bug?->run !== null ? "{$project->code}-R{$bug->run->number}" : null,
            'platform' => $bug?->platform?->value, 'environment' => $bug?->environment, 'build' => $bug?->build,
            'steps' => $bug?->steps, 'expected' => $bug?->expected, 'actual' => $bug?->actual, 'found_on' => $bug?->found_on?->format('Y-m-d'),
            'confirmed' => $w->source !== 'ai' || $bug?->confirmed_at !== null,
            'retests' => $w->retests->map(fn (BugRetest $r) => [
                'date' => $r->retested_on->format('Y-m-d'), 'result' => $r->result->value, 'build' => $r->build, 'note' => $r->note, 'agent' => $r->agent,
            ])->all(),
        ];
    }
}
