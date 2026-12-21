<?php

namespace App\Http\Controllers\Projects;

use App\Enums\Automation;
use App\Enums\Platform;
use App\Enums\Priority;
use App\Enums\ReviewStatus;
use App\Enums\RiskLevel;
use App\Models\Module;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\TestCase;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Xem test case đủ 13 cột (docs/PLAN.md mục 4, hạng mục 3). Dữ liệu vào bằng đường nhập; màn này chỉ đọc. */
class TestCaseController extends AssetController
{
    private const ROUNDS = ['V1', 'V2', 'V3', 'V4'];

    /** Các bộ lọc so thẳng với một cột */
    private const COLUMNS = ['platform' => 'platform', 'priority' => 'priority', 'risk' => 'risk_level', 'automation' => 'automation', 'round' => 'round', 'review' => 'review_status'];

    public function index(Request $request, Project $project): Response
    {
        $this->authorize('viewTestCases', $project);
        $filters = $this->filters($request);
        $user = $request->user();

        return Inertia::render('projects/test-cases', [
            'project' => ProjectController::projectProps($project),
            'can' => ProjectController::abilities($user, $project),
            'filters' => $filters,
            'tree' => fn () => $this->tree($project),
            'tags' => fn () => $this->tags($project),
            'items' => fn () => $this->items($request, $project, $filters),
            'item' => fn () => $this->item($project, $user, $filters['open']),
        ]);
    }

