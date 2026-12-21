<?php

namespace App\Http\Controllers\Projects;

use App\Enums\Platform;
use App\Enums\RequirementStatus;
use App\Models\Module;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\TestCase;
use App\Models\User;
use App\Models\WorkItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Xem requirement (docs/PLAN.md mục 4, hạng mục 2). Dữ liệu vào bằng đường nhập; màn này chỉ đọc. */
class RequirementController extends AssetController
{
    /** Giá trị "không có Story" của bộ lọc Story */
    private const NO_STORY = 'none';

    public function index(Request $request, Project $project): Response
    {
        $this->authorize('viewRequirements', $project);
        $filters = $this->filters($request);
        $user = $request->user();

        return Inertia::render('projects/requirements', [
            'project' => ProjectController::projectProps($project),
            'can' => ProjectController::abilities($user, $project),
            'filters' => $filters,
            'tree' => fn () => $this->tree($project),
            'coverage' => fn () => $this->coverage($project, $filters),
            'items' => fn () => $this->items($request, $project, $filters),
            'item' => fn () => $this->item($project, $user, $filters['open']),
        ]);
    }

    /** @return array<string, string> */
    private function filters(Request $request): array
    {
        $data = $request->validate([
            'module' => ['nullable', 'string', 'max:30'],
            'group' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::enum(RequirementStatus::class)],
            'platform' => ['nullable', Rule::enum(Platform::class)],
            'covered' => ['nullable', Rule::in(['yes', 'no'])],
            'q' => ['nullable', 'string', 'max:100'],
            'open' => ['nullable', 'string', 'max:60'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ]);

        return array_map(fn (string $key) => (string) ($data[$key] ?? ''), array_combine(
            $keys = ['module', 'group', 'status', 'platform', 'covered', 'q', 'open'], $keys,
        ));
    }

    /**
     * Module → User Story, kèm số requirement.
     *
     * @return array<int, array<string, mixed>>
     */
    private function tree(Project $project): array
    {
        $counts = Requirement::query()->where('project_id', $project->id)->toBase()
            ->selectRaw('module_id, story_id, count(*) as total')->groupBy('module_id', 'story_id')->get()->groupBy('module_id');
        $stories = WorkItem::query()->where('project_id', $project->id)->where('type', 'story')
            ->orderByRaw('length(external_code)')->orderBy('external_code')->get(['id', 'external_code', 'title', 'number'])->keyBy('id');

        return $project->modules()->get()->map(function (Module $m) use ($counts, $stories, $project) {
            $rows = $counts->get($m->id, collect())->keyBy(fn ($r) => (int) $r->story_id);
            // Story đang ở thùng rác không có trong $stories: requirement của nó tính vào "Chưa gắn Story"
            $known = $stories->only($rows->keys()->all());
            $orphans = (int) $rows->except($known->pluck('id')->all())->sum('total');

            return [
                'prefix' => $m->prefix,
                'name' => $m->name,
                'count' => (int) $rows->sum('total'),
                'groups' => [
                    ...$known->map(fn (WorkItem $s) => [
                        'key' => (string) $s->id,
                        'code' => $s->external_code ?? "{$project->code}-{$s->number}",
                        'name' => $s->title,
                        'count' => (int) $rows[$s->id]->total,
                    ])->values()->all(),
                    ...($orphans > 0 ? [['key' => self::NO_STORY, 'code' => null, 'name' => null, 'count' => $orphans]] : []),
                ],
            ];
        })->values()->all();
    }

    /**
     * Độ phủ của module đang chọn: bao nhiêu requirement còn hiệu lực đã có test case đang dùng.
     *
     * @param  array<string, string>  $filters
     * @return array{total: int, covered: int}
     */
    private function coverage(Project $project, array $filters): array
    {
        $query = $this->filtered($project, ['module' => $filters['module'], 'group' => $filters['group']])
            ->where('requirements.status', '!=', RequirementStatus::Deprecated);

        return ['total' => (clone $query)->count(), 'covered' => $query->whereHas('testCases', $this->inUse(...))->count()];
    }

