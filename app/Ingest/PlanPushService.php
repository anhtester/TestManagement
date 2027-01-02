<?php

namespace App\Ingest;

use App\Enums\Platform;
use App\Models\ApiToken;
use App\Models\ChecklistRun;
use App\Models\IngestBatch;
use App\Models\IngestBatchItem;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\TestCase;
use App\Models\TestRun;
use App\Models\TestSuite;
use App\Models\User;
use App\TestRuns\TestRunService;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Cổng máy gọi (MCP) cho bộ test và mốc release: mỗi lần gọi là một lô, hoàn tác được (docs/PLAN.md mục 6.2).
 * Quyết định go / no-go và chấm tiêu chí không đi qua đây: việc đó người làm trên web.
 */
class PlanPushService extends BatchWriter
{
    public const SUITE_FIELDS = ['name', 'platform', 'description', 'tc_ids', 'add', 'remove'];

    public const MILESTONE_FIELDS = ['milestone', 'name', 'version', 'status', 'starts_on', 'due_on', 'description', 'objectives', 'out_of_scope', 'scope'];

    /** Trường của mốc release lưu trong lô để hoàn tác */
    private const MILESTONE_SNAPSHOT = ['name', 'version', 'status', 'starts_on', 'due_on', 'description', 'objectives', 'out_of_scope', 'scope'];

    /**
     * Tạo bộ test, hoặc sửa bộ test cùng tên. tc_ids thay cả danh sách; add, remove thêm bớt từng test case.
     *
     * @param  array<string, mixed>  $fields
     * @return array{batch: IngestBatch|null, replayed: bool}
     */
    public function suite(Project $project, ApiToken $token, User $owner, array $fields, string $source, ?string $model = null, ?string $key = null): array
    {
        $name = is_string($fields['name'] ?? null) ? mb_substr($fields['name'], 0, 120) : '';

        return $this->batch($project, $token, $owner, 'test_suites', ['suite' => $fields], $source, $model, $key, fn (): array => [
            $this->row('test_suite', $name, 'save', function () use ($project, $owner, $fields): array {
                $this->allow($owner->canInProject($project, 'plan.manage') && $owner->canInProject($project, 'test_case.view'), 'plan.manage');
                $data = Validator::make($this->object($fields, self::SUITE_FIELDS), [
                    'name' => ['required', 'string', 'max:255'], 'platform' => ['nullable', Rule::enum(Platform::class)],
                    'description' => ['nullable', 'string', 'max:5000'],
                    ...array_merge(...array_map(fn (string $list) => [$list => ['nullable', 'array', 'list', 'max:'.TestRunService::MAX_CASES], "{$list}.*" => ['string', 'max:60']], ['tc_ids', 'add', 'remove'])),
                ])->validate();
                $this->clean(array_intersect_key($data, array_flip(['name', 'description'])));
                // tên trùng bộ trong thùng rác thì lấy bộ đang dùng trước
                $suite = TestSuite::withTrashed()->where('project_id', $project->id)->where('name', $data['name'])->orderByRaw('deleted_at is not null')->first();

                if ($suite?->deleted_at !== null) {
                    $this->fail('ingest.in_trash');
                }

                $platform = $suite?->platform->value ?? $data['platform'] ?? $this->fail('validation.required', ['attribute' => 'platform']);

                if ($suite !== null && isset($data['platform']) && $data['platform'] !== $platform) {
                    $this->fail('runs.error.cases');
                }

                $old = $suite === null ? null : $this->suiteSnapshot($suite);
                // thay cả danh sách vẫn giữ mục ở thùng rác, Deprecated: agent không thấy chúng khi tìm test case để gửi lại
                $ids = array_key_exists('tc_ids', $data) && $data['tc_ids'] !== null ? [...$this->caseIds($project, $platform, $data['tc_ids']), ...($suite?->hiddenIds() ?? [])] : ($old['cases'] ?? []);
                $ids = array_values(array_diff([...$ids, ...$this->caseIds($project, $platform, $data['add'] ?? [])], $this->caseIds($project, null, $data['remove'] ?? [])));
                $ids = array_values(array_unique($ids));
                sort($ids);

                if ($ids === []) {
                    $this->fail('validation.required', ['attribute' => 'tc_ids']);
                }

                if (count($ids) > TestRunService::MAX_CASES) {
                    $this->fail('runs.error.too_many', ['max' => TestRunService::MAX_CASES]);
                }

                $suite ??= new TestSuite(['project_id' => $project->id, 'name' => $data['name'], 'platform' => $platform]);
                $suite->fill(array_key_exists('description', $data) ? ['description' => $data['description']] : []);

                if ($old !== null && $old == ['description' => $suite->description, 'cases' => $ids]) {
                    return ['result' => 'unchanged', 'id' => $suite->id];
                }

                $suite->forceFill(['updated_by' => $owner->id, 'created_by' => $suite->created_by ?? $owner->id])->save();
                $changes = $suite->testCases()->sync($ids);

                if ($old !== null && ($changes['attached'] !== [] || $changes['detached'] !== [])) {
                    $suite->touch();
                    $suite->logCasesChanged($owner, $changes);
                }

                return ['result' => $old === null ? 'created' : 'updated', 'id' => $suite->id, 'before' => ['old' => $old, 'new' => $this->suiteSnapshot($suite)]];
            }),
        ]);
    }

