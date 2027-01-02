<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\AutomationResult;
use App\Models\AutomationRun;
use App\Models\ChangeRequest;
use App\Models\Checklist;
use App\Models\Label;
use App\Models\Milestone;
use App\Models\ModuleNote;
use App\Models\Project;
use App\Models\ProjectDocument;
use App\Models\Requirement;
use App\Models\TestCase;
use App\Models\TestResult;
use App\Models\TestRun;
use App\Models\TestSuite;
use App\Models\User;
use App\Models\WorkItem;
use App\Models\WorkItemComment;
use App\Trash\TrashPurger;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Thùng rác của project (docs/PLAN.md mục 9.3): mỗi người thấy mục mình xoá; PM và Admin thấy cả project.
 * Phục hồi trong 30 ngày; quá hạn thì lệnh trash:purge xoá vĩnh viễn (chỉ giữ ID). PM và Admin xoá vĩnh viễn trước hạn được.
 */
class TrashController extends Controller
{
    private const TYPES = ['requirement' => Requirement::class, 'test_case' => TestCase::class, 'work_item' => WorkItem::class, 'module_note' => ModuleNote::class, 'project_document' => ProjectDocument::class, 'test_run' => TestRun::class, 'automation_run' => AutomationRun::class];

    /** Mục của Kế hoạch: mã và tên do model tự nói (Concerns\PlanItem) */
    /** Số mục mỗi lần chọn: trang liệt kê tới 500 mục mỗi loại nên Chọn tất cả có thể vượt 500 */
    private const MANY = 5000;

    private const PLAN = ['milestone' => Milestone::class, 'test_suite' => TestSuite::class, 'checklist' => Checklist::class, 'change_request' => ChangeRequest::class];

