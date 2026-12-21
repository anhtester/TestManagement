<?php

namespace App\Models;

use App\Models\Concerns\HasTrash;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Ticket: Epic, Story, Task, Subtask, Bug (docs/PLAN.md mục 4.1, 5.1). Story là gốc của requirement.
 * Bảng có từ giai đoạn 1 vì requirements.story_id trỏ vào đây; màn hình ticket, Kanban làm ở giai đoạn 3.
 *
 * @property int $id
 * @property int $project_id
 * @property int $number
 * @property string $type
 * @property string|null $external_code
 * @property string|null $title
 * @property int|null $module_id
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property int|null $deleted_by
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $purged_at
 */
#[Fillable([
    'project_id', 'number', 'type', 'parent_id', 'module_id', 'external_code', 'title', 'description',
    'status', 'priority', 'assignee_id', 'reporter_id', 'due_date', 'sort_order', 'source', 'ingest_batch_id',
])]
class WorkItem extends Model
{
    use HasTrash, LogsActivity;

    public const VERSIONED_FIELDS = ['title', 'description', 'external_code', 'status', 'priority', 'due_date'];

    public const PURGE_KEEP = ['number', 'type', 'external_code', 'status'];

    protected function casts(): array
    {
        return ['due_date' => 'date', 'resolved_at' => 'datetime', 'purged_at' => 'datetime'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['type', 'title', 'status', 'priority', 'assignee_id', 'parent_id', 'due_date', 'deleted_by', 'purged_at'])
            ->logOnlyDirty()->dontLogEmptyChanges()->useLogName('work_item');
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return HasMany<Requirement, $this> */
    public function requirements(): HasMany
    {
        return $this->hasMany(Requirement::class, 'story_id');
    }

    /** @return BelongsTo<User, $this> */
    public function deletedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    public function key(): string
    {
        return $this->project->code.'-'.$this->number;
    }
}
