<?php

namespace App\TestRuns;

use App\Enums\Platform;
use App\Enums\TestOutcome;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\TestCase;
use App\Models\TestResult;
use App\Models\TestRun;
use App\Models\TestSuite;
use App\Models\User;
use App\Notifications\TestRunNotification;
use App\Support\SecureUpload;
use App\WorkItems\Mentions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Tạo lần chạy, phân công, chấm kết quả: một chỗ cho web, REST API, MCP và nhập execution_report.md
 * (docs/PLAN.md mục 4, hạng mục 6). Quyền test_run.manage kiểm ở nơi gọi.
 */
class TestRunService
{
    public const FIELDS = ['name', 'environment', 'build', 'device', 'note', 'module_id', 'milestone_id'];

    /** Trường của một kết quả sửa được */
    public const RESULT_FIELDS = ['result', 'failed_step', 'actual', 'note', 'step_results'];

    /** Một test case chạy quá 8 giờ là đồng hồ quên tắt: không tính */
    public const MAX_DURATION = 28800;

    /** Số test case tối đa của một lần chạy */
    public const MAX_CASES = 2000;

    /** Số lần chạy tối đa tạo trong một lần bấm */
    public const MAX_RUNS = 20;

    /**
     * @param  array<string, mixed>  $data  platform, assignee_id, retest_of_id, external_code, executor, started_at, finished_at, status và FIELDS
     * @param  list<int>  $caseIds
     * @param  array<string, mixed>  $origin  source, ingest_batch_id
     */
    public function create(Project $project, User $user, array $data, array $caseIds = [], array $origin = ['source' => 'web']): TestRun
    {
        return DB::transaction(function () use ($project, $user, $data, $caseIds, $origin): TestRun {
            $this->checkMilestone($project, $data);

            $this->checkModule($project, $data);

            // cấp số có khoá dòng: hai người tạo cùng lúc không trùng số
            $number = (int) DB::table('projects')->where('id', $project->id)->lockForUpdate()->value('next_run_number');
            DB::table('projects')->where('id', $project->id)->update(['next_run_number' => $number + 1]);

            $run = new TestRun([
                ...array_intersect_key($data, array_flip([...self::FIELDS, 'platform', 'retest_of_id', 'external_code', 'executor', 'started_at', 'finished_at', 'status'])),
                ...$origin, 'project_id' => $project->id, 'number' => $number,
            ]);
            $run->forceFill(['created_by' => $user->id])->save();
            $run->setRelation('project', $project);
            $this->addCases($run, $user, $caseIds, $data['assignee_id'] ?? null, log: false);

            return $run;
        });
    }

    /**
     * Một lần bấm, nhiều nền tảng và môi trường: mỗi nền tảng × cấu hình một lần chạy riêng, để kết quả không lẫn nhau.
     *
     * @param  array<string, mixed>  $data  như create(), không có platform: nền tảng lấy theo từng test case
     * @param  list<int>  $caseIds
     * @param  list<array{environment?: string|null, device?: string|null, platform?: string|null}>  $configs  rỗng: dùng môi trường, thiết bị trong $data; có platform thì chỉ dành cho nền tảng đó
     * @return list<TestRun>
     */
    public function createMany(Project $project, User $user, array $data, array $caseIds, array $configs = []): array
    {
        $groups = TestCase::query()->where('project_id', $project->id)->whereIn('id', array_unique($caseIds))->get(['id', 'platform'])->groupBy(fn (TestCase $c): string => $c->platform->value)->sortKeysUsing(
            fn (string $a, string $b): int => array_search(Platform::from($a), Platform::cases(), true) <=> array_search(Platform::from($b), Platform::cases(), true));

        if ($groups->flatten(1)->count() !== count(array_unique($caseIds)) || $groups->isEmpty()) {
            throw ValidationException::withMessages(['test_cases' => __('runs.error.cases')]);
        }

        $of = fn (string $platform): array => array_values(array_filter($configs, fn (array $c): bool => in_array($c['platform'] ?? null, [null, $platform], true)));
        $count = $groups->keys()->sum(fn (string $platform): int => max(1, count($of($platform))));

        if ($count > self::MAX_RUNS) {
            throw ValidationException::withMessages(['configs' => __('runs.configs_too_many', ['count' => $count, 'max' => self::MAX_RUNS])]);
        }

        return DB::transaction(function () use ($groups, $of, $project, $user, $data): array {
            $runs = [];

            foreach ($groups as $platform => $cases) {
                $own = $of($platform);
                // tên chỉ thêm phần khác nhau giữa các lần chạy cùng nền tảng
                $varies = fn (string $field): bool => count(array_unique(array_column($own, $field))) > 1;

                foreach ($own === [] ? [[]] : $own as $config) {
                    $environment = trim((string) ($config['environment'] ?? ''));
                    $device = trim((string) ($config['device'] ?? ''));
                    $parts = array_filter([$groups->count() > 1 ? __("assets.platform.{$platform}") : '', $varies('environment') ? $environment : '', $varies('device') ? $device : '']);
                    $runs[] = $this->create($project, $user, [
                        ...$data, 'platform' => $platform, 'name' => mb_substr(implode(' · ', [$data['name'], ...$parts]), 0, 255),
                        'environment' => $environment !== '' ? $environment : ($data['environment'] ?? null), 'device' => $device !== '' ? $device : ($data['device'] ?? null),
                    ], array_values($cases->map(fn (TestCase $c): int => (int) $c->id)->all()));
                }
            }

            return $runs;
        });
    }

