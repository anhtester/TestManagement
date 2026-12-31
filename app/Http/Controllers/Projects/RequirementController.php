<?php

namespace App\Http\Controllers\Projects;

use App\Enums\Platform;
use App\Enums\RequirementStatus;
use App\Export\AssetExporter;
use App\Http\Controllers\Controller;
use App\Ingest\AssetEditor;
use App\Models\Module;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\TestCase;
use App\Models\User;
use App\Models\WorkItem;
use App\Queries\RelatedItems;
use App\Queries\RequirementQuery;
use App\Support\BulkResult;
use App\Support\ListPage;
use App\Support\Preferences;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Xem requirement (docs/PLAN.md mục 4, hạng mục 2). Dữ liệu vào bằng đường nhập; màn này chỉ đọc. */
class RequirementController extends Controller
{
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
            // nút Chọn tất cả của thanh sửa hàng loạt: chỉ hỏi khi bấm; request trống để luôn lấy từ trang đầu
            'allKeys' => Inertia::optional(fn () => Requirement::query()->whereKey(RequirementQuery::page(new Request, $project, [...$filters, 'open' => ''], TestCaseController::BULK_MAX)->items())->pluck('req_id')),
            'item' => fn () => $this->item($project, $user, $filters['open']),
            // mọi Story của dự án, để gắn; chỉ gửi cho người sửa được
            'stories' => fn () => $user->canInProject($project, 'requirement.edit') ? $this->stories($project) : null,
        ]);
    }

    /**
     * Gợi ý REQ ID cho form test case và các ô lọc, chỉ tải khi mở form hay mở ô: dự án vài nghìn requirement mà gửi kèm mỗi lần
     * mở trang thì trang nặng thêm nửa MB. linked: chỉ requirement đã gắn test case.
     */
    public function options(Request $request, Project $project): JsonResponse
    {
        $this->authorize('viewRequirements', $project);

        return response()->json(['data' => Requirement::query()->where('project_id', $project->id)
            ->when($request->boolean('linked'), fn ($q) => $q->has('testCases'))
            ->orderByRaw('length(req_id)')->orderBy('req_id')->toBase()->get(['req_id as key', 'title'])]);
    }

    /**
     * Sửa hàng loạt requirement đã tích (đợt 4): trạng thái, Story, xoá. Trạng thái và xoá ghi thành một lô qua cổng nhập
     * nên hoàn tác được cả lô; Story là liên kết quản lý, đổi từng mục có phiên bản như khi chọn ở chi tiết.
     */
    public function bulk(Request $request, Project $project, AssetEditor $editor): RedirectResponse
    {
        $this->authorize('viewRequirements', $project);
        $data = $request->validate([
            'keys' => ['required', 'array', 'min:1', 'max:'.TestCaseController::BULK_MAX],
            'keys.*' => ['string', 'max:60'],
            'action' => ['required', Rule::in(['status', 'story', 'delete'])],
        ]);
        $action = $data['action'];
        $this->authorize($action === 'delete' ? 'deleteRequirements' : 'editRequirements', $project);
        $value = $request->validate(['value' => match ($action) {
            'status' => ['required', Rule::enum(RequirementStatus::class)],
            'story' => ['nullable', 'integer', Rule::exists('work_items', 'id')->where('project_id', $project->id)->where('type', 'story')->whereNull('deleted_at')],
            default => ['nullable'],
        }])['value'] ?? null;
        $rows = Requirement::query()->where('project_id', $project->id)->whereIn('req_id', array_unique($data['keys']))->get();

        if ($rows->isEmpty()) {
            throw ValidationException::withMessages(['keys' => __('assets.not_found')]);
        }

        if ($action === 'story') {
            $changed = 0;
            DB::transaction(function () use ($rows, $value, $request, &$changed): void {
                foreach ($rows as $r) {
                    $story = $value === null ? null : (int) $value;

                    if ($r->story_id !== $story) {
                        $r->applyVersioned(['story_id' => $story], 'web', $request->user());
                        $changed++;
                    }
                }
            });
            Inertia::flash('toast', ['type' => 'success', 'message' => __('assets.bulk.done', ['updated' => $changed, 'unchanged' => $rows->count() - $changed])]);

            return back();
        }

        $keys = array_values(array_map(strval(...), $rows->pluck('req_id')->all()));
        $done = $action === 'delete'
            ? $editor->trashMany($project, $request->user(), $keys)
            : $editor->updateMany($project, $request->user(), 'requirement', array_map(fn (string $k): array => ['req_id' => $k, 'status' => $value], $keys));
        BulkResult::flash($project, $done, $action === 'delete');

        return back();
    }

    /**
     * Gắn requirement vào User Story, hoặc gỡ ra. Là trường quản lý nên sửa được trên web; tạo phiên bản mới nguồn web.
     * Lần nhập sau có ghi Story cho requirement này thì theo file.
     */
    public function story(Request $request, Project $project, string $reqId): RedirectResponse
    {
        $this->authorize('editRequirements', $project);
        $requirement = Requirement::query()->where('project_id', $project->id)->where('req_id', $reqId)->firstOrFail();
        $data = $request->validate([
            'story_id' => ['present', 'nullable', 'integer', Rule::exists('work_items', 'id')->where('project_id', $project->id)->where('type', 'story')->whereNull('deleted_at')],
        ]);

        $requirement->applyVersioned(['story_id' => $data['story_id'] === null ? null : (int) $data['story_id']], 'web', $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('assets.story_saved', ['key' => $requirement->req_id])]);

        return back();
    }

    /** @return array<int, array<string, mixed>> */
    private function stories(Project $project): array
    {
        return WorkItem::query()->where('project_id', $project->id)->where('type', 'story')
            ->orderByRaw('length(external_code)')->orderBy('external_code')->get(['id', 'external_code', 'title', 'number'])
            ->map(fn (WorkItem $s) => ['id' => $s->id, 'code' => $s->external_code ?? "{$project->code}-{$s->number}", 'title' => $s->title])->all();
    }

    /** Xuất đúng những mục đang lọc ra Markdown, Excel hoặc CSV */
    public function export(Request $request, Project $project): HttpResponse
    {
        $this->authorize('viewRequirements', $project);
        $format = $request->validate(['format' => ['required', Rule::in(AssetExporter::FORMATS)]])['format'];
        set_time_limit(120);

        return (new AssetExporter($project))->requirements([...$this->filters($request), 'open' => ''], $format);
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
                    ...($orphans > 0 ? [['key' => RequirementQuery::NO_STORY, 'code' => null, 'name' => null, 'count' => $orphans]] : []),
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
        $query = RequirementQuery::filtered($project, ['module' => $filters['module'], 'group' => $filters['group']])
            ->where('requirements.status', '!=', RequirementStatus::Deprecated);

        return ['total' => (clone $query)->count(), 'covered' => $query->whereHas('testCases', RequirementQuery::inUse(...))->count()];
    }

    /**
     * @param  array<string, string>  $filters
     * @return array<string, mixed>
     */
    private function items(Request $request, Project $project, array $filters): array
    {
        $page = ListPage::clamp($request, fn () => RequirementQuery::page($request, $project, $filters, Preferences::perPage($request), sortable: true));
        $rows = Requirement::query()->whereIn('id', $page->items())
            ->withCount(['testCases' => RequirementQuery::inUse(...)])->get()->keyBy('id');

        return RequirementQuery::present($page, fn (int $id) => [
            'id' => $id,
            'key' => $rows[$id]->req_id,
            'title' => $rows[$id]->title,
            'status' => $rows[$id]->status->value,
            'platforms' => $rows[$id]->platforms ?? [],
            'test_cases' => $rows[$id]->test_cases_count,
        ]);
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
            'extra' => $r->extra ?: null,
            'source_file' => $r->source_file,
            'updated_at' => $r->updated_at?->toIso8601String(),
            'module' => ['prefix' => $r->module->prefix, 'name' => $r->module->name],
            'story' => $r->story ? ['id' => $r->story->id, 'code' => $r->story->external_code, 'title' => $r->story->title] : null,
            'related' => (new RelatedItems($project, $user))->requirement($r),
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
