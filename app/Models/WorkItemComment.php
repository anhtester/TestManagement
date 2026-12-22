<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Comment của ticket. Xoá là xoá mềm; nội dung cũ khi sửa, xoá nằm trong audit log của ticket.
 *
 * @property int $id
 * @property int $work_item_id
 * @property int|null $parent_id comment cha khi đây là một trả lời (chỉ hai cấp)
 * @property int|null $user_id
 * @property string|null $body
 * @property string $source
 * @property string|null $agent
 * @property int|null $ingest_batch_id
 * @property CarbonInterface|null $edited_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $deleted_at
 */
#[Fillable(['work_item_id', 'parent_id', 'user_id', 'body', 'source', 'agent', 'ingest_batch_id', 'edited_at', 'deleted_by'])]
class WorkItemComment extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return ['edited_at' => 'datetime'];
    }

    /** @return BelongsTo<WorkItem, $this> */
    public function workItem(): BelongsTo
    {
        return $this->belongsTo(WorkItem::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return MorphMany<Attachment, $this> */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable')->orderBy('id');
    }
}
