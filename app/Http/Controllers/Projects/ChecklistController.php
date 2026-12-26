<?php

namespace App\Http\Controllers\Projects;

use App\Enums\Platform;
use App\Enums\TestOutcome;
use App\Export\ChecklistMarkdown;
use App\Models\Checklist;
use App\Models\ChecklistItem;
use App\Models\ChecklistRun;
use App\Models\Milestone;
use App\Models\Project;
use App\Planning\ChecklistService;
use App\Queries\ProgressQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Checklist rà nhanh: danh sách, tạo từ test case, tick từng mục, ký nhận (docs/PLAN.md mục 4, hạng mục 5). */
class ChecklistController extends PlanController
{
    public function __construct(private ChecklistService $service) {}

    public function index(Request $request, Project $project): Response
    {
        $this->authorize('viewRuns', $project);
        $checklists = Checklist::query()->where('project_id', $project->id)->with(['items', 'module', 'creator'])->latest('id')->limit(200)->get();
        $states = $this->service->states($project, $checklists);

        return Inertia::render('projects/plans/checklists', [
            ...$this->shared($request, $project),
            'checklists' => $checklists->map(fn (Checklist $c) => [...$this->props($c), 'stats' => $this->stats($c->items, $states)]),
        ]);
    }

    public function create(Request $request, Project $project): Response
    {
        $this->authorize('managePlans', $project);

        return Inertia::render('projects/plans/checklist-new', [...$this->shared($request, $project), 'tags' => self::tags($project), 'max' => ChecklistService::MAX_ITEMS]);
    }

    public function store(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('managePlans', $project);
        $data = $request->validate([
            'type' => ['required', Rule::in(Checklist::TYPES)],
            'platform' => ['required', Rule::enum(Platform::class)],
            'module_id' => ['nullable', 'integer', Rule::exists('modules', 'id')->where('project_id', $project->id)->whereNull('deleted_at')],
            'title' => ['required', 'string', 'max:500'],
            'scope' => ['nullable', 'string', 'max:5000'],
            'test_cases' => ['present', 'array', 'max:'.ChecklistService::MAX_ITEMS], 'test_cases.*' => ['integer'],
            'lines' => ['nullable', 'string', 'max:20000'],
        ]);
        $this->checkText($request, array_intersect_key($data, array_flip(['title', 'scope', 'lines'])));
        $checklist = $this->service->create($project, $request->user(), $data, array_values(array_map(intval(...), $data['test_cases'])), preg_split('/\R/u', $data['lines'] ?? '') ?: []);
        $this->toast('checklists.toast.created', ['code' => $checklist->code]);

        return redirect("/projects/{$project->code}/plans/checklists/{$checklist->id}");
    }

