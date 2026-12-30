<?php

namespace App\Http\Controllers\Projects;

use App\Enums\NoteLevel;
use App\Enums\NoteStatus;
use App\Export\AssetExporter;
use App\Http\Controllers\Controller;
use App\Ingest\Payload;
use App\Models\Module;
use App\Models\ModuleNote;
use App\Models\Project;
use App\Models\RequirementChange;
use App\Models\User;
use App\Notifications\NoteAssignedNotification;
use App\Notify\NoticePresenter;
use App\Queries\ChangeQuery;
use App\Queries\NoteQuery;
use App\Support\ListPage;
use App\Support\Preferences;
use App\WorkItems\Mentions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Ba mục đi kèm requirement (docs/PLAN.md mục 4, hạng mục 2): điểm chưa rõ (AMB), rủi ro (RISK), nhật ký thay đổi.
 * Dữ liệu vào bằng đường nhập hoặc API; các màn này chỉ đọc, riêng AMB chọn được người trả lời.
 */
class NoteController extends Controller
{
    public function ambiguities(Request $request, Project $project): Response
    {
        return $this->notes($request, $project, 'ambiguity');
    }

    public function risks(Request $request, Project $project): Response
    {
        return $this->notes($request, $project, 'risk');
    }

    /** Xuất AMB hoặc RISK đang lọc ra Excel, CSV */
    public function export(Request $request, Project $project, string $kind): HttpResponse
    {
        $this->authorize('viewRequirements', $project);
        $format = $request->validate(['format' => ['required', Rule::in(['xlsx', 'csv'])]])['format'];
        $filters = $this->filters($request, [
            'status' => ['nullable', Rule::enum(NoteStatus::class)],
            'level' => ['nullable', Rule::enum(NoteLevel::class)],
            'assignee' => ['nullable', 'string', 'regex:/^(none|me|\d{1,18})$/'],
        ]);

        return (new AssetExporter($project))->notes($kind, $filters, $format);
    }

    /** Nhờ một thành viên trả lời điểm chưa rõ; người đó nhận thông báo */
    public function assign(Request $request, Project $project, string $code): RedirectResponse
    {
        $this->authorize('editRequirements', $project);
        $note = ModuleNote::query()->where('project_id', $project->id)->where('kind', 'ambiguity')->where('code', $code)->firstOrFail();
        $id = $request->validate(['assignee_id' => ['nullable', 'integer', Rule::in(Mentions::members($project)->pluck('id')->all())]])['assignee_id'] ?? null;

        if ($note->assignee_id === ($id === null ? null : (int) $id)) {
            return back();
        }

        $note->forceFill(['assignee_id' => $id])->save();
        $user = User::query()->whereKey($id)->first();

        if ($user !== null && $user->id !== $request->user()->id && $user->wantsNotification('note_assigned')) {
            $user->notify(new NoteAssignedNotification($note, $request->user()));
        }

        return back();
    }

    public function changes(Request $request, Project $project): Response
    {
        $this->authorize('viewRequirements', $project);
        $filters = $this->filters($request, []);
        $page = ListPage::clamp($request, fn () => ChangeQuery::page($request, $project, $filters, Preferences::perPage($request)));

        return Inertia::render('projects/changes', [
            'project' => ProjectController::projectProps($project),
            'can' => ProjectController::abilities($request->user(), $project),
            'filters' => $filters,
            'modules' => $project->modules()->whereIn('id', RequirementChange::query()->where('project_id', $project->id)->select('module_id'))
                ->get()->map(fn (Module $m) => ['prefix' => $m->prefix, 'name' => $m->name]),
            'items' => $page->through(fn (RequirementChange $c) => ['id' => $c->id, 'module_name' => $c->module->name, 'project' => $project->code, 'recorded_at' => $c->created_at?->toIso8601String(), ...Payload::change($c)]),
        ]);
    }

