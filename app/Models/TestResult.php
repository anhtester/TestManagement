<?php

namespace App\Models;

use App\Enums\TestOutcome;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Một test case trong một lần chạy; result trống là chưa chạy. Lịch sử chấm nằm ở audit log của lần chạy.
 *
 * @property int $id
 * @property int $test_run_id
 * @property int $test_case_id
 * @property int|null $test_case_version
 * @property TestOutcome|null $result
 * @property string|null $failed_step
 * @property string|null $actual
 * @property string|null $note
 * @property array<string, string>|null $step_results
 * @property int|null $assignee_id
 * @property int|null $executed_by
 * @property CarbonInterface|null $executed_at
 * @property int|null $duration_seconds
 * @property string $source
 * @property string|null $agent
 */
#[Fillable([
    'test_run_id', 'test_case_id', 'test_case_version', 'result', 'failed_step', 'actual', 'note', 'step_results',
    'assignee_id', 'executed_by', 'executed_at', 'source', 'agent',
])]
class TestResult extends Model
{
    protected $attributes = ['source' => 'web'];

    protected function casts(): array
    {
        return ['result' => TestOutcome::class, 'step_results' => 'array', 'executed_at' => 'datetime'];
    }

    /** @return BelongsTo<TestRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(TestRun::class, 'test_run_id');
    }

    /** @return BelongsTo<TestCase, $this> */
    public function testCase(): BelongsTo
    {
        return $this->belongsTo(TestCase::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    /** @return BelongsTo<User, $this> */
    public function executor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'executed_by');
    }

    /** @return MorphMany<Attachment, $this> */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable')->orderBy('id');
    }
}
