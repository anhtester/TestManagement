<?php

namespace App\Ingest;

use App\Enums\Platform;
use App\Enums\TestOutcome;
use App\Models\ApiToken;
use App\Models\BugDetail;
use App\Models\IngestBatch;
use App\Models\IngestBatchItem;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\TestCase;
use App\Models\TestResult;
use App\Models\TestRun;
use App\Models\TestSuite;
use App\Models\User;
use App\Queries\TestCaseQuery;
use App\TestRuns\TestRunService;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Cổng máy gọi (REST, MCP) cho lần chạy và kết quả; hoàn tác lô, kể cả lô nhập execution_report.md. */
class RunPushService extends BatchWriter
{
    public const MAX_RESULTS = 200;

    public const RUN_FIELDS = ['name', 'platform', 'module', 'milestone', 'environment', 'build', 'device', 'note', 'tc_ids', 'suite', 'filter'];

    public const RESULT_FIELDS = ['tc_id', 'result', 'failed_step', 'actual', 'note', 'duration'];

    public function __construct(private TestRunService $runs) {}

    /**
     * @param  array<string, mixed>  $fields  các trường trong RUN_FIELDS
     * @return array{batch: IngestBatch|null, replayed: bool}
     */
    public function create(Project $project, ApiToken $token, User $owner, array $fields, string $source, ?string $model = null, ?string $key = null): array
    {
        return $this->batch($project, $token, $owner, 'test_runs', ['run' => $fields], $source, $model, $key, fn (IngestBatch $batch): array => [
            $this->row('test_run', is_string($fields['name'] ?? null) ? mb_substr($fields['name'], 0, 120) : '', 'create', function () use ($fields, $project, $owner, $batch): array {
                $this->allow(($missing = self::missing($owner, $project)) === null, (string) $missing);
                $data = Validator::make($this->object($fields, self::RUN_FIELDS), [
                    'name' => ['required', 'string', 'max:255'], 'platform' => ['required', Rule::enum(Platform::class)],
                    'module' => ['nullable', 'string', 'max:30'], 'milestone' => ['nullable', 'string', 'max:60'], 'suite' => ['nullable', 'string', 'max:255'],
                    'environment' => ['nullable', 'string', 'max:500'],
                    'build' => ['nullable', 'string', 'max:255'], 'device' => ['nullable', 'string', 'max:500'], 'note' => ['nullable', 'string', 'max:20000'],
                    'tc_ids' => ['nullable', 'array', 'list', 'max:'.TestRunService::MAX_CASES], 'tc_ids.*' => ['string', 'max:60'],
                    'filter' => ['nullable', 'array:module,priority,tag,round,automation,result'], 'filter.*' => ['string', 'max:100'],
                    'filter.result' => [Rule::in(['pass', 'fail', 'blocked', 'skipped', 'untested'])],
                ])->validate();
                $this->clean(array_intersect_key($data, array_flip(['name', 'environment', 'build', 'device', 'note'])));
                $module = isset($data['module']) ? ($project->modules()->where('prefix', $data['module'])->value('id') ?? $this->fail('tickets.error.module')) : null;
                $milestone = isset($data['milestone']) ? (Milestone::query()->where('project_id', $project->id)->where('slug', $data['milestone'])->value('id') ?? $this->fail('plans.error.missing')) : null;
                $run = $this->runs->create($project, $owner, [...$data, 'module_id' => $module, 'milestone_id' => $milestone], $this->cases($project, $data), ['source' => 'ai', 'ingest_batch_id' => $batch->id]);

                return ['key' => $run->key(), 'result' => 'created', 'id' => $run->id, 'before' => ['old' => null, 'new' => []]];
            }),
        ]);
    }

    /** Quyền còn thiếu để tạo lần chạy, chấm kết quả, tải evidence; cùng luật với nút trên web (ProjectPolicy::manageRuns) */
    public static function missing(User $user, Project $project): ?string
    {
        return collect(['test_run.manage', 'test_case.view'])->first(fn (string $permission): bool => ! $user->canInProject($project, $permission));
    }

    /**
     * Ghi kết quả từng test case. Test case chưa có trong lần chạy thì được thêm vào.
     *
     * @param  list<mixed>  $rows  mỗi dòng có các trường trong RESULT_FIELDS
     * @return array{batch: IngestBatch|null, replayed: bool}
     */
    public function report(Project $project, ApiToken $token, User $owner, TestRun $run, array $rows, bool $finish, string $source, ?string $model = null, ?string $key = null): array
    {
        $missing = self::missing($owner, $project);
        $id = fn (mixed $row): string => is_array($row) && is_string($row['tc_id'] ?? null) ? $row['tc_id'] : '';
        $cases = TestCase::query()->where('project_id', $project->id)->whereIn('tc_id', array_filter(array_map($id, $rows)))->get()->keyBy('tc_id');

        return $this->batch($project, $token, $owner, 'results', ['run' => $run->number, 'results' => $rows, 'finish' => $finish], $source, $model, $key, function (IngestBatch $batch) use ($run, $owner, $rows, $finish, $missing, $cases, $id, $token): array {
            $done = array_map(fn (mixed $row): array => $this->row('test_result', mb_substr($id($row), 0, 60), 'record', function () use ($row, $run, $owner, $missing, $cases, $batch, $token): array {
                $this->allow($missing === null, (string) $missing);
                $data = Validator::make($this->object($row, self::RESULT_FIELDS), [
                    'tc_id' => ['required', 'string', 'max:60'], 'result' => ['required', Rule::enum(TestOutcome::class)],
                    'failed_step' => ['nullable', 'string', 'max:255'], 'actual' => ['nullable', 'string', 'max:20000'], 'note' => ['nullable', 'string', 'max:20000'],
                    'duration' => ['nullable', 'integer', 'min:0', 'max:86400'],   // giây
                ])->validate();
                $this->clean(array_intersect_key($data, array_flip(['failed_step', 'actual', 'note'])));

                // job chạy lại đúng các mục được chọn: lần chạy đã kết thúc vẫn ghi được, không phải mở lại
                $again = $token->kind === 'job' && $token->job?->result_ids !== null;

                if ($run->status === 'done' && ! $again) {
                    $this->fail('runs.error.closed');
                }

                return $this->store($run, $owner, $cases[$data['tc_id']] ?? $this->fail('ingest.tc_missing'), $data, ['source' => 'ai', 'agent' => $batch->agent, 'again' => $again]);
            }), $rows);

            if ($finish && $missing === null && $run->status === 'open' && ! in_array('blocked', array_column($done, 'result'), true)) {
                $this->runs->setStatus($run, $owner, 'done');
            }

            return $done;
        });
    }

