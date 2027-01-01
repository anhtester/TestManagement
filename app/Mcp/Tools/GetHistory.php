<?php

namespace App\Mcp\Tools;

use App\Ingest\Message;
use App\Models\AuditLog;
use App\Models\ChangeRequest;
use App\Models\Checklist;
use App\Models\Milestone;
use App\Models\ModuleNote;
use App\Models\ProjectDocument;
use App\Models\Requirement;
use App\Models\TestCase;
use App\Models\TestRun;
use App\Models\TestSuite;
use App\Models\User;
use App\Models\WorkItem;
use App\Support\AuditTrail;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/** Lịch sử một mục, như hộp Lịch sử trên web: ai làm gì, trường nào đổi. Không trả IP, trình duyệt, email (docs/PLAN.md mục 9.2). */
#[Name('tm_get_history')]
#[Description('History of one item, newest first: who did what and which fields changed (old -> new), including changes made by agents through batches. Works for requirements, test cases, tickets, runs, AMB / RISK, documents, milestones, suites, checklists, and change requests, also when the item is in the trash.')]
#[IsReadOnly]
class GetHistory extends TmTool
{
    /** Thành viên nào cũng gọi được; quyền xem từng loại kiểm trong run() */
    protected const PERMISSIONS = [];

    private const LIMIT = 50;

    /** loại => [model, cột mã, quyền xem] */
    private const TYPES = [
        'requirement' => [Requirement::class, 'req_id', 'requirement.view'],
        'test_case' => [TestCase::class, 'tc_id', 'test_case.view'],
        'work_item' => [WorkItem::class, null, null],
        'test_run' => [TestRun::class, null, 'test_case.view'],
        'note' => [ModuleNote::class, 'code', 'requirement.view'],
        'document' => [ProjectDocument::class, 'path', 'requirement.view'],
        'milestone' => [Milestone::class, 'slug', 'test_case.view'],
        'suite' => [TestSuite::class, 'name', 'test_case.view'],
        'checklist' => [Checklist::class, 'code', 'test_case.view'],
        'change_request' => [ChangeRequest::class, 'code', 'requirement.view'],
    ];

    public function schema(JsonSchema $schema): array
    {
        return [
            'type' => $schema->string()->enum(array_keys(self::TYPES))->required(),
            'key' => $schema->string()->description('REQ ID, TC ID, ticket key (CRM-12), run key (CRM-R12), AMB / RISK ID, document path, milestone code, suite name, checklist code, or change request code.')->required(),
        ];
    }

    protected function run(Request $request): array
    {
        $data = $request->validate(['type' => ['required', Rule::in(array_keys(self::TYPES))], 'key' => ['required', 'string', 'max:255']]);
        [$model, $column, $permission] = self::TYPES[$data['type']];
        $project = $this->project();

        if ($permission !== null) {
            abort_unless($this->user()->canInProject($project, $permission), 403, Message::get('denied', ['permission' => __('perm.'.$permission)]));
        }

        /** @var Model $item */
        $item = match ($data['type']) {
            'work_item' => WorkItem::withTrashed()->forKey($project, $data['key'])->firstOrFail(),
            'test_run' => TestRun::withTrashed()->forKey($project, $data['key'])->firstOrFail(),
            default => $model::withTrashed()->where('project_id', $project->id)->where($column, $data['key'])->latest('id')->firstOrFail(),
        };
        abort_if($item->getAttribute('purged_at') !== null, 404, Message::get('purged')); // nội dung đã xoá vĩnh viễn

        $logs = AuditLog::query()->with('causer')->where('subject_type', $item::class)->where('subject_id', $item->getKey())
            ->latest('id')->limit(self::LIMIT)->get();
        $changes = AuditTrail::readableChanges($logs);
        $changes = $this->user()->can('viewTestCases', $project) ? $changes : array_map(AuditTrail::withoutCases(...), $changes);

        return [
            'type' => $data['type'], 'key' => $data['key'], 'in_trash' => $item->getAttribute('deleted_at') !== null,
            'events' => $logs->map(fn (AuditLog $l) => [
                'event' => $l->event ?? $l->description, 'by' => $l->causer instanceof User ? $l->causer->name : null,
                'via' => $l->properties['via'] ?? 'web', // web, api, mcp, console
                'changes' => $changes[$l->id], 'at' => $l->created_at?->toIso8601String(),
            ])->all(),
        ];
    }
}