    /**
     * @param  array<string, string>  $filters
     * @return array<string, mixed>
     */
    private function items(Request $request, Project $project, array $filters): array
    {
        $page = $this->pageOfIds($request, $this->filtered($project, $filters), 'req_id', ['title'], $filters['q'], $filters['open']);
        $rows = Requirement::query()->whereIn('id', $page->items())
            ->withCount(['testCases' => $this->inUse(...)])->get()->keyBy('id');

        return $this->present($page, fn (int $id) => [
            'id' => $id,
            'key' => $rows[$id]->req_id,
            'title' => $rows[$id]->title,
            'status' => $rows[$id]->status->value,
            'platforms' => $rows[$id]->platforms ?? [],
            'test_cases' => $rows[$id]->test_cases_count,
        ]);
    }

    /**
     * @param  array<string, string>  $filters
     * @return Builder<Requirement>
     */
    private function filtered(Project $project, array $filters): Builder
    {
        $f = fn (string $key) => $filters[$key] ?? '';

        return Requirement::query()->where('requirements.project_id', $project->id)
            ->when($f('module') !== '', fn ($q) => $q->whereIn('requirements.module_id', $project->modules()->reorder()->where('prefix', $f('module'))->select('id')))
            ->when($f('group') === self::NO_STORY, fn ($q) => $q->whereDoesntHave('story'))
            ->when(ctype_digit($f('group')), fn ($q) => $q->where('requirements.story_id', (int) $f('group')))
            ->when($f('status') !== '', fn ($q) => $q->where('requirements.status', $f('status')))
            ->when($f('platform') !== '', fn ($q) => $q->whereJsonContains('requirements.platforms', $f('platform')))
            ->when($f('covered') === 'yes', fn ($q) => $q->whereHas('testCases', $this->inUse(...)))
            ->when($f('covered') === 'no', fn ($q) => $q->whereDoesntHave('testCases', $this->inUse(...)));
    }

    /**
     * Test case Deprecated không tính là phủ.
     *
     * @param  Builder<TestCase>  $query
     */
    private function inUse(Builder $query): void
    {
        $query->where('test_cases.is_deprecated', false);
    }

    /** @return array<string, mixed>|null */
    private function item(Project $project, User $user, string $key): ?array
    {
        $r = $key === '' ? null : Requirement::query()->where('project_id', $project->id)->where('req_id', $key)
            ->with(['module', 'story'])->first();

        if ($r === null) {
            return null;
        }

        $cases = $user->can('viewTestCases', $project)
            ? $r->testCases()->orderByRaw('length(tc_id)')->orderBy('tc_id')->get(['test_cases.id', 'tc_id', 'scenario', 'priority', 'platform', 'is_deprecated'])
            : null;

        return [
            'id' => $r->id,
            'key' => $r->req_id,
            'title' => $r->title,
            'description' => $r->description,
            'acceptance_criteria' => $r->acceptance_criteria,
            'status' => $r->status->value,
            'status_note' => $r->status_note,
            'source' => $r->source,
            'platforms' => $r->platforms ?? [],
            'version' => $r->version,
            'source_file' => $r->source_file,
            'updated_at' => $r->updated_at?->toIso8601String(),
            'module' => ['prefix' => $r->module->prefix, 'name' => $r->module->name],
            'story' => $r->story ? ['id' => $r->story->id, 'code' => $r->story->external_code, 'title' => $r->story->title] : null,
            'test_cases' => $cases?->map(fn (TestCase $t) => [
                'key' => $t->tc_id,
                'title' => $t->scenario,
                'priority' => $t->priority?->value,
                'platform' => $t->platform->value,
                'deprecated' => $t->is_deprecated,
            ])->values()->all(),
        ];
    }
}
