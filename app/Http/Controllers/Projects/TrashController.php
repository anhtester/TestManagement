<?php

namespace App\Http\Controllers\Projects;

use App\Enums\WorkItemType;
use App\Http\Controllers\Controller;
use App\Models\AutomationRun;
use App\Models\ChangeRequest;
use App\Models\Checklist;
use App\Models\Milestone;
use App\Models\ModuleNote;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\TestCase;
use App\Models\TestRun;
use App\Models\TestSuite;
use App\Models\User;
use App\Models\WorkItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Thùng rác của project (docs/PLAN.md mục 9.3): mỗi người thấy mục mình xoá; PM và Admin thấy cả project.
 * Phục hồi trong 30 ngày; quá hạn thì lệnh trash:purge xoá vĩnh viễn (chỉ giữ ID).
 */
class TrashController extends Controller
{
    private const TYPES = ['requirement' => Requirement::class, 'test_case' => TestCase::class, 'work_item' => WorkItem::class, 'module_note' => ModuleNote::class, 'test_run' => TestRun::class, 'automation_run' => AutomationRun::class];

    /** Mục của Kế hoạch: mã và tên do model tự nói (Concerns\PlanItem) */
    private const PLAN = ['milestone' => Milestone::class, 'test_suite' => TestSuite::class, 'checklist' => Checklist::class, 'change_request' => ChangeRequest::class];

    public function index(Request $request, Project $project): Response
    {
        $this->authorize('view', $project);
        $user = $request->user();
        $all = $user->can('manageTrash', $project);

        $scope = fn ($query) => $query->inTrash()->where('project_id', $project->id)
            ->when(! $all, fn ($q) => $q->where('deleted_by', $user->id))
            ->with('deletedBy')->latest('deleted_at')->limit(500)->get();

        $items = [
            ...$scope(Requirement::query())->map(fn (Requirement $r) => $this->row('requirement', $r, $r->req_id, $r->title, $user))->all(),
            ...$scope(TestCase::query())->map(fn (TestCase $t) => $this->row('test_case', $t, $t->tc_id, $t->scenario, $user))->all(),
            ...$scope(WorkItem::query())->map(fn (WorkItem $w) => $this->row('work_item', $w, $project->code.'-'.$w->number, $w->title, $user))->all(),
            ...$scope(ModuleNote::query())->map(fn (ModuleNote $n) => $this->row('module_note', $n, $n->code, $n->title, $user))->all(),
            ...$scope(TestRun::query())->map(fn (TestRun $r) => $this->row('test_run', $r, $project->code.'-R'.$r->number, $r->name, $user))->all(),
            ...$scope(AutomationRun::query())->map(fn (AutomationRun $r) => $this->row('automation_run', $r, $project->code.'-A'.$r->number, $r->name, $user))->all(),
        ];

        foreach (self::PLAN as $type => $model) {
            array_push($items, ...$scope($model::query())->map(fn (Milestone|TestSuite|Checklist|ChangeRequest $i) => $this->row($type, $i, $i->key(), $i->displayName(), $user))->all());
        }

        usort($items, fn ($a, $b) => strcmp((string) $b['deleted_at'], (string) $a['deleted_at']));

        return Inertia::render('projects/trash', [
            'project' => ProjectController::projectProps($project),
            'can' => ProjectController::abilities($user, $project),
            'items' => $items,
            'days' => 30,
        ]);
    }

    public function restore(Request $request, Project $project, string $type, int $id): RedirectResponse
    {
        $types = [...self::TYPES, ...self::PLAN];
        abort_unless(isset($types[$type]), 404);
        /** @var Requirement|TestCase|WorkItem|ModuleNote|TestRun|AutomationRun|Milestone|TestSuite|Checklist|ChangeRequest $item */
        $item = $types[$type]::query()->onlyTrashed()->where('project_id', $project->id)->findOrFail($id);

        // kể cả Admin cũng không phục hồi được mục đã xoá vĩnh viễn
        abort_if($item->purged_at !== null, 410);
        $this->authorize('restore', $item);

        // Subtask không đứng một mình: ticket cha còn ở thùng rác thì phục hồi cha trước
        if ($item instanceof WorkItem && $item->type === WorkItemType::Subtask && $item->parent === null) {
            $parent = WorkItem::withTrashed()->find($item->parent_id);
            Inertia::flash('toast', ['type' => 'error', 'message' => __('tickets.error.restore_parent', ['key' => $parent?->key() ?? ''])]);

            return back();
        }

        $item->restoreFromTrash();
        activity('trash')->causedBy($request->user())->performedOn($item)->event('restored')->log('restored');
        Inertia::flash('toast', ['type' => 'success', 'message' => __('projects.restored')]);

        return back();
    }

    /** @return array<string, mixed> */
    private function row(string $type, Requirement|TestCase|WorkItem|ModuleNote|TestRun|AutomationRun|Milestone|TestSuite|Checklist|ChangeRequest $item, string $key, ?string $title, User $user): array
    {
        return [
            'type' => $type,
            'id' => $item->id,
            'key' => $key,
            'title' => $title,
            'deleted_at' => $item->deleted_at?->toIso8601String(),
            'purge_at' => $item->purgeAt()?->toIso8601String(),
            'deleted_by' => $item->deletedBy?->name,
            'can_restore' => $user->can('restore', $item),
        ];
    }
}
