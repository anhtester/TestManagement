<?php

namespace App\Models;

use App\Enums\TestOutcome;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Kết quả một mục trong một lần rà.
 *
 * @property int $id
 * @property int $checklist_run_id
 * @property int $checklist_item_id
 * @property TestOutcome $result
 * @property string|null $note
 * @property int|null $executed_by
 * @property CarbonInterface|null $executed_at
 */
#[Fillable(['checklist_run_id', 'checklist_item_id', 'result', 'note', 'executed_by', 'executed_at'])]
class ChecklistResult extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['result' => TestOutcome::class, 'executed_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function executor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'executed_by');
    }
}
