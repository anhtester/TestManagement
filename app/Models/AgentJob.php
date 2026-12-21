<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Một việc giao cho agent từ web: chạy workflow có sẵn trên một lần chạy test. Mã hiển thị CRM-J5, không cấp lại.
 * Mọi thay đổi đi qua App\Runners\JobService.
 *
 * @property int $id
 * @property int $project_id
 * @property int $number
 * @property int $runner_id
 * @property int|null $test_run_id
 * @property int|null $created_by
 * @property int|null $token_id
 * @property string $workflow
 * @property string $agent
 * @property string|null $model
 * @property array<string, string>|null $options
 * @property int $timeout_minutes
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
    'project_id', 'number', 'runner_id', 'test_run_id', 'created_by', 'token_id', 'workflow', 'agent', 'model', 'options', 'timeout_minutes',
    'status', 'error', 'message', 'summary', 'usage', 'event_count', 'started_at', 'heartbeat_at', 'cancel_requested_at', 'cancelled_by', 'finished_at',
])]
class AgentJob extends Model
{
    public const STATUSES = ['queued', 'running', 'done', 'failed', 'cancelled'];

    public const ACTIVE = ['queued', 'running'];

    /** Lý do hỏng runner được báo về */
    public const RUNNER_ERRORS = ['agent_missing', 'not_logged_in', 'usage_limit', 'timeout', 'agent_error', 'refused', 'mcp_failed', 'runner_stopped'];

    /** Mọi lý do hỏng; thêm lý do mới thì thêm chữ jobs.error.* */
    public const ERRORS = [...self::RUNNER_ERRORS, 'runner_lost', 'runner_restarted', 'runner_removed', 'queue_expired', 'no_permission', 'run_closed'];

    protected $attributes = ['status' => 'queued', 'event_count' => 0];

    protected function casts(): array
    {
        return [
            'options' => 'array', 'usage' => 'array', 'started_at' => 'datetime', 'heartbeat_at' => 'datetime',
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

    /** @return HasMany<AgentJobEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(AgentJobEvent::class);
    }

    public function key(): string
    {
        return $this->project->code.'-J'.$this->number;
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE, true);
    }

    /**
     * Công cụ MCP ghi mà token của job dùng được (config/runner.php); không mở bug thì bỏ công cụ mở bug.
     *
     * @return list<string>
     */
    public function writeTools(): array
    {
        $tools = (array) config("runner.workflows.{$this->workflow}.tools", []);

        return array_values(array_diff($tools, ($this->options['open_bugs'] ?? 'yes') === 'no' ? ['tm_create_bug'] : []));
    }
}
