<?php

namespace App\Models;

use App\Enums\RetestResult;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Một lần retest của bug. Chỉ thêm, không sửa: đó là bằng chứng tại thời điểm chạy lại.
 *
 * @property int $id
 * @property int $work_item_id
 * @property int|null $test_result_id
 * @property RetestResult $result
 * @property string|null $build
 * @property string|null $note
 * @property CarbonInterface $retested_on
 * @property int|null $retested_by
 * @property string|null $agent
 * @property string|null $fingerprint
 * @property int|null $ingest_batch_id
 */
#[Fillable(['work_item_id', 'test_result_id', 'result', 'build', 'note', 'retested_on', 'retested_by', 'agent', 'fingerprint', 'ingest_batch_id'])]
class BugRetest extends Model
{
    protected function casts(): array
    {
        return ['result' => RetestResult::class, 'retested_on' => 'date:Y-m-d'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'retested_by');
    }

    /** @return BelongsTo<TestResult, $this> */
    public function testResult(): BelongsTo
    {
        return $this->belongsTo(TestResult::class);
    }
}