    /**
     * Ghi một kết quả, kèm giá trị trước đó để hoàn tác được. Dùng chung với nhập execution_report.md.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $origin  source, agent, executed_at
     * @return array{result: string, id: int, before?: array<string, mixed>}
     */
    public function store(TestRun $run, User $user, TestCase $case, array $data, array $origin): array
    {
        if ($case->platform !== $run->platform) {
            $this->fail('ingest.other_platform', ['platform' => $run->platform->value]);
        }

        $result = TestResult::query()->firstOrCreate(['test_run_id' => $run->id, 'test_case_id' => $case->id], ['test_case_version' => $case->version, 'source' => $origin['source']]);
        $isNew = $result->wasRecentlyCreated;
        $result->setRelation('run', $run)->setRelation('testCase', $case);
        $old = $this->fullSnapshot($result);
        $changed = $this->runs->record($result, $user, [...array_fill_keys(['failed_step', 'actual', 'note', 'step_results'], null), ...array_diff_key($data, ['tc_id' => 1])], $origin, log: false);

        if ($changed === [] && ! $isNew) {
            return ['result' => 'unchanged', 'id' => $result->id];
        }

        return [
            'result' => $isNew ? 'created' : 'updated', 'id' => $result->id,
            'before' => ['old' => $isNew ? null : $old, 'new' => $this->fullSnapshot($result)],
        ];
    }

    /** @return array<string, mixed> kết quả kèm ai chạy, lúc nào, theo bản nào của test case */
    private function fullSnapshot(TestResult $result): array
    {
        return [
            ...$this->runs->snapshot($result), 'executed_by' => $result->executed_by, 'executed_at' => $result->executed_at?->toDateTimeString(),
            'source' => $result->source, 'agent' => $result->agent, 'test_case_version' => $result->test_case_version, 'duration_seconds' => $result->duration_seconds,
        ];
    }

    /** Hoàn tác một dòng của lô; trả về lý do nếu không làm được. */
    public function revert(IngestBatchItem $row, User $user): ?string
    {
        if ($row->entity_type === 'test_run') {
            $run = TestRun::query()->find($row->entity_id);

            if ($run === null) {
                return Message::get('revert.deleted');
            }

            // còn kết quả là đã có người chấm tiếp sau lô này
            if ($row->result !== 'created' || $run->results()->whereNotNull('result')->exists()) {
                return Message::get('revert.changed');
            }

            $run->moveToTrash($user);

            return null;
        }

        $result = TestResult::query()->with(['run.project', 'testCase'])->find($row->entity_id);

        if ($result === null) {
            return Message::get('revert.deleted');
        }

        $new = (array) ($row->before['new'] ?? []);

        // lô ghi trước 03-01-2027 không có giờ chạy, người chạy: chỉ so các trường nó có
        foreach ($this->fullSnapshot($result) as $field => $value) {
            if (array_key_exists($field, $new) && $value != $new[$field]) { // MySQL sắp lại khoá trong JSON
                return Message::get('revert.changed');
            }
        }

        $old = $row->before['old'] ?? null;

        if ($old !== null) {
            $result->forceFill($old)->save();

            return null;
        }

        if ($result->attachments()->exists() || BugDetail::query()->where('test_result_id', $result->id)->exists()) {
            return Message::get('revert.changed');
        }

        $result->delete();

        return null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<int>
     */
    private function cases(Project $project, array $data): array
    {
        if (($data['tc_ids'] ?? []) !== []) {
            $found = TestCase::query()->where('project_id', $project->id)->whereIn('tc_id', $data['tc_ids'])->pluck('id', 'tc_id');
            $missing = array_diff($data['tc_ids'], $found->keys()->all());

            if ($missing !== []) {
                $this->fail('runs.error.unknown_cases', ['ids' => implode(', ', array_slice($missing, 0, 10))]);
            }

            return array_values($found->map(fn ($id): int => (int) $id)->all());
        }

        // bộ test lưu sẵn: chỉ test case còn dùng, như khi tạo lần chạy từ bộ test trên web
        if (isset($data['suite'])) {
            $suite = TestSuite::query()->where('project_id', $project->id)->where('name', $data['suite'])->first() ?? $this->fail('mcp.not_found');

            if ($suite->platform->value !== $data['platform']) {
                $this->fail('runs.error.cases');
            }

            return array_values($suite->runnable()->pluck('test_cases.id')->map(fn ($id): int => (int) $id)->all());
        }

        if (($data['filter'] ?? []) === []) {
            return []; // agent thêm dần bằng cách báo kết quả
        }

        return array_values(TestCaseQuery::filtered($project, [...$data['filter'], 'platform' => $data['platform'], 'state' => 'active'])
            ->pluck('test_cases.id')->map(fn ($id): int => (int) $id)->all());
    }
}