    /** @return array<string, string> */
    private function filters(Request $request): array
    {
        $data = $request->validate([
            'module' => ['nullable', 'string', 'max:30'],
            'group' => ['nullable', 'string', 'max:300'],
            'platform' => ['nullable', Rule::enum(Platform::class)],
            'priority' => ['nullable', Rule::enum(Priority::class)],
            'risk' => ['nullable', Rule::enum(RiskLevel::class)],
            'automation' => ['nullable', Rule::enum(Automation::class)],
            'round' => ['nullable', Rule::in(self::ROUNDS)],
            'review' => ['nullable', Rule::enum(ReviewStatus::class)],
            'tag' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', Rule::in(['active', 'deprecated'])],
            'q' => ['nullable', 'string', 'max:100'],
            'open' => ['nullable', 'string', 'max:60'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ]);

        return array_map(fn (string $key) => (string) ($data[$key] ?? ''), array_combine(
            $keys = ['module', 'group', 'platform', 'priority', 'risk', 'automation', 'round', 'review', 'tag', 'state', 'q', 'open'], $keys,
        ));
    }

    /**
     * Module → nhóm ("Nhóm A — …"), theo thứ tự xuất hiện trong file. Các nền tảng của một module có thể trùng tên nhóm
     * ("Smoke"): gộp làm một, lọc thêm nền tảng khi cần tách.
     *
     * @return array<int, array<string, mixed>>
     */
    private function tree(Project $project): array
    {
        $groups = TestCase::query()->where('project_id', $project->id)->toBase()
            ->selectRaw('module_id, group_code, group_name, count(*) as total, min(tc_id) as first_id')
            ->groupBy('module_id', 'group_code', 'group_name')->orderByRaw('length(min(tc_id))')->orderBy('first_id')->get()->groupBy('module_id');

        return $project->modules()->get()->map(fn (Module $m) => [
            'prefix' => $m->prefix,
            'name' => $m->name,
            'count' => (int) $groups->get($m->id, collect())->sum('total'),
            'groups' => $groups->get($m->id, collect())->map(fn ($g) => [
                'key' => $g->group_code.'|'.$g->group_name,
                'code' => $g->group_code,
                'name' => $g->group_name,
                'count' => (int) $g->total,
            ])->values()->all(),
        ])->values()->all();
    }

    /** @return array<int, string> */
    private function tags(Project $project): array
    {
        return TestCase::query()->where('project_id', $project->id)->whereNotNull('tags')->toBase()->distinct()->pluck('tags')
            ->flatMap(fn ($json) => (array) json_decode((string) $json, true))
            ->filter(fn ($tag) => is_string($tag) && $tag !== '')
            ->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
    }

    /**
     * @param  array<string, string>  $filters
     * @return array<string, mixed>
     */
    private function items(Request $request, Project $project, array $filters): array
    {
        $page = $this->pageOfIds(
            $request, $this->filtered($project, $filters), 'tc_id', ['scenario', 'req_ids', 'group_name', 'tags'], $filters['q'], $filters['open'],
        );
        $rows = TestCase::query()->whereIn('id', $page->items())
            ->get(['id', 'tc_id', 'scenario', 'platform', 'priority', 'automation', 'tags', 'review_status', 'is_deprecated'])->keyBy('id');

        return $this->present($page, fn (int $id) => [
            'id' => $id,
            'key' => $rows[$id]->tc_id,
            'title' => $rows[$id]->scenario,
            'platform' => $rows[$id]->platform->value,
            'priority' => $rows[$id]->priority?->value,
            'automation' => $rows[$id]->automation?->value,
            'tags' => $rows[$id]->tags ?? [],
            'review_status' => $rows[$id]->review_status->value,
            'deprecated' => $rows[$id]->is_deprecated,
        ]);
    }

    /**
     * @param  array<string, string>  $filters
     * @return Builder<TestCase>
     */
    private function filtered(Project $project, array $filters): Builder
    {
        $query = TestCase::query()->where('test_cases.project_id', $project->id);

        if ($filters['module'] !== '') {
            $query->whereIn('test_cases.module_id', $project->modules()->reorder()->where('prefix', $filters['module'])->select('id'));
        }

        if ($filters['group'] !== '') {
            [$code, $name] = array_pad(explode('|', $filters['group'], 2), 2, '');
            $query->where('test_cases.group_code', $code === '' ? null : $code)->where('test_cases.group_name', $name === '' ? null : $name);
        }

        foreach (self::COLUMNS as $filter => $column) {
            if ($filters[$filter] !== '') {
                $query->where("test_cases.{$column}", $filters[$filter]);
            }
        }

        if ($filters['tag'] !== '') {
            $query->whereJsonContains('test_cases.tags', $filters['tag']);
        }

        if ($filters['state'] !== '') {
            $query->where('test_cases.is_deprecated', $filters['state'] === 'deprecated');
        }

        return $query;
    }

    /** @return array<string, mixed>|null */
    private function item(Project $project, User $user, string $key): ?array
    {
        $t = $key === '' ? null : TestCase::query()->where('project_id', $project->id)->where('tc_id', $key)
            ->with(['module', 'requirements.story'])->first();

        if ($t === null) {
            return null;
        }

        $seesRequirements = $user->can('viewRequirements', $project);
        $linked = $t->requirements->keyBy('req_id');

        return [
            'id' => $t->id,
            'key' => $t->tc_id,
            'title' => $t->scenario,
            'platform' => $t->platform->value,
            'pre_condition' => $t->pre_condition,
            'steps' => $t->steps,
            'test_data' => $t->test_data,
            'expected_result' => $t->expected_result,
            'priority' => $t->priority?->value,
            'risk_level' => $t->risk_level?->value,
            'automation' => $t->automation?->value,
            'auto_type' => $t->auto_type,
            'round' => $t->round,
            'tags' => $t->tags ?? [],
            'review_status' => $t->review_status->value,
            'deprecated' => $t->is_deprecated,
            'version' => $t->version,
            'source_file' => $t->source_file,
            'updated_at' => $t->updated_at?->toIso8601String(),
            'module' => ['prefix' => $t->module->prefix, 'name' => $t->module->name],
            'group' => $t->group_code || $t->group_name ? ['code' => $t->group_code, 'name' => $t->group_name] : null,
            // REQ ID ghi trong test case là một phần nội dung nên luôn hiện; tên và link thì cần quyền xem requirement
            'requirements' => collect($t->req_ids ?? [])->merge($linked->keys())->unique()->values()->map(function (string $id) use ($linked, $seesRequirements) {
                $r = $linked->get($id);

                return [
                    'key' => $id,
                    'title' => $seesRequirements ? $r?->title : null,
                    'known' => $r !== null,
                    'link' => $seesRequirements && $r !== null,
                ];
            })->all(),
            'stories' => $seesRequirements
                ? $t->requirements->map(fn (Requirement $r) => $r->story)->filter()->unique('id')
                    ->map(fn ($s) => ['id' => $s->id, 'code' => $s->external_code, 'title' => $s->title])->values()->all()
                : [],
        ];
    }
}