    private function notes(Request $request, Project $project, string $kind): Response
    {
        $this->authorize('viewRequirements', $project);
        $filters = $this->filters($request, [
            'status' => ['nullable', Rule::enum(NoteStatus::class)],
            'level' => ['nullable', Rule::enum(NoteLevel::class)],
            'assignee' => ['nullable', 'string', 'regex:/^(none|me|\d{1,18})$/'],
            'open' => ['nullable', 'string', 'max:60'],
        ]);

        return Inertia::render('projects/notes', [
            'project' => ProjectController::projectProps($project),
            'can' => ProjectController::abilities($request->user(), $project),
            'kind' => $kind,
            'filters' => $filters,
            // chưa giao ai trả lời thì danh sách không hiện cột đó
            'usesAssignee' => fn () => ModuleNote::query()->where('project_id', $project->id)->where('kind', $kind)->whereNotNull('assignee_id')->exists(),
            'members' => fn () => $kind === 'risk' ? [] : Mentions::options($project),
            'tree' => fn () => $this->tree($project, $kind),
            // số AMB còn chờ trả lời trong module đang chọn
            'waiting' => fn () => $kind === 'risk' ? 0 : NoteQuery::filtered($project, $kind, ['module' => $filters['module'], 'status' => NoteStatus::Open->value])->count(),
            'items' => fn () => $this->items($request, $project, $kind, $filters),
            'item' => fn () => $this->item($project, $kind, $filters['open']),
        ]);
    }

    /**
     * @param  array<string, mixed>  $rules
     * @return array<string, string>
     */
    private function filters(Request $request, array $rules): array
    {
        $rules = ['module' => ['nullable', 'string', 'max:30'], 'q' => ['nullable', 'string', 'max:100'], ...$rules];
        $data = $request->validate([...$rules, 'page' => ['nullable', 'integer', 'min:1', 'max:100000']]);

        // group: các màn danh sách dùng chung bộ lọc này, AMB và RISK không chia nhóm
        return ['group' => '', ...array_map(fn (string $key) => (string) ($data[$key] ?? ''), array_combine(array_keys($rules), array_keys($rules)))];
    }

    /** @return array<int, array<string, mixed>> */
    private function tree(Project $project, string $kind): array
    {
        $counts = ModuleNote::query()->where('project_id', $project->id)->where('kind', $kind)->toBase()
            ->selectRaw('module_id, count(*) as total')->groupBy('module_id')->pluck('total', 'module_id');

        return $project->modules()->get()->map(fn (Module $m) => [
            'prefix' => $m->prefix, 'name' => $m->name, 'count' => (int) ($counts[$m->id] ?? 0), 'groups' => [],
        ])->values()->all();
    }

    /**
     * @param  array<string, string>  $filters
     * @return array<string, mixed>
     */
    private function items(Request $request, Project $project, string $kind, array $filters): array
    {
        $page = ListPage::clamp($request, fn () => NoteQuery::page($request, $project, $kind, $filters, Preferences::perPage($request), sortable: true));
        $rows = ModuleNote::query()->whereIn('id', $page->items())->with('assignee')->get()->keyBy('id');

        return NoteQuery::present($page, fn (int $id) => [
            'id' => $id,
            'key' => $rows[$id]->code,
            'title' => $rows[$id]->title,
            'level' => $rows[$id]->level?->value,
            'status' => $rows[$id]->status?->value,
            'assignee' => $rows[$id]->assignee?->only(['id', 'name', 'avatar']),
        ]);
    }

    /** @return array<string, mixed>|null */
    private function item(Project $project, string $kind, string $key): ?array
    {
        $n = $key === '' ? null : ModuleNote::query()->where('project_id', $project->id)->where('kind', $kind)->where('code', $key)->with(['module', 'assignee'])->first();

        if ($n !== null) {
            NoticePresenter::markSeen(request()->user(), 'module_note_id', $n->id);
        }

        return $n === null ? null : [
            ...$n->only(['id', 'title', 'impact', 'level', 'assumption', 'status', 'status_note', 'conclusion', 'description', 'mitigation', 'version', 'source_file']),
            'key' => $n->code,
            'assignee' => $n->assignee?->only(['id', 'name', 'avatar']),
            'updated_at' => $n->updated_at?->toIso8601String(),
            'module' => ['prefix' => $n->module->prefix, 'name' => $n->module->name],
        ];
    }
}
