<?php

namespace App\Models;

use App\Enums\Platform;
use App\Enums\Resolution;
use App\Enums\Severity;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Phần riêng của ticket loại Bug (docs/PLAN.md mục 5.1). Ghi qua WorkItemService, audit log nằm ở ticket.
 *
 * @property int $work_item_id
 * @property Severity|null $severity
 * @property Resolution|null $resolution
 * @property int|null $test_case_id
 * @property int|null $test_run_id
 * @property int|null $test_result_id
 * @property Platform|null $platform
 * @property string|null $environment
 * @property string|null $build
 * @property string|null $steps
 * @property string|null $expected
 * @property string|null $actual
 * @property CarbonInterface|null $found_on
 * @property int|null $confirmed_by
 * @property CarbonInterface|null $confirmed_at
 */
#[Fillable([
    'work_item_id', 'severity', 'resolution', 'test_case_id', 'test_run_id', 'test_result_id', 'platform', 'environment', 'build',
    'steps', 'expected', 'actual', 'found_on', 'confirmed_by', 'confirmed_at',
])]
class BugDetail extends Model
{
    protected $primaryKey = 'work_item_id';

    public $incrementing = false;

    protected function casts(): array
    {
        return [
            'severity' => Severity::class, 'resolution' => Resolution::class, 'platform' => Platform::class,
            'found_on' => 'date:Y-m-d', 'confirmed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<TestCase, $this> */
    public function testCase(): BelongsTo
    {
        return $this->belongsTo(TestCase::class);
    }

    /** @return BelongsTo<TestRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(TestRun::class, 'test_run_id');
    }

    /** @return BelongsTo<TestResult, $this> */
    public function testResult(): BelongsTo
    {
        return $this->belongsTo(TestResult::class);
    }

    /** @return BelongsTo<User, $this> */
    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }
}