    /** Không có mã, không có phiên bản: comment, đính kèm và evidence, nhãn (giữ 30 ngày rồi xoá hẳn) */
    private const EXTRA = ['comment' => WorkItemComment::class, 'attachment' => Attachment::class, 'label' => Label::class];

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
            ...$scope(ProjectDocument::query())->map(fn (ProjectDocument $d) => $this->row('project_document', $d, $d->path, $d->title, $user))->all(),
            ...$scope(TestRun::query())->map(fn (TestRun $r) => $this->row('test_run', $r, $project->code.'-R'.$r->number, $r->name, $user))->all(),
            ...$scope(AutomationRun::query())->map(fn (AutomationRun $r) => $this->row('automation_run', $r, $project->code.'-A'.$r->number, $r->name, $user))->all(),
        ];

        foreach (self::PLAN as $type => $model) {
            array_push($items, ...$scope($model::query())->map(fn (Milestone|TestSuite|Checklist|ChangeRequest $i) => $this->row($type, $i, $i->key(), $i->displayName(), $user))->all());
        }

        array_push($items, ...$this->extras($project, $user, $all));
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
        $this->authorize('view', $project);
        $problem = $this->restoreOne($request->user(), $project, $type, $id);
        Inertia::flash('toast', $problem === null
            ? ['type' => 'success', 'message' => self::text('projects.restored')]
            : ['type' => 'error', 'message' => $problem]);

        return back();
    }

    /** Phục hồi nhiều mục một lần; mục nào không được (thiếu quyền, cha còn ở thùng rác) thì bỏ qua và báo số lượng */
    public function restoreMany(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('view', $project);
        $data = $request->validate(['items' => ['required', 'array', 'min:1', 'max:'.self::MANY], 'items.*.type' => ['required', 'string', 'max:30'], 'items.*.id' => ['required', 'integer']]);
        set_time_limit(300);
        [$done, $problems] = [0, []];

        // cha trước con: ticket trước comment, comment trước đính kèm của nó
        $order = ['work_item' => 0, 'test_run' => 0, 'comment' => 1, 'attachment' => 2];
        /** @var list<array{type: string, id: int}> $items */
        $items = array_values($data['items']);
        usort($items, fn (array $a, array $b) => ($order[$a['type']] ?? 0) <=> ($order[$b['type']] ?? 0));

        // hai lượt: Subtask hay đính kèm đứng trước chỗ chứa nó thì lượt đầu chưa được, lượt sau mới xong
        for ($pass = 1; $pass <= 2 && $items !== []; $pass++) {
            [$left, $problems] = [[], []];

            foreach ($items as $item) {
                try {
                    $problem = $this->restoreOne($request->user(), $project, (string) $item['type'], (int) $item['id']);
                } catch (HttpException|ModelNotFoundException) {
                    $problem = self::text('trash.cannot_restore');
                }

                if ($problem === null) {
                    $done++;
                } else {
                    [$left[], $problems[]] = [$item, $problem];
                }
            }

            $items = $left;
        }

        Inertia::flash('toast', $problems === []
            ? ['type' => 'success', 'message' => self::text('trash.restored_many', ['count' => $done])]
            : ['type' => 'warning', 'message' => self::text('trash.restored_some', ['count' => $done, 'skipped' => count($problems)]).' '.implode(' ', array_unique($problems))]);

        return back();
    }

    /** Xoá vĩnh viễn các mục đã chọn, không chờ 30 ngày. Mục vừa được phục hồi hay đã xoá thì bỏ qua */
    public function purge(Request $request, Project $project, TrashPurger $trash): RedirectResponse
    {
        $this->authorize('purgeTrash', $project);
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:'.self::MANY],
            'items.*.type' => ['required', 'string', Rule::in([...array_keys(TrashPurger::MODELS), ...TrashPurger::EXTRA])],
            'items.*.id' => ['required', 'integer'],
        ]);
        set_time_limit(300);
        $done = 0;

        foreach ($data['items'] as $item) {
            $done += (int) $trash->one($project, (string) $item['type'], (int) $item['id'], $request->user());
        }

        Inertia::flash('toast', ['type' => $done > 0 ? 'success' : 'warning', 'message' => self::text($done > 0 ? 'trash.purged' : 'trash.purged_none', ['count' => $done])]);

        return back();
    }

    /** Dọn sạch thùng rác của dự án */
    public function clear(Request $request, Project $project, TrashPurger $trash): RedirectResponse
    {
        $this->authorize('purgeTrash', $project);
        set_time_limit(300);
        $done = $trash->project($project, $request->user());
        activity('trash')->causedBy($request->user())->performedOn($project)->event('trash_emptied')->withProperties(['count' => $done])->log('trash_emptied');
        Inertia::flash('toast', ['type' => 'success', 'message' => self::text('trash.purged', ['count' => $done])]);

        return back();
    }

    /** Lấy một mục ra khỏi thùng rác; trả về lý do nếu không được */
    private function restoreOne(User $user, Project $project, string $type, int $id): ?string
    {
        if (isset(self::EXTRA[$type])) {
            return $this->restoreExtra($user, $project, $type, $id);
        }

        $types = [...self::TYPES, ...self::PLAN];
        abort_unless(isset($types[$type]), 404);
        /** @var Requirement|TestCase|WorkItem|ModuleNote|ProjectDocument|TestRun|AutomationRun|Milestone|TestSuite|Checklist|ChangeRequest|null $item */
        $item = $types[$type]::query()->onlyTrashed()->where('project_id', $project->id)->find($id);

        // đã ra khỏi thùng rác (Subtask theo ticket cha, người khác vừa phục hồi): coi như xong
        if ($item === null) {
            abort_unless($types[$type]::query()->where('project_id', $project->id)->whereKey($id)->exists(), 404);

            return null;
        }

        // kể cả Admin cũng không phục hồi được mục đã xoá vĩnh viễn
        abort_if($item->purged_at !== null, 410);
        abort_unless($user->can('restore', $item), 403);

        // Subtask không đứng một mình: ticket cha còn ở thùng rác thì phục hồi cha trước
        if ($item instanceof WorkItem && $parent = $item->parentInTrash()) {
            return self::text('tickets.error.restore_parent', ['key' => $parent->key()]);
        }

        $item->restoreFromTrash();
        activity('trash')->causedBy($user)->performedOn($item)->event('restored')->log('restored');

        return null;
    }

    /** Comment, đính kèm, evidence, nhãn: không có mã, phục hồi được khi chỗ chứa nó còn */
    private function restoreExtra(User $user, Project $project, string $type, int $id): ?string
    {
        $query = match ($type) {
            'comment' => WorkItemComment::withTrashed()->whereHas('workItem', fn ($q) => $q->withTrashed()->where('project_id', $project->id)),
            'attachment' => Attachment::withTrashed()->where('project_id', $project->id),
            default => Label::withTrashed()->where('project_id', $project->id),
        };
        $item = $query->findOrFail($id);

        if (! $item->trashed()) {
            return null;
        }
        $allowed = $item->deleted_by === $user->id || $user->canInProject($project, 'trash.restore_any')
            || ($item instanceof WorkItemComment && $user->canInProject($project, 'comment.moderate'));
        abort_unless($allowed, 403);

        $problem = match (true) {
            $item instanceof WorkItemComment => WorkItem::query()->whereKey($item->work_item_id)->exists() ? null : self::text('trash.restore_ticket_first'),
            $item instanceof Attachment => $item->attachable()->exists() ? null : self::text('trash.restore_owner_first'),
            default => Label::named($project->id, (string) $item->name) !== null ? self::text('trash.label_taken', ['name' => $item->name]) : null,
        };

        if ($problem !== null) {
            return $problem;
        }

        $item->forceFill(['deleted_by' => null])->save();
        $item->restore();
        activity('trash')->causedBy($user)->performedOn($project)->event('restored')->withProperties(['type' => $type, 'id' => $id])->log('restored');

        return null;
    }

    /** @return list<array<string, mixed>> */
    private function extras(Project $project, User $user, bool $all): array
    {
        $since = now()->subDays(30);
        $mine = fn ($q) => $q->when(! $all, fn ($w) => $w->where('deleted_by', $user->id))->where('deleted_at', '>=', $since)->latest('deleted_at')->limit(500);
        $row = fn (string $type, $item, string $key, ?string $title, bool $canRestore) => [
            'type' => $type, 'id' => $item->id, 'key' => $key, 'title' => $title,
            'deleted_at' => $item->deleted_at?->toIso8601String(), 'purge_at' => $item->deleted_at?->copy()->addDays(30)->toIso8601String(),
            'deleted_by' => User::query()->whereKey($item->deleted_by)->value('name'), 'can_restore' => $canRestore,
        ];
        $any = $user->canInProject($project, 'trash.restore_any');
        $comments = $mine(WorkItemComment::onlyTrashed()->whereHas('workItem', fn ($q) => $q->withTrashed()->where('project_id', $project->id))->with(['workItem' => fn ($q) => $q->withTrashed()]))->get();
        $attachments = $mine(Attachment::onlyTrashed()->where('project_id', $project->id))->get();

        return array_values([
            ...$comments->map(fn (WorkItemComment $c) => $row('comment', $c, $project->code.'-'.$c->workItem?->number, Str::limit(trim((string) preg_replace('/\s+/u', ' ', (string) $c->body)), 160),
                $c->deleted_by === $user->id || $any || $user->canInProject($project, 'comment.moderate')))->all(),
            ...$attachments->map(fn (Attachment $a) => $row('attachment', $a, $a->original_name, $this->owner($project, $a), $a->deleted_by === $user->id || $any))->all(),
            ...$mine(Label::onlyTrashed()->where('project_id', $project->id))->get()->map(fn (Label $l) => $row('label', $l, $l->name, null, $l->deleted_by === $user->id || $any))->all(),
        ]);
    }

    /** Đính kèm thuộc về đâu: ticket, comment của ticket, hay kết quả trong lần chạy */
    private function owner(Project $project, Attachment $a): ?string
    {
        return match ($a->attachable_type) {
            TestResult::class => ($r = TestResult::query()->with(['run' => fn ($q) => $q->withTrashed(), 'testCase' => fn ($q) => $q->withTrashed()])->find($a->attachable_id)) === null ? null
                : self::text('trash.owner_result', ['run' => $project->code.'-R'.$r->run?->number, 'case' => $r->testCase?->tc_id]),
            AutomationResult::class => ($r = AutomationResult::query()->with(['run' => fn ($q) => $q->withTrashed()])->find($a->attachable_id)) === null ? null
                : self::text('trash.owner_result', ['run' => $project->code.'-A'.$r->run?->number, 'case' => $r->tc_key ?? $r->title]),
            WorkItemComment::class => ($c = WorkItemComment::withTrashed()->with(['workItem' => fn ($q) => $q->withTrashed()])->find($a->attachable_id)) === null ? null
                : self::text('trash.owner_comment', ['key' => $project->code.'-'.$c->workItem?->number]),
            default => ($w = WorkItem::withTrashed()->find($a->attachable_id)) === null ? null : self::text('trash.owner_ticket', ['key' => $w->key()]),
        };
    }

    /** @return array<string, mixed> */
    private function row(string $type, Requirement|TestCase|WorkItem|ModuleNote|ProjectDocument|TestRun|AutomationRun|Milestone|TestSuite|Checklist|ChangeRequest $item, string $key, ?string $title, User $user): array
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

    /** @param  array<string, mixed>  $replace */
    private static function text(string $key, array $replace = []): string
    {
        $text = __($key, $replace);

        return is_string($text) ? $text : $key;
    }
}