    /** @param  array<string, mixed>  $data */
    public function update(TestRun $run, User $user, array $data): void
    {
        // giữ nguyên module, mốc đang ở thùng rác thì được; đổi sang thì phải là mục đang dùng
        $moved = array_filter($data, fn (mixed $value, string $field): bool => ! in_array($field, ['module_id', 'milestone_id'], true) || (string) $value !== (string) $run->getAttribute($field), ARRAY_FILTER_USE_BOTH);
        $this->checkModule($run->project, $moved);
        $this->checkMilestone($run->project, $moved);
        $run->fill(array_intersect_key($data, array_flip(self::FIELDS)));

        if ($run->isDirty()) {
            $run->forceFill(['updated_by' => $user->id])->save();
        }
    }

    /**
     * Thêm test case vào lần chạy; test case đã có trong đó thì bỏ qua. Phải cùng nền tảng với lần chạy.
     *
     * @param  list<int>  $caseIds
     * @return int số test case vừa thêm
     */
    public function addCases(TestRun $run, User $user, array $caseIds, ?int $assigneeId = null, bool $log = true): int
    {
        if ($caseIds === []) {
            return 0;
        }

        $this->checkAssignee($run->project, $assigneeId);
        $cases = TestCase::query()->where('project_id', $run->project_id)->whereIn('id', array_unique($caseIds))->get(['id', 'tc_id', 'platform', 'version']);

        if ($cases->count() !== count(array_unique($caseIds)) || $cases->contains(fn (TestCase $c) => $c->platform !== $run->platform)) {
            throw ValidationException::withMessages(['test_cases' => __('runs.error.cases')]);
        }

        return DB::transaction(function () use ($run, $user, $cases, $assigneeId, $log): int {
            $have = $run->results()->pluck('test_case_id')->flip();
            $new = $cases->reject(fn (TestCase $c) => $have->has($c->id));

            if ($have->count() + $new->count() > self::MAX_CASES) {
                throw ValidationException::withMessages(['test_cases' => __('runs.error.too_many', ['max' => self::MAX_CASES])]);
            }

            foreach ($new->chunk(500) as $chunk) {
                TestResult::query()->insert($chunk->map(fn (TestCase $c) => [
                    'test_run_id' => $run->id, 'test_case_id' => $c->id, 'test_case_version' => $c->version, 'assignee_id' => $assigneeId,
                    'source' => $run->source, 'created_at' => now(), 'updated_at' => now(),
                ])->values()->all());
            }

            if ($new->isNotEmpty()) {
                $log && $this->log($run, $user, 'run_cases_added', array_filter([
                    'count' => $new->count(), 'test_cases' => $new->count() <= TestSuite::LOGGED_CASES ? $new->pluck('tc_id')->sort()->values()->all() : null,
                ], fn ($value) => $value !== null));
                $this->notifyAssigned($run, $user, $assigneeId, $new->count());
            }

            return $new->count();
        });
    }

