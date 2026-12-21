<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Liên kết ticket: source "blocks / relates / duplicates" target. Chiều ngược suy ra khi hiển thị.
 *
 * @property int $id
 * @property int $source_id
 * @property int $target_id
 * @property string $type
 */
#[Fillable(['source_id', 'target_id', 'type', 'created_by', 'created_at'])]
class WorkItemLink extends Model
{
    public const TYPES = ['blocks', 'relates', 'duplicates'];

    public $timestamps = false;

    /** @return BelongsTo<WorkItem, $this> */
    public function source(): BelongsTo
    {
        return $this->belongsTo(WorkItem::class, 'source_id');
    }

    /** @return BelongsTo<WorkItem, $this> */
    public function target(): BelongsTo
    {
        return $this->belongsTo(WorkItem::class, 'target_id');
    }
}
