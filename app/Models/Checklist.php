<?php

namespace App\Models;

use App\Enums\Platform;
use App\Models\Concerns\PlanItem;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Checklist rà nhanh, mã CL-<loại>_<ngày> như repo skills. Là ảnh chụp: tạo xong không sửa mục nào, mỗi lần rà là một
 * ChecklistRun. Ghi qua App\Planning\ChecklistService.
 *
 * @property int $id
 * @property int $project_id
 * @property int|null $module_id
 * @property string $code
 * @property Platform $platform
 * @property string $type
 * @property string $title
 * @property string|null $scope
 * @property string $source
 * @property string|null $source_file
 * @property int|null $ingest_batch_id
 * @property int|null $created_by
 * @property int|null $deleted_by
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $purged_at
 */
#[Fillable(['project_id', 'module_id', 'code', 'platform', 'type', 'title', 'scope', 'source', 'source_file', 'ingest_batch_id'])]
class Checklist extends Model
{
    use LogsActivity, PlanItem;

    public const TYPES = ['smoke', 'post_hotfix', 'regression', 'release'];

    public const VERSIONED_FIELDS = ['scope'];

    public const PURGE_KEEP = ['code', 'platform', 'type', 'title'];

    protected $attributes = ['source' => 'web'];

    protected function casts(): array
    {
        return ['platform' => Platform::class, 'purged_at' => 'datetime'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['code', 'title', 'platform', 'deleted_by', 'purged_at'])
            ->logOnlyDirty()->dontLogEmptyChanges()->useLogName('checklist');
    }

    /** @return BelongsTo<Module, $this> */
    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class);
    }

    /** @return HasMany<ChecklistItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(ChecklistItem::class)->orderBy('no');
    }

    /** @return HasMany<ChecklistRun, $this> */
    public function runs(): HasMany
    {
        return $this->hasMany(ChecklistRun::class);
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