    /** Bỏ test case thêm nhầm. Đã chấm thì giữ: kết quả là bằng chứng. */
    public function removeCase(TestResult $result, User $user): void
    {
        if ($result->result !== null) {
            throw ValidationException::withMessages(['result' => __('runs.error.has_result')]);
        }

        // evidence đi theo kết quả: để lại thì file nằm trên đĩa mà không còn chỗ nào mở được
        $files = DB::transaction(function () use ($result, $user): array {
            $this->log($result->run, $user, 'run_case_removed', [], ['test_case' => $result->testCase?->tc_id]);
            $attachments = $result->attachments()->withTrashed()->get();
            $attachments->each->forceDelete();
            $result->delete();

            return $attachments->pluck('path')->all();
        });

        foreach ($files as $path) {
            SecureUpload::delete($path);
        }
    }

    /**
     * @param  list<int>  $resultIds
     * @return int số test case đổi người
     */
    public function assign(TestRun $run, User $user, array $resultIds, ?int $assigneeId): int
    {
        $this->checkAssignee($run->project, $assigneeId);

        return DB::transaction(function () use ($run, $user, $resultIds, $assigneeId): int {
            $query = $run->results()->whereKey($resultIds)->where(fn ($q) => $assigneeId === null
                ? $q->whereNotNull('assignee_id') : $q->whereNull('assignee_id')->orWhere('assignee_id', '!=', $assigneeId));
            $count = $query->update(['assignee_id' => $assigneeId]);

            if ($count > 0) {
                $name = $assigneeId === null ? null : User::query()->whereKey($assigneeId)->value('name');
                $this->log($run, $user, 'run_assigned', ['count' => $count, 'assignee_id' => $name]);
                $this->notifyAssigned($run, $user, $assigneeId, $count);
            }

            return $count;
        });
    }

    /**
     * Chấm một test case. Chấm lại thì ghi đè, kết quả cũ còn trong lịch sử của lần chạy. result null: đưa về chưa chạy.
     *
     * @param  array<string, mixed>  $data  các trường trong RESULT_FIELDS
     * @param  array<string, mixed>  $origin  source, agent, executed_at; again: vừa chạy lại thật, kết quả y như cũ vẫn ghi giờ chạy mới
     * @return list<string> các trường thật sự đổi
     */
    public function record(TestResult $result, User $user, array $data, array $origin = ['source' => 'web', 'agent' => null], bool $log = true): array
    {
        return DB::transaction(function () use ($result, $user, $data, $origin, $log): array {
            $before = $this->snapshot($result);
            $result->fill(array_intersect_key($data, array_flip(self::RESULT_FIELDS)));

            // đã đạt hoặc chưa chạy thì không còn bước fail
            if (in_array($result->result, [null, TestOutcome::Pass], true)) {
                $result->fill(['failed_step' => null, 'actual' => null]);
            }

            // chấm lại thành Pass sau khi sửa lỗi: bước từng đánh dấu hỏng không còn hỏng
            if ($result->result === TestOutcome::Pass && $result->step_results !== null) {
                $result->step_results = array_filter($result->step_results, fn (mixed $step): bool => $step !== 'fail') ?: null;
            }

            // đưa về chưa chạy: bước đã chấm cũng bỏ, trừ khi người chấm đang gửi kết quả từng bước
            if ($result->result === null && ! isset($data['step_results'])) {
                $result->step_results = null;
            }

            $after = $this->snapshot($result);
            $changed = array_values(array_filter(self::RESULT_FIELDS, fn (string $f) => $after[$f] !== $before[$f]));

            // test case đã đổi sau lần chấm trước mà chấm lại đúng kết quả cũ (trên web hay agent) là đã chạy lại theo bản mới; nhập lại file thì không
            $newer = $origin['source'] !== 'import' && isset($data['result']) && $result->testCase !== null && $result->test_case_version !== $result->testCase->version;

            if ($changed === [] && (($origin['again'] ?? false) || $newer)) {
                $changed = ['executed_at'];
            }

            if ($changed === []) {
                return [];
            }

            // trên web và khi nhập lại file, chỉ đổi ghi chú hay actual là chữa câu chữ, không phải chạy lại: giữ người chạy, giờ chạy, thời gian.
            // Không giữ thì lần chạy cũ bỗng thành kết quả mới nhất trong mọi báo cáo.
            if (in_array($origin['source'], ['web', 'import'], true) && $result->executed_at !== null && $changed !== ['executed_at'] && array_intersect($changed, ['result', 'failed_step', 'step_results']) === []) {
                $result->save();
                $log && $this->logResult($result, $user, $changed, $before, $after);

                return $changed;
            }

            $ran = $result->result !== null;
            // thời gian của lần chấm này (giây), đo trên web hoặc agent gửi; chấm lại thì thay, không cộng dồn
            $result->duration_seconds = $ran && isset($data['duration']) && (int) $data['duration'] > 0 ? min((int) $data['duration'], self::MAX_DURATION)
                : ($ran ? $result->duration_seconds : null);
            $result->fill([
                'executed_by' => $ran ? $user->id : null, 'executed_at' => $ran ? ($origin['executed_at'] ?? now()) : null,
                'source' => $origin['source'], 'agent' => $origin['agent'] ?? null,
                'test_case_version' => $result->testCase !== null ? $result->testCase->version : $result->test_case_version,
            ])->save();
            $run = $result->run;

            if ($ran && $run->started_at === null) {
                $run->started_at = $result->executed_at;
                $run->saveQuietly();
            }

            $log && $this->logResult($result, $user, $changed, $before, $after);

            return $changed;
        });
    }

