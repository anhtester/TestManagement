<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Một lần rà checklist, đúng bảng ký nhận của repo skills: môi trường, build, người thực hiện, ngày.
 *
 * @property int $id
 * @property int $checklist_id
 * @property int|null $milestone_id
 * @property string|null $external_code
 * @property string|null $environment
 * @property string|null $build
 * @property string $status
 * @property CarbonInterface|null $started_at
 * @property CarbonInterface|null $finished_at
 * @property string $source
 * @property int|null $ingest_batch_id
 * @property int|null $created_by
 * @property CarbonInterface|null $created_at
 */
#[Fillable(['checklist_id', 'milestone_id', 'external_code', 'environment', 'build', 'status', 'started_at', 'finished_at', 'source', 'ingest_batch_id', 'created_by'])]
class ChecklistRun extends Model
{
    protected $attributes = ['status' => 'open', 'source' => 'web'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    /** @return BelongsTo<Checklist, $this> */
    public function checklist(): BelongsTo
    {
        return $this->belongsTo(Checklist::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<ChecklistResult, $this> */
    public function results(): HasMany
    {
        return $this->hasMany(ChecklistResult::class);
    }
}
