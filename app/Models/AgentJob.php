<?php

namespace App\Models;

use App\TestRuns\TestRunService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;

/**
 * Một việc giao cho agent từ web: chạy workflow có sẵn trên một lần chạy test. Mã hiển thị CRM-J5, không cấp lại.
 * Mọi thay đổi đi qua App\Runners\JobService.
 *
 * @property int $id
 * @property int $project_id
 * @property int $number
 * @property int $runner_id
 * @property int|null $test_run_id
 * @property list<int>|null $result_ids mục được chọn chạy, kể cả đã có kết quả; null là mọi mục chưa có kết quả
 * @property int|null $work_item_id
 * @property int|null $module_id
 * @property string|null $platform
 * @property int|null $created_by
 * @property int|null $token_id
 * @property string $workflow
 * @property string $agent
 * @property string|null $model
 * @property array<string, string>|null $options
 * @property int $timeout_minutes
 * @property string $on_limit hết hạn mức thì: next (tự chuyển tài khoản kế tiếp) | stop
 * @property int|null $previous_id job hết hạn mức mà job này làm tiếp
 * @property string $status
 * @property string|null $error
 * @property string|null $message
 * @property string|null $summary
 * @property array<string, int|float>|null $usage
 * @property int $event_count
 * @property CarbonInterface|null $started_at
 * @property CarbonInterface|null $heartbeat_at
 * @property CarbonInterface|null $cancel_requested_at
 * @property int|null $cancelled_by
 * @property CarbonInterface|null $finished_at
 * @property CarbonInterface|null $created_at
 * @property Project $project
 * @property Runner $runner
 */
#[Fillable([
    'project_id', 'number', 'runner_id', 'test_run_id', 'result_ids', 'work_item_id', 'module_id', 'platform', 'created_by', 'token_id', 'workflow', 'agent', 'model', 'options', 'timeout_minutes', 'on_limit', 'previous_id',
    'status', 'error', 'message', 'summary', 'usage', 'event_count', 'started_at', 'heartbeat_at', 'cancel_requested_at', 'cancelled_by', 'finished_at',
])]
class AgentJob extends Model
{
    public const STATUSES = ['queued', 'running', 'done', 'failed', 'cancelled'];

    public const ACTIVE = ['queued', 'running'];

    /** Tài khoản AI hết hạn mức thì làm gì; giá trị đầu là mặc định */
    public const ON_LIMIT = ['next', 'stop'];

    /** Lý do hỏng runner được báo về */
    public const RUNNER_ERRORS = ['agent_missing', 'not_logged_in', 'usage_limit', 'timeout', 'agent_error', 'refused', 'mcp_failed', 'runner_stopped'];

    /** Mọi lý do hỏng; thêm lý do mới thì thêm chữ jobs.error.* */
    public const ERRORS = [...self::RUNNER_ERRORS, 'runner_lost', 'runner_restarted', 'runner_removed', 'queue_expired', 'no_permission', 'account_mode', 'run_closed', 'target_gone', 'no_result'];

    protected $attributes = ['status' => 'queued', 'event_count' => 0, 'on_limit' => 'stop'];