    /**
     * @param  list<string>  $changed
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    private function logResult(TestResult $result, User $user, array $changed, array $before, array $after): void
    {
        $fields = array_values(array_diff($changed, ['step_results', 'executed_at']));
        $this->log($result->run, $user, 'result_recorded', ['test_case' => $result->testCase?->tc_id, ...array_intersect_key($after, array_flip($fields)), 'result' => $after['result']],
            ['test_case' => $result->testCase?->tc_id, 'result' => $before['result']]);
    }

    /** Kết thúc hoặc mở lại lần chạy. Kết thúc rồi thì không chấm thêm trên web. */
    public function setStatus(TestRun $run, User $user, string $status): void
    {
        $run->forceFill([
            'status' => $status, 'updated_by' => $user->id, 'finished_at' => $status === 'done' ? now() : null,
        ])->save();
    }

    /** Lần chạy mới gồm các test case Fail và Blocked của lần chạy này, cùng môi trường */
    public function retest(TestRun $run, User $user): TestRun
    {
        $cases = $run->results()->whereIn('result', [TestOutcome::Fail, TestOutcome::Blocked])->whereHas('testCase', self::inUse(...))->pluck('test_case_id');

        if ($cases->isEmpty()) {
            throw ValidationException::withMessages(['run' => __('runs.error.nothing_to_retest')]);
        }

        return $this->create($run->project, $user, [
            ...$run->only(['module_id', 'environment', 'device']), 'milestone_id' => self::liveMilestone($run), 'platform' => $run->platform, 'retest_of_id' => $run->id,
            'name' => mb_substr(__('runs.retest_name', ['name' => $run->name ?? $run->key()]), 0, 255),
        ], array_values($cases->map(fn ($id): int => (int) $id)->all()));
    }

    /**
     * Nhân bản lần chạy (đợt 4, tham khảo TestRail): cùng cấu hình, cùng test case đang dùng, cùng người được giao từng mục;
     * kết quả để trống. Khác "chạy lại" ở chỗ lấy mọi mục chứ không chỉ mục hỏng.
     */
    public function duplicate(TestRun $run, User $user): TestRun
    {
        return DB::transaction(function () use ($run, $user): TestRun {
            $assignees = $run->results()->whereHas('testCase', self::inUse(...))->orderBy('id')->pluck('assignee_id', 'test_case_id');

            if ($assignees->isEmpty()) {
                throw ValidationException::withMessages(['run' => __('runs.error.nothing_to_copy')]);
            }

            $copy = $this->create($run->project, $user, [
                ...$run->only(['module_id', 'environment', 'device', 'build', 'note']), 'milestone_id' => self::liveMilestone($run), 'platform' => $run->platform,
                'name' => mb_substr(__('runs.copy_name', ['name' => $run->name ?? $run->key()]), 0, 255),
            ], array_values($assignees->keys()->map(fn ($id): int => (int) $id)->all()));

            $byPerson = [];
            $members = Mentions::members($run->project)->pluck('id')->all(); // người đã rời dự án hay bị khoá: để trống cho người khác nhận

            foreach ($assignees->filter() as $case => $assignee) {
                $byPerson[(int) $assignee][] = (int) $case;
            }

            foreach (array_intersect_key($byPerson, array_flip($members)) as $assignee => $cases) {
                $copy->results()->whereIn('test_case_id', $cases)->update(['assignee_id' => $assignee]);
                $this->notifyAssigned($copy, $user, $assignee, count($cases));
            }

            return $copy;
        });
    }

