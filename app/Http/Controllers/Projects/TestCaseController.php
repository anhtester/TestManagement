<?php

namespace App\Http\Controllers\Projects;

use App\Enums\Automation;
use App\Enums\Platform;
use App\Enums\Priority;
use App\Enums\ReviewStatus;
use App\Enums\RiskLevel;
use App\Export\AssetExporter;
use App\Http\Controllers\Controller;
use App\Ingest\AssetEditor;
use App\Models\ChangeRequestCase;
use App\Models\Module;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\TestCase;
use App\Models\TestSuite;
use App\Models\User;
use App\Queries\LatestResults;
use App\Queries\RelatedItems;
use App\Queries\ResultScopes;
use App\Queries\TestCaseQuery;
use App\Support\BulkResult;
use App\Support\ListPage;
use App\Support\Preferences;
use App\Support\Undo;
use App\WorkItems\TicketText;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Test case đủ 13 cột (docs/PLAN.md mục 4, hạng mục 3). Nhập file / API là đường chính; tạo, sửa, Deprecated, xoá trên web
 * đi qua cùng cổng nhập (AssetEditor), mã do server cấp và không bao giờ đổi.
 */
class TestCaseController extends Controller
{
    private const ROUNDS = ['V1', 'V2', 'V3', 'V4'];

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
            'tags' => fn () => self::tags($project),
            // lựa chọn của các bộ lọc theo kết quả và liên kết
            'scopes' => fn () => [
                ...ResultScopes::for($project),
                'suites' => TestSuite::query()->where('project_id', $project->id)->orderBy('name')->get(['id', 'name'])->map(fn (TestSuite $s) => ['value' => (string) $s->id, 'label' => $s->name])->all(),
                'requirements' => $user->can('viewRequirements', $project)
                    ? Requirement::query()->where('project_id', $project->id)->has('testCases')->orderByRaw('length(req_id)')->orderBy('req_id')->pluck('req_id')->all() : [],
            ],
            'items' => fn () => $this->items($request, $project, $filters),
            // đội chỉ test tay: chưa test case nào ghi Automation thì danh sách không hiện cột đó
            'usesAutomation' => fn () => TestCase::query()->where('project_id', $project->id)->whereNotNull('automation')->exists(),
            // hàng nút lọc nhanh theo kết quả gần nhất; người không xem được lần chạy thì không có
            'latest' => fn () => $user->can('viewRuns', $project) ? TestCaseQuery::latest($project, $filters) : null,
            // nút Chọn tất cả của thanh sửa hàng loạt: chỉ hỏi khi bấm; request trống để luôn lấy từ trang đầu
            'allKeys' => Inertia::optional(fn () => TestCase::query()->whereKey(TestCaseQuery::page(new Request, $project, [...$filters, 'open' => ''], self::BULK_MAX)->items())->pluck('tc_id')),
            'item' => fn () => $this->item($project, $user, $filters['open']),
            'canReview' => $user->can('reviewTestCases', $project),
            // gợi ý REQ ID khi tạo, sửa test case
            'requirementOptions' => fn () => self::requirementOptions($project, $user),
        ]);
    }

    public function store(Request $request, Project $project, AssetEditor $editor): RedirectResponse
    {
        $this->authorize('editTestCases', $project);
        $data = $this->form($request, $project, creating: true);
        $module = $project->modules()->where('prefix', $data['module'])->firstOrFail();
        $row = $this->row($data);
        // nhân bản: cột ngoài 13 cột chuẩn không có trên form, chép thẳng từ bản gốc
        $copy = $request->validate(['copy_of' => ['nullable', 'string', 'max:60']])['copy_of'] ?? null;

        if ($copy !== null) {
            $row['extra'] = $this->find($project, $copy)->extra;
        }

        $key = $editor->create($project, $request->user(), $module, 'test_case', $row, $request->boolean('accept_suspects'));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('assets.created', ['key' => $key])]);

        return redirect("/projects/{$project->code}/test-cases?".http_build_query(['module' => $module->prefix, 'open' => $key]));
    }

    public function update(Request $request, Project $project, string $tcId, AssetEditor $editor): RedirectResponse
    {
        $this->authorize('editTestCases', $project);
        $case = $this->find($project, $tcId);
        $result = $editor->update($project, $request->user(), 'test_case', $case->tc_id, $this->row($this->form($request, $project)), $request->boolean('accept_suspects'));
        Inertia::flash('toast', ['type' => 'success', 'message' => __($result === 'unchanged' ? 'assets.unchanged' : 'assets.saved', ['key' => $case->tc_id])]);

        return back();
    }

    /** Gắn / gỡ @Deprecated: cách gỡ test case thông thường, giữ nội dung và lịch sử (hợp đồng repo skills) */
    public function deprecate(Request $request, Project $project, string $tcId, AssetEditor $editor): RedirectResponse
    {
        $this->authorize('editTestCases', $project);
        $case = $this->find($project, $tcId);
        $on = $request->validate(['deprecated' => ['required', 'boolean']])['deprecated'];
        $tags = array_values(array_filter($case->tags ?? [], fn (string $t) => strcasecmp($t, '@Deprecated') !== 0));
        $editor->update($project, $request->user(), 'test_case', $case->tc_id, ['tags' => $on ? [...$tags, '@Deprecated'] : $tags]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __($on ? 'assets.deprecated_on' : 'assets.deprecated_off', ['key' => $case->tc_id])]);

        return back();
    }

    /** Vào thùng rác 30 ngày. Test case đã chạy hoặc có bug thì không xoá được, chỉ Deprecated. */
    public function destroy(Request $request, Project $project, string $tcId, AssetEditor $editor): RedirectResponse
    {
        $this->authorize('deleteTestCases', $project);
        $case = $this->find($project, $tcId);
        $editor->trash($project, $request->user(), $case->tc_id);
        Undo::flash(__('assets.trashed', ['key' => $case->tc_id]), $project, 'test_case', $case->id);

        $list = "/projects/{$project->code}/test-cases";

        return ListPage::back($list, $list.'?'.http_build_query(['module' => $case->module?->prefix]));
    }

    /** Số mục tối đa mỗi lượt sửa hàng loạt */
    public const BULK_MAX = 500;

    /**
     * Sửa hàng loạt các test case đã tích (đợt 4): priority, thêm / bỏ tag, Deprecated, trạng thái duyệt, xoá.
     * Thay đổi nội dung ghi thành một lô qua cổng nhập nên hoàn tác được cả lô; mỗi mục một phiên bản mới.
     */
    public function bulk(Request $request, Project $project, AssetEditor $editor): RedirectResponse
    {
        $this->authorize('viewTestCases', $project);
        $data = $request->validate([
            'keys' => ['required', 'array', 'min:1', 'max:'.self::BULK_MAX],
            'keys.*' => ['string', 'max:60'],
            'action' => ['required', Rule::in(['priority', 'add_tag', 'remove_tag', 'deprecate', 'restore', 'review', 'duplicate', 'delete'])],
            'value' => ['nullable', 'string', 'max:100'],
        ]);
        $action = $data['action'];
        $this->authorize(match ($action) {
            'review' => 'reviewTestCases',
            'delete' => 'deleteTestCases',
            default => 'editTestCases',
        }, $project);
        $value = (string) ($data['value'] ?? '');
        $request->validate(['value' => match ($action) {
            'priority' => ['required', Rule::enum(Priority::class)],
            'review' => ['required', Rule::enum(ReviewStatus::class)],
            default => ['nullable'],
        }]);

        // tag theo đúng luật của ô Tags khi sửa từng test case (câu lỗi nói rõ dạng đúng)
        if (in_array($action, ['add_tag', 'remove_tag'], true)) {
            $rules = ['tags.*' => ['required', 'string', 'max:100', 'regex:/^@[\p{L}\d_-]+$/u']];
            validator(['tags' => [$value]], $rules)->validate();
        }
        $cases = TestCase::query()->where('project_id', $project->id)->whereIn('tc_id', array_unique($data['keys']))->get(['id', 'tc_id', 'tags']);

        if ($cases->isEmpty()) {
            throw ValidationException::withMessages(['keys' => __('assets.not_found')]);
        }

        if ($action === 'review') {
            // trường quản lý, không phải nội dung: đổi thẳng như từng mục, audit log ghi lại
            $changed = 0;
            $user = $request->user();
            DB::transaction(function () use ($cases, $value, $user, &$changed): void {
                foreach (TestCase::query()->whereIn('id', $cases->pluck('id'))->get() as $case) {
                    if ($case->review_status->value !== $value) {
                        $case->review(ReviewStatus::from($value), $user);
                        $changed++;
                    }
                }
            });
            Inertia::flash('toast', ['type' => 'success', 'message' => __('assets.bulk.done', ['updated' => $changed, 'unchanged' => $cases->count() - $changed])]);

            return back();
        }

        if ($action === 'duplicate') {
            BulkResult::flash($project, $editor->duplicateMany($project, $request->user(), TestCase::query()->whereIn('id', $cases->pluck('id'))->with('module')->orderBy('id')->get()), false);

            return back();
        }

        $done = $action === 'delete'
            ? $editor->trashMany($project, $request->user(), array_values(array_map(strval(...), $cases->pluck('tc_id')->all())))
            : $editor->updateMany($project, $request->user(), 'test_case', array_values($cases->map(fn (TestCase $c): array => ['tc_id' => $c->tc_id, ...$this->bulkChange($c, $action, $value)])->all()));
        BulkResult::flash($project, $done, $action === 'delete');

        return back();
    }

    /**
     * Trường đổi của một test case theo thao tác hàng loạt
     *
     * @return array<string, mixed>
     */
    private function bulkChange(TestCase $case, string $action, string $value): array
    {
        $tags = $case->tags ?? [];
        $without = fn (string $tag) => array_values(array_filter($tags, fn (string $t) => strcasecmp($t, $tag) !== 0));

        return match ($action) {
            'priority' => ['priority' => $value],
            'add_tag' => ['tags' => [...$without($value), $value]],
            'remove_tag' => ['tags' => $without($value) ?: null],
            'deprecate' => ['tags' => [...$without('@Deprecated'), '@Deprecated']],
            default => ['tags' => $without('@Deprecated') ?: null], // restore
        };
    }

    /** Đổi trạng thái review. Là trường quản lý, không phải nội dung, nên không tạo phiên bản; audit log ghi lại. */
    public function review(Request $request, Project $project, string $tcId): RedirectResponse
    {
        $this->authorize('reviewTestCases', $project);
        $case = TestCase::query()->where('project_id', $project->id)->where('tc_id', $tcId)->firstOrFail();
        $data = $request->validate(['review_status' => ['required', Rule::enum(ReviewStatus::class)], 'note' => ['nullable', 'string', 'max:2000']]);
        TicketText::check($request, ['note' => $data['note'] ?? null]);

        $case->review(ReviewStatus::from($data['review_status']), $request->user(), $data['note'] ?? null);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('assets.review_saved', ['key' => $case->tc_id])]);

        return back();
    }

    /** Xuất đúng những mục đang lọc ra Markdown, Excel hoặc CSV */
    public function export(Request $request, Project $project): HttpResponse
    {
        $this->authorize('viewTestCases', $project);
        $format = $request->validate(['format' => ['required', Rule::in(AssetExporter::FORMATS)]])['format'];
        set_time_limit(120);

        return (new AssetExporter($project))->testCases([...$this->filters($request), 'open' => ''], $format);
    }

    private function find(Project $project, string $tcId): TestCase
    {
        return TestCase::query()->where('project_id', $project->id)->where('tc_id', $tcId)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function form(Request $request, Project $project, bool $creating = false): array
    {
        $text = ['nullable', 'string', 'max:20000'];

        return $request->validate([
            ...($creating ? ['module' => ['required', 'string', Rule::exists('modules', 'prefix')->where('project_id', $project->id)->whereNull('deleted_at')]] : []),
            'platform' => ['required', Rule::enum(Platform::class)],
            'scenario' => ['required', 'string', 'max:20000'],
            'pre_condition' => $text, 'steps' => $text, 'test_data' => $text, 'expected_result' => $text,
            'priority' => ['nullable', Rule::enum(Priority::class)],
            'risk_level' => ['nullable', Rule::enum(RiskLevel::class)],
            'automation' => ['nullable', Rule::enum(Automation::class)],
            'auto_type' => ['nullable', 'string', 'max:10'],
            'round' => ['nullable', Rule::in(self::ROUNDS)],
            'group_code' => ['nullable', 'string', 'max:10'],
            'group_name' => ['nullable', 'string', 'max:255'],
            'tags' => ['nullable', 'array', 'max:50'],
            'tags.*' => ['string', 'max:100', 'regex:/^@[\p{L}\d_-]+$/u'],
            'req_ids' => ['nullable', 'array', 'max:50'],
            'req_ids.*' => ['string', 'max:60', 'regex:/^REQ(-[A-Z0-9]+)+-\d+$/'],
        ]);
    }

    /**
     * Trường của form → dòng lô JSON. Ô để trống là xoá trống.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function row(array $data): array
    {
        $row = array_diff_key($data, ['module' => 1]);

        foreach (['tags', 'req_ids'] as $list) {
            $row[$list] = array_values(array_unique($data[$list] ?? [])) ?: null;
        }

        return array_map(fn ($v) => $v === '' ? null : $v, $row);
    }

    /** @return array<string, string> */
    private function filters(Request $request): array
    {
        $rules = [...TestCaseQuery::rules(), 'group' => ['nullable', 'string', 'max:300'], 'open' => ['nullable', 'string', 'max:60']];
        $data = $request->validate([...$rules, 'page' => ['nullable', 'integer', 'min:1', 'max:100000']]);

        return array_map(fn (string $key) => (string) ($data[$key] ?? ''), array_combine($keys = array_keys($rules), $keys));
    }

    /**
     * Module → nhóm ("Nhóm A - …"), theo thứ tự xuất hiện trong file. Các nền tảng của một module có thể trùng tên nhóm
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

    /**
     * Gợi ý REQ ID cho form test case, ở đây và ở trang Chạy test.
     *
     * @return array<int, array{key: string, title: ?string}>
     */
    public static function requirementOptions(Project $project, User $user): array
    {
        return $user->can('editTestCases', $project) && $user->can('viewRequirements', $project)
            ? Requirement::query()->where('project_id', $project->id)->orderByRaw('length(req_id)')->orderBy('req_id')->get(['req_id', 'title'])
                ->map(fn (Requirement $r) => ['key' => $r->req_id, 'title' => $r->title])->all()
            : [];
    }

    /** @return array<int, string> */
    public static function tags(Project $project): array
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
        $page = ListPage::clamp($request, fn () => TestCaseQuery::page($request, $project, $filters, Preferences::perPage($request), sortable: true));
        $rows = TestCase::query()->whereIn('id', $page->items())
            ->get(['id', 'tc_id', 'scenario', 'platform', 'priority', 'automation', 'tags', 'review_status', 'is_deprecated'])->keyBy('id');

        $flagged = TestCaseQuery::flagged($project)->whereIn('tc_key', $rows->pluck('tc_id'))->pluck('id', 'tc_key');

        return TestCaseQuery::present($page, fn (int $id) => [
            'flagged' => $flagged->has($rows[$id]->tc_id),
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

    /** @return array<string, mixed>|null */
    private function item(Project $project, User $user, string $key): ?array
    {
        $t = $key === '' ? null : TestCase::query()->where('project_id', $project->id)->where('tc_id', $key)
            ->with(['module', 'requirements', 'reviewer'])->first();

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
            'review' => $t->reviewed_at === null && $t->approved_version === null ? null : [
                'by' => $t->reviewer?->name, 'at' => $t->reviewed_at?->toIso8601String(), 'approved_version' => $t->approved_version, 'note' => $t->review_note,
            ],
            'deprecated' => $t->is_deprecated,
            'version' => $t->version,
            'extra' => $t->extra ?: null,
            'source_file' => $t->source_file,
            'updated_at' => $t->updated_at?->toIso8601String(),
            'module' => ['prefix' => $t->module->prefix, 'name' => $t->module->name],
            'runs' => LatestResults::history($project, $t->id),
            'changes' => TestCaseQuery::flagged($project)->where('tc_key', $t->tc_id)->with('change')->get()
                ->map(fn (ChangeRequestCase $c) => ['id' => $c->change_request_id, 'code' => $c->change->code, 'title' => $c->change->title, 'action' => $c->action, 'reason' => $c->reason])->all(),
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
            'related' => (new RelatedItems($project, $user))->testCase($t),
        ];
    }
}