    protected function casts(): array
    {
        return [
            'result_ids' => 'array', 'options' => 'array', 'usage' => 'array', 'started_at' => 'datetime', 'heartbeat_at' => 'datetime',
            'cancel_requested_at' => 'datetime', 'finished_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<Runner, $this> */
    public function runner(): BelongsTo
    {
        return $this->belongsTo(Runner::class);
    }

    /** @return BelongsTo<TestRun, $this> */
    public function testRun(): BelongsTo
    {
        return $this->belongsTo(TestRun::class);
    }

    /** @return BelongsTo<WorkItem, $this> */
    public function workItem(): BelongsTo
    {
        return $this->belongsTo(WorkItem::class);
    }

    /** @return BelongsTo<Module, $this> */
    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /** @return BelongsTo<ApiToken, $this> */
    public function token(): BelongsTo
    {
        return $this->belongsTo(ApiToken::class, 'token_id');
    }

    /** @return BelongsTo<AgentJob, $this> */
    public function previous(): BelongsTo
    {
        return $this->belongsTo(self::class, 'previous_id');
    }

    /** @return HasOne<AgentJob, $this> */
    public function next(): HasOne
    {
        return $this->hasOne(self::class, 'previous_id');
    }

    /** @return HasMany<AgentJobEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(AgentJobEvent::class);
    }

    public function key(): string
    {
        return $this->project->code.'-J'.$this->number;
    }

    /**
     * Job làm trên cái gì: lần chạy, bug hoặc test case của một module; null khi mục đó đã bị xoá.
     *
     * @return array{type: 'run'|'bug'|'module', key: string, name: string|null, platform: string|null, case?: string|null}|null
     */
    public function target(string $code): ?array
    {
        return match (true) {
            $this->testRun !== null => ['type' => 'run', 'key' => "{$code}-R{$this->testRun->number}", 'name' => $this->testRun->name, 'platform' => $this->testRun->platform->value, 'case' => $this->onlyCase()],
            $this->workItem !== null => ['type' => 'bug', 'key' => "{$code}-{$this->workItem->number}", 'name' => $this->workItem->title, 'platform' => $this->platform],
            $this->module !== null => ['type' => 'module', 'key' => $this->module->prefix, 'name' => $this->module->name, 'platform' => $this->platform],
            default => null,
        };
    }

    /** TC ID khi job chỉ chạy đúng một test case */
    private function onlyCase(): ?string
    {
        return count($this->result_ids ?? []) === 1 ? TestResult::query()->with('testCase')->find($this->result_ids[0])?->testCase?->tc_id : null;
    }

    /**
     * Các mục của lần chạy mà job này còn phải chạy. Mục được chọn có thể đã có kết quả từ trước, nên "xong" là do chính token
     * của job ghi, không phải do đang có kết quả.
     *
     * @return list<int>
     */
    public function pendingResultIds(): array
    {
        if ($this->test_run_id === null) {
            return [];
        }

        // test case vào thùng rác hay Deprecated giữa chừng: agent không ghi được nữa nên không còn là việc phải làm
        $query = TestResult::query()->where('test_run_id', $this->test_run_id)->whereHas('testCase', TestRunService::inUse(...));

        if ($this->result_ids === null) {
            $query->whereNull('result');
        } else {
            $query->whereIn('id', $this->result_ids)->whereNotIn('id', $this->recorded());
        }

        return array_values(array_map(intval(...), $query->orderBy('id')->pluck('id')->all()));
    }

    /** Số mục job này đã ghi kết quả; job chạy các mục được chọn thì chỉ tính các mục đó */
    public function recordedCount(): int
    {
        return $this->recorded()->count();
    }

    /** @return Collection<int, int> */
    private function recorded(): Collection
    {
        return $this->token_id === null ? collect() : IngestBatchItem::query()->where('entity_type', 'test_result')->whereIn('result', ['created', 'updated'])
            ->whereIn('ingest_batch_id', IngestBatch::query()->where('token_id', $this->token_id)->select('id'))
            ->when($this->result_ids !== null, fn ($q) => $q->whereIn('entity_id', $this->result_ids))->distinct()->pluck('entity_id');
    }

    /** Model người giao đã chọn. Runner báo về tên đầy đủ (claude-haiku-5-5): đổi lại thành lựa chọn trong danh sách (haiku). */
    public function pickedModel(): ?string
    {
        return collect((array) config("runner.agents.{$this->agent}"))->first(fn (string $name): bool => in_array($name, explode('-', (string) $this->model), true));
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE, true);
    }

    /**
     * Công cụ MCP ghi mà token của job dùng được (config/runner.php); chọn không mở bug, không tạo task thì bỏ công cụ đó.
     *
     * @return list<string>
     */
    public function writeTools(): array
    {
        $tools = (array) config("runner.workflows.{$this->workflow}.tools", []);

        $refused = array_filter(['open_bugs' => 'tm_create_bug', 'open_task' => 'tm_create_work_item'], fn (string $option) => ($this->options[$option] ?? 'yes') === 'no', ARRAY_FILTER_USE_KEY);

        return array_values(array_diff($tools, $refused));
    }
}
