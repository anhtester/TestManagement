<?php

namespace App\Http\Controllers\Projects;

use App\Enums\Platform;
use App\Models\Project;
use App\Models\TestCase;
use App\Models\TestSuite;
use App\Queries\LatestResults;
use App\Queries\ProgressQuery;
use App\Support\EditGuard;
use App\TestRuns\TestRunService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Bộ test lưu sẵn (regression, smoke…): chọn test case một lần, tạo lần chạy nhiều lần. */
class SuiteController extends PlanController
{
    public function index(Request $request, Project $project): Response
    {
        $this->authorize('viewRuns', $project);
        $suites = TestSuite::query()->where('project_id', $project->id)->with(['creator', 'testCases:id,is_deprecated,platform'])->orderBy('name')->get();
        $latest = $suites->isEmpty() ? collect() : LatestResults::for($project);

        return Inertia::render('projects/plans/suites', [
            ...$this->shared($request, $project),
            'suites' => $suites->map(function (TestSuite $s) use ($latest): array {
                $stats = ProgressQuery::EMPTY;

                foreach ($s->testCases->where('is_deprecated', false)->where('platform', $s->platform) as $case) {
                    $stats[$latest->get($case->id)->result ?? 'untested']++;
                    $stats['total']++;
                }

                return [
                    ...$s->only(['id', 'name', 'description']), 'platform' => $s->platform->value, 'creator' => $s->creator?->name, 'updated_at' => $s->updated_at?->toIso8601String(),
                    'stats' => $stats, 'deprecated' => $s->testCases->where('is_deprecated', true)->count(),
                ];
            }),
        ]);
    }

    public function create(Request $request, Project $project): Response
    {
        $this->authorize('managePlans', $project);
        // nhân bản (đợt 4): mở form tạo đã điền sẵn từ bộ test này
        $copy = $request->integer('copy') > 0 ? $this->find($project, $request->integer('copy')) : null;

        return $this->form($request, $project, null, $copy);
    }

    public function edit(Request $request, Project $project, int $suite): Response
    {
        $this->authorize('managePlans', $project);

        return $this->form($request, $project, $this->find($project, $suite));
    }

    public function store(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('managePlans', $project);

        return $this->save($request, $project, new TestSuite(['project_id' => $project->id]));
    }

    public function update(Request $request, Project $project, int $suite): RedirectResponse
    {
        $this->authorize('managePlans', $project);

        return DB::transaction(function () use ($request, $project, $suite): RedirectResponse {
            $item = TestSuite::query()->where('project_id', $project->id)->lockForUpdate()->findOrFail($suite);
            EditGuard::merge($request, self::values($item), $item->name, $item->updated_by);

            return $this->save($request, $project, $item);
        });
    }

    public function destroy(Request $request, Project $project, int $suite): RedirectResponse
    {
        $this->authorize('managePlans', $project);
        $item = $this->find($project, $suite);
        $item->moveToTrash($request->user());
        $this->toast('runs.toast.deleted', ['key' => $item->name]);

        return redirect("/projects/{$project->code}/plans/suites");
    }

    private function save(Request $request, Project $project, TestSuite $suite): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('test_suites', 'name')->where('project_id', $project->id)->whereNull('deleted_at')->ignore($suite->id)],
            'platform' => ['required', Rule::enum(Platform::class)],
            'description' => ['nullable', 'string', 'max:5000'],
            'test_cases' => ['required', 'array', 'min:1', 'max:'.TestRunService::MAX_CASES], 'test_cases.*' => ['integer'],
        ]);
        $this->checkText($request, array_intersect_key($data, array_flip(['name', 'description'])));
        // mục form không hiện (thùng rác, Deprecated, đã đổi nền tảng) vẫn ở trong bộ; đổi nền tảng của bộ thì làm lại danh sách
        $hidden = $suite->exists && $suite->platform->value === $data['platform'] ? $suite->hiddenIds() : [];
        $ids = array_values(array_diff(array_unique(array_map(intval(...), $data['test_cases'])), $hidden));

        if (TestCase::query()->where('project_id', $project->id)->where('platform', $data['platform'])->whereIn('id', $ids)->count() !== count($ids)) {
            throw ValidationException::withMessages(['test_cases' => __('runs.error.cases')]);
        }

        DB::transaction(function () use ($suite, $data, $ids, $hidden, $request): void {
            $suite->fill(array_intersect_key($data, array_flip(['name', 'platform', 'description'])));
            $suite->forceFill(['updated_by' => $request->user()->id, 'created_by' => $suite->created_by ?? $request->user()->id])->save();
            $changes = $suite->testCases()->sync([...$ids, ...$hidden]);

            if (! $suite->wasRecentlyCreated && ($changes['attached'] !== [] || $changes['detached'] !== [])) {
                $suite->touch();
                $suite->logCasesChanged($request->user(), $changes);
            }
        });
        $this->toast('suites.toast.saved', ['name' => $suite->name, 'count' => count($ids)]);

        return redirect("/projects/{$project->code}/plans/suites");
    }

    private function form(Request $request, Project $project, ?TestSuite $suite, ?TestSuite $copy = null): Response
    {
        return Inertia::render('projects/plans/suite', [
            ...$this->shared($request, $project), 'tags' => self::tags($project), 'max' => TestRunService::MAX_CASES,
            'copy' => $copy === null ? null : [
                'name' => mb_substr(__('runs.copy_name', ['name' => $copy->name]), 0, 255), 'description' => $copy->description, 'platform' => $copy->platform->value,
                'test_cases' => $copy->runnable()->pluck('test_cases.id')->map(fn ($id) => (int) $id),
            ],
            'suite' => $suite === null ? null : [
                ...$suite->only(['id', 'name', 'description']), 'platform' => $suite->platform->value,
                'test_cases' => $suite->runnable()->pluck('test_cases.id')->map(fn ($id) => (int) $id),
            ],
            'seen' => $suite === null ? null : EditGuard::marks(self::values($suite)),
        ]);
    }

    /**
     * Các ô của form, giá trị đang lưu. Test case tính cả mục form không hiện: chỉ sửa tên bộ test thì không được bỏ chúng ra.
     *
     * @return array<string, mixed>
     */
    private static function values(TestSuite $suite): array
    {
        return [
            ...$suite->only(['name', 'description']), 'platform' => $suite->platform->value,
            'test_cases' => $suite->memberIds(),
        ];
    }

    private function find(Project $project, int $id): TestSuite
    {
        return TestSuite::query()->where('project_id', $project->id)->findOrFail($id);
    }
}