    /** Mốc release đang ở thùng rác thì lần chạy mới không gắn mốc */
    private static function liveMilestone(TestRun $run): ?int
    {
        return Milestone::query()->whereKey($run->milestone_id)->exists() ? $run->milestone_id : null;
    }

    /**
     * Test case còn dùng: không ở thùng rác, không @Deprecated, như khi tạo lần chạy từ bộ test hay bộ lọc.
     *
     * @param  Builder<TestCase>  $query
     */
    public static function inUse(Builder $query): void
    {
        $query->whereNull('test_cases.deleted_at')->where('is_deprecated', false);
    }

    /** @return array<string, mixed> */
    public function snapshot(TestResult $result): array
    {
        return [
            'result' => $result->result?->value, 'failed_step' => $result->failed_step, 'actual' => $result->actual,
            'note' => $result->note, 'step_results' => $result->step_results,
        ];
    }

    /**
     * Số test case theo kết quả của từng lần chạy.
     *
     * @param  list<int>  $runIds
     * @return array<int, array{pass: int, fail: int, blocked: int, skipped: int, untested: int, total: int}>
     */
    public static function stats(array $runIds): array
    {
        $counts = [];

        foreach (DB::table('test_results')->whereIn('test_run_id', $runIds)->groupBy('test_run_id', 'result')
            ->select(['test_run_id', 'result', DB::raw('count(*) as total')])->get() as $row) {
            $counts[(int) $row->test_run_id][$row->result ?? 'untested'] = (int) $row->total;
        }

        $stats = [];

        foreach ($runIds as $id) {
            $own = $counts[$id] ?? [];
            $stats[$id] = [
                'pass' => $own['pass'] ?? 0, 'fail' => $own['fail'] ?? 0, 'blocked' => $own['blocked'] ?? 0,
                'skipped' => $own['skipped'] ?? 0, 'untested' => $own['untested'] ?? 0, 'total' => array_sum($own),
            ];
        }

        return $stats;
    }

    /**
     * @param  array<string, mixed>  $new
     * @param  array<string, mixed>  $old
     */
    public function log(TestRun $run, User $user, string $event, array $new, array $old = []): void
    {
        activity('test_run')->causedBy($user)->performedOn($run)->event($event)
            ->withChanges(array_filter(['attributes' => $new + array_fill_keys(array_keys($old), null), 'old' => $old]))->log($event);
    }

    /** @param  array<string, mixed>  $data */
    private function checkMilestone(Project $project, array $data): void
    {
        if (($data['milestone_id'] ?? null) !== null && ! Milestone::query()->where('project_id', $project->id)->whereKey($data['milestone_id'])->exists()) {
            throw ValidationException::withMessages(['milestone_id' => __('plans.error.missing')]);
        }
    }

    private function checkAssignee(Project $project, ?int $assigneeId): void
    {
        if ($assigneeId !== null && ! Mentions::members($project)->contains('id', $assigneeId)) {
            throw ValidationException::withMessages(['assignee_id' => __('tickets.error.assignee')]);
        }
    }

    private function notifyAssigned(TestRun $run, User $actor, ?int $assigneeId, int $count): void
    {
        $user = $assigneeId === null || $assigneeId === $actor->id ? null : User::query()->whereNull('disabled_at')->find($assigneeId);

        if ($user?->wantsNotification('run_assigned')) {
            $user->notify(new TestRunNotification($run, $actor, $count));
        }
    }

    /** @param  array<string, mixed>  $data */
    private function checkModule(Project $project, array $data): void
    {
        if (($data['module_id'] ?? null) !== null && ! $project->modules()->whereKey($data['module_id'])->exists()) {
            throw ValidationException::withMessages(['module_id' => __('tickets.error.module')]);
        }
    }
}