    /** checklist_*.md đúng mẫu repo skills; nhập lại không đổi gì */
    public function export(Request $request, Project $project, int $checklist): HttpResponse
    {
        $this->authorize('viewRuns', $project);
        $c = $this->find($project, $checklist)->load(['items', 'module']);
        activity('checklist')->causedBy($request->user())->performedOn($c)->event('exported')->withProperties(['format' => 'md'])->log('exported');

        return response(ChecklistMarkdown::render($c), 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8', 'Cache-Control' => 'no-store',
            'Content-Disposition' => 'attachment; filename="'.basename(ChecklistMarkdown::path($project, $c)).'"',
        ]);
    }

    public function show(Request $request, Project $project, int $checklist): Response
    {
        $this->authorize('viewRuns', $project);
        $c = $this->find($project, $checklist)->load(['items', 'module', 'creator']);
        $runs = $c->runs()->with(['creator', 'results.executor'])->orderByDesc('started_at')->orderByDesc('id')->limit(30)->get();
        $wanted = (int) ($request->validate(['run' => ['nullable', 'integer']])['run'] ?? 0);
        $open = $runs->firstWhere('id', $wanted) ?? $runs->firstWhere('status', 'open');
        $names = Milestone::withTrashed()->whereIn('id', $runs->pluck('milestone_id')->filter())->get()
            // mốc ở thùng rác: còn tên, không còn trang để mở
            ->mapWithKeys(fn (Milestone $m) => [$m->id => ['name' => $m->name, 'slug' => $m->trashed() ? null : $m->slug]]);

        return Inertia::render('projects/plans/checklist', [
            ...$this->shared($request, $project),
            'checklist' => [...$this->props($c), 'scope' => $c->scope, 'source_file' => $c->source_file],
            'items' => $c->items->map(fn (ChecklistItem $i) => [
                ...$i->only(['id', 'no', 'group_name', 'title', 'expected', 'priority', 'module_prefix', 'req_ids', 'tc_ids']), 'key' => sprintf('%s-%02d', $c->code, $i->no),
            ]),
            'states' => (object) $this->service->states($project, [$c]),
            'run' => $open === null ? null : [
                ...$this->runProps($open, $c, $names), 'results' => (object) $open->results->mapWithKeys(fn ($r) => [$r->checklist_item_id => ['result' => $r->result->value, 'note' => $r->note, 'by' => $r->executor?->name]])->all(),
            ],
            'runs' => $runs->map(fn (ChecklistRun $r) => $this->runProps($r, $c, $names)),
            'milestones' => self::openMilestones($project),
        ]);
    }

    public function start(Request $request, Project $project, int $checklist): RedirectResponse
    {
        $this->authorize('manageRuns', $project);
        $c = $this->find($project, $checklist);
        $data = $request->validate([
            'environment' => ['nullable', 'string', 'max:500'], 'build' => ['nullable', 'string', 'max:255'],
            'milestone_id' => ['nullable', 'integer', Rule::exists('milestones', 'id')->where('project_id', $project->id)->whereNull('deleted_at')],
        ]);
        $this->checkText($request, $data);
        $run = DB::transaction(function () use ($c, $request, $data): ChecklistRun {
            // hai người bấm cùng lúc: người sau chờ rồi thấy lần rà đang mở
            Checklist::query()->whereKey($c->id)->lockForUpdate()->value('id');
            abort_if($c->runs()->where('status', 'open')->exists(), 409, __('checklists.error.already_open'));

            return $this->service->start($c, $request->user(), $data);
        });

        return redirect("/projects/{$project->code}/plans/checklists/{$c->id}?run={$run->id}");
    }

    public function record(Request $request, Project $project, int $checklist, int $run): RedirectResponse
    {
        $this->authorize('manageRuns', $project);
        $c = $this->find($project, $checklist);
        $data = $request->validate([
            'item' => ['required', 'integer'], 'result' => ['present', 'nullable', Rule::enum(TestOutcome::class)], 'note' => ['nullable', 'string', 'max:5000'],
        ]);
        $this->checkText($request, ['note' => $data['note'] ?? null]);
        $this->service->record($c->runs()->findOrFail($run), $c->items()->findOrFail((int) $data['item']), $request->user(),
            $data['result'] === null ? null : TestOutcome::from($data['result']), $data['note'] ?? null);

        return back();
    }

    public function finish(Request $request, Project $project, int $checklist, int $run): RedirectResponse
    {
        $this->authorize('manageRuns', $project);
        $item = $this->find($project, $checklist)->runs()->where('status', 'open')->findOrFail($run);
        $this->service->finish($item, $request->user());
        $this->toast('checklists.toast.finished');

        return back();
    }

    public function destroy(Request $request, Project $project, int $checklist): RedirectResponse
    {
        $this->authorize('managePlans', $project);
        $c = $this->find($project, $checklist);
        $c->moveToTrash($request->user());
        $this->toast('runs.toast.deleted', ['key' => $c->code]);

        return redirect("/projects/{$project->code}/plans/checklists");
    }

    private function find(Project $project, int $id): Checklist
    {
        return Checklist::query()->where('project_id', $project->id)->findOrFail($id);
    }

    /** @return array<string, mixed> */
    private function props(Checklist $c): array
    {
        return [
            ...$c->only(['id', 'code', 'title', 'type', 'source']), 'platform' => $c->platform->value, 'creator' => $c->creator?->name, 'created_at' => $c->created_at?->toIso8601String(),
            'module' => $c->module === null ? null : ['prefix' => $c->module->prefix, 'name' => $c->module->name],
        ];
    }

    /**
     * @param  Collection<int, array{name: string, slug: string|null}>  $milestones
     * @return array<string, mixed>
     */
    private function runProps(ChecklistRun $r, Checklist $c, Collection $milestones): array
    {
        $counts = [...ProgressQuery::EMPTY, ...$r->results->countBy(fn ($x) => $x->result->value)->all()];

        return [
            ...$r->only(['id', 'environment', 'build', 'status', 'external_code']), 'creator' => $r->creator?->name, 'milestone' => $milestones[$r->milestone_id] ?? null,
            'started_at' => $r->started_at?->toIso8601String(), 'finished_at' => $r->finished_at?->toIso8601String(),
            'stats' => [...$counts, 'untested' => $c->items->count() - $r->results->count(), 'total' => $c->items->count()],
        ];
    }

    /**
     * @param  Collection<int, ChecklistItem>  $items
     * @param  array<int, array{result: string, from: string, run: int|null}>  $states
     * @return array<string, int>
     */
    private function stats(Collection $items, array $states): array
    {
        $stats = [...ProgressQuery::EMPTY, 'total' => $items->count()];

        foreach ($items as $item) {
            $stats[$states[$item->id]['result'] ?? 'untested']++;
        }

        return $stats;
    }
}
