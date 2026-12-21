<?php

namespace App\Models;

use App\Models\Concerns\PlanItem;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Một lần đổi yêu cầu: ticket nào, requirement nào đổi, test case nào phải xem lại. Tương ứng impact_<TICKET>.md của repo
 * skills (mỗi module một file). Ghi qua App\Changes\ChangeService. Còn mục chưa xử lý là còn mở.
 *
 * @property int $id
 * @property int $project_id
 * @property int|null $module_id
 * @property int|null $work_item_id
 * @property string $code
 * @property string $title
 * @property CarbonInterface|null $changed_on
 * @property string|null $description
 * @property string $source
 * @property string|null $source_file
 * @property int|null $ingest_batch_id
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property int|null $deleted_by
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $purged_at
 */
#[Fillable(['project_id', 'module_id', 'work_item_id', 'code', 'title', 'changed_on', 'description', 'source', 'source_file', 'ingest_batch_id'])]
class ChangeRequest extends Model
{
    use LogsActivity, PlanItem;

    public const VERSIONED_FIELDS = ['description'];

    public const PURGE_KEEP = ['code', 'title'];

    protected $attributes = ['source' => 'web'];

    protected function casts(): array
    {
        return ['changed_on' => 'date', 'purged_at' => 'datetime'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['code', 'title', 'changed_on', 'deleted_by', 'purged_at'])
            ->logOnlyDirty()->dontLogEmptyChanges()->useLogName('change_request');
    }

    /** @return BelongsTo<Module, $this> */
    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class);
    }

    /** @return BelongsTo<WorkItem, $this> */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(WorkItem::class, 'work_item_id');
    }

    /** @return HasMany<ChangeRequestRequirement, $this> */
    public function requirements(): HasMany
    {
        return $this->hasMany(ChangeRequestRequirement::class)->orderBy('id');
    }

    /** @return HasMany<ChangeRequestCase, $this> */
    public function cases(): HasMany
    {
        return $this->hasMany(ChangeRequestCase::class)->orderBy('id');
    }

    public function key(): string
    {
        return $this->code;
    }

    public function displayName(): string
    {
        return $this->title;
    }
}