    /**
     * Tạo mốc release, hoặc sửa mốc cùng mã. Trường không gửi giữ nguyên. Tiêu chí exit giữ mức mặc định hoặc mức người đặt trên web.
     *
     * @param  array<string, mixed>  $fields
     * @return array{batch: IngestBatch|null, replayed: bool}
     */
    public function milestone(Project $project, ApiToken $token, User $owner, array $fields, string $source, ?string $model = null, ?string $key = null): array
    {
        $slug = is_string($fields['milestone'] ?? null) ? mb_substr($fields['milestone'], 0, 60) : '';

        return $this->batch($project, $token, $owner, 'milestones', ['milestone' => $fields], $source, $model, $key, fn (): array => [
            $this->row('milestone', $slug, 'save', function () use ($project, $owner, $fields): array {
                $this->allow($owner->canInProject($project, 'plan.manage') && $owner->canInProject($project, 'test_case.view'), 'plan.manage');
                $data = Validator::make($this->object($fields, self::MILESTONE_FIELDS), [
                    'milestone' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9]+([._-][a-z0-9]+)*$/'],
                    'name' => ['nullable', 'string', 'max:255'], 'version' => ['nullable', 'string', 'max:100'],
                    'status' => ['nullable', Rule::in(Milestone::STATUSES)],
                    'starts_on' => ['nullable', 'date_format:Y-m-d'], 'due_on' => ['nullable', 'date_format:Y-m-d'],
                    'description' => ['nullable', 'string', 'max:20000'], 'objectives' => ['nullable', 'string', 'max:20000'], 'out_of_scope' => ['nullable', 'string', 'max:20000'],
                    'scope' => ['nullable', 'array', 'list', 'max:500'],
                    'scope.*' => ['array:module,platform'], 'scope.*.module' => ['required', 'string', 'max:30'], 'scope.*.platform' => ['required', Rule::enum(Platform::class)],
                ])->validate();
                $this->clean(array_intersect_key($data, array_flip(['name', 'version', 'description', 'objectives', 'out_of_scope'])));
                $milestone = Milestone::withTrashed()->where('project_id', $project->id)->where('slug', $data['milestone'])->first();

                if ($milestone?->deleted_at !== null) {
                    $this->fail('ingest.in_trash');
                }

                $old = $milestone === null ? null : $this->milestoneSnapshot($milestone);
                $values = array_intersect_key($data, array_flip(self::MILESTONE_SNAPSHOT));

                if (array_key_exists('scope', $data)) {
                    $modules = $project->modules()->pluck('id', 'prefix');
                    $values['scope'] = array_map(fn (array $p): array => [
                        'module_id' => (int) ($modules[$p['module']] ?? $this->fail('tickets.error.module')), 'platform' => $p['platform'],
                    ], $data['scope'] ?? []);

                    // MySQL xếp lại khoá trong cột JSON: gán lại phạm vi y như cũ vẫn bị coi là đã sửa
                    if ($old !== null && $values['scope'] == $old['scope']) {
                        unset($values['scope']);
                    }
                }

                $milestone ??= new Milestone(['project_id' => $project->id, 'slug' => $data['milestone'], 'status' => 'planned']);
                $milestone->fill($values);

                if (($milestone->name ?? '') === '') {
                    $this->fail('validation.required', ['attribute' => 'name']);
                }

                if ($milestone->starts_on !== null && $milestone->due_on !== null && $milestone->due_on->lt($milestone->starts_on)) {
                    $this->fail('validation.after_or_equal', ['attribute' => 'due_on', 'date' => 'starts_on']);
                }

                if ($old !== null && ! $milestone->isDirty()) {
                    return ['result' => 'unchanged', 'id' => $milestone->id];
                }

                $milestone->forceFill(['updated_by' => $owner->id, 'created_by' => $milestone->created_by ?? $owner->id])->save();

                return ['result' => $old === null ? 'created' : 'updated', 'id' => $milestone->id, 'before' => ['old' => $old, 'new' => $this->milestoneSnapshot($milestone)]];
            }),
        ]);
    }

    /** Hoàn tác một dòng của lô; trả về lý do nếu không làm được. */
    public function revert(IngestBatchItem $row, User $user): ?string
    {
        $item = $row->entity_type === 'test_suite' ? TestSuite::query()->find($row->entity_id) : Milestone::query()->find($row->entity_id);

        if ($item === null) {
            return Message::get('revert.deleted');
        }

        $now = $item instanceof TestSuite ? $this->suiteSnapshot($item) : $this->milestoneSnapshot($item);

        if ($now != ($row->before['new'] ?? null)) {
            return Message::get('revert.changed');
        }

        $old = $row->before['old'] ?? null;

        if ($old === null) {
            // mốc đã có lần chạy, lần rà checklist gắn vào: có người dùng tiếp, giữ lại
            if ($item instanceof Milestone && (TestRun::query()->where('milestone_id', $item->id)->exists() || ChecklistRun::query()->where('milestone_id', $item->id)->exists())) {
                return Message::get('revert.changed');
            }

            $item->moveToTrash($user);

            return null;
        }

        if ($item instanceof TestSuite) {
            $item->forceFill(['description' => $old['description'], 'updated_by' => $user->id])->save();
            $item->testCases()->sync($old['cases']);
        } else {
            $item->fill($old)->forceFill(['updated_by' => $user->id])->save();
        }

        return null;
    }

    /** @return array{description: string|null, cases: list<int>} */
    private function suiteSnapshot(TestSuite $suite): array
    {
        return ['description' => $suite->description, 'cases' => $suite->memberIds()];
    }

    /** @return array<string, mixed> */
    private function milestoneSnapshot(Milestone $m): array
    {
        return [
            ...$m->only(['name', 'version', 'status', 'description', 'objectives', 'out_of_scope']), 'scope' => $m->scope,
            'starts_on' => $m->starts_on?->format('Y-m-d'), 'due_on' => $m->due_on?->format('Y-m-d'),
        ];
    }

    /**
     * @param  string|null  $platform  null: không kiểm nền tảng, để bỏ được test case đã đổi nền tảng
     * @param  list<string>  $tcIds
     * @return list<int>
     */
    private function caseIds(Project $project, ?string $platform, array $tcIds): array
    {
        if ($tcIds === []) {
            return [];
        }

        $found = TestCase::query()->where('project_id', $project->id)->whereIn('tc_id', $tcIds)->get(['id', 'tc_id', 'platform']);
        $missing = array_diff($tcIds, $found->pluck('tc_id')->all());

        if ($missing !== []) {
            $this->fail('runs.error.unknown_cases', ['ids' => implode(', ', array_slice($missing, 0, 10))]);
        }

        if ($platform !== null && $found->contains(fn (TestCase $c) => $c->platform->value !== $platform)) {
            $this->fail('runs.error.cases');
        }

        return array_values($found->pluck('id')->map(fn ($id): int => (int) $id)->all());
    }
}
