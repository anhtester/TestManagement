<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Kết quả một test của script automation. tc_key là testId = TC ID; trống là test không gắn test case nào.
 *
 * @property int $id
 * @property int $automation_run_id
 * @property int|null $ingest_batch_id
 * @property string|null $tc_key
 * @property string $test_hash
 * @property string $title
 * @property string|null $file
 * @property string|null $variant
 * @property string $result
 * @property int $retries
 * @property bool $is_flaky
 * @property int $duration_ms
 * @property string|null $error
 * @property string|null $params
 * @property string|null $failure_type
 * @property string|null $step
 * @property string|null $trace
 */
#[Fillable(['automation_run_id', 'ingest_batch_id', 'tc_key', 'test_hash', 'title', 'file', 'variant', 'params', 'result', 'failure_type', 'retries', 'is_flaky', 'duration_ms', 'error', 'step', 'trace'])]
class AutomationResult extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['is_flaky' => 'boolean'];
    }

    /** @return BelongsTo<AutomationRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(AutomationRun::class, 'automation_run_id');
    }

    /** @return MorphMany<Attachment, $this> */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable')->orderBy('id');
    }
}
