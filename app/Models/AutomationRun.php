<?php

namespace App\Models;

use App\Automation\EvidenceStore;
use App\Enums\Platform;
use App\Models\Concerns\HasTrash;
use App\Support\SecureUpload;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Một lần chạy automation trên CI, mã hiển thị CRM-A12. Tách khỏi TestRun: số của automation không cộng vào số chạy tay
 * (hợp đồng báo cáo của repo skills). Ghi qua App\Automation\AutomationService.
 *
 * @property int $id
 * @property int $project_id
 * @property int|null $milestone_id
 * @property int $number
 * @property string|null $external_code
 * @property string $name
 * @property Platform|null $platform
 * @property string $format
 * @property string|null $branch
 * @property string|null $commit
 * @property string|null $build
 * @property string|null $environment
 * @property string|null $ci_url
 * @property string|null $report_url
 * @property string|null $report_path
 * @property int|null $report_size
 * @property CarbonInterface|null $report_at
 * @property CarbonInterface|null $report_pruned_at
 * @property CarbonInterface $started_at
 * @property int $duration_ms
 * @property string $source
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property int|null $deleted_by
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $purged_at
 */
#[Fillable([
    'project_id', 'milestone_id', 'number', 'external_code', 'name', 'platform', 'format', 'branch', 'commit', 'build', 'environment', 'device',
    'ci_url', 'report_url', 'started_at', 'duration_ms', 'source',
])]
class AutomationRun extends Model
{
    use HasTrash, LogsActivity {
        HasTrash::purge as private purgeRun;
    }

    public const VERSIONED_FIELDS = ['branch', 'commit', 'build', 'environment', 'ci_url', 'report_url', 'report_path', 'report_size', 'report_at'];

    public const PURGE_KEEP = ['number', 'external_code', 'platform'];

    protected function casts(): array
    {
        return ['platform' => Platform::class, 'started_at' => 'datetime', 'report_at' => 'datetime', 'report_pruned_at' => 'datetime', 'purged_at' => 'datetime'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['name', 'platform', 'branch', 'build', 'environment', 'external_code', 'milestone_id', 'report_url', 'deleted_by', 'purged_at'])
            ->logOnlyDirty()->dontLogEmptyChanges()->useLogName('automation_run');
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<Milestone, $this> */
    public function milestone(): BelongsTo
    {
        return $this->belongsTo(Milestone::class);
    }

    /** @return HasMany<AutomationResult, $this> */
    public function results(): HasMany
    {
        return $this->hasMany(AutomationResult::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function deletedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    public function key(): string
    {
        return $this->project->code.'-A'.$this->number;
    }

    /**
     * Tìm theo mã (CRM-A12) hoặc mã lần chạy trên CI.
     *
     * @param  Builder<static>  $query
     */
    public function scopeForKey(Builder $query, Project $project, string $key): void
    {
        $number = preg_match('/^'.preg_quote($project->code, '/').'-A(\d{1,9})$/', $key, $m) ? (int) $m[1] : null;

        $query->where('project_id', $project->id)->where(fn ($q) => $q->where('external_code', $key)
            ->when($number !== null, fn ($w) => $w->orWhere('number', $number)));
    }

    /** Xoá vĩnh viễn: bỏ kết quả và file report, giữ mã lần chạy */
    public function purge(): void
    {
        SecureUpload::delete($this->report_path);
        DB::transaction(function (): void {
            EvidenceStore::deleteOf(fn ($q) => $q->whereKey($this->id));
            $this->results()->delete();
            $this->purgeRun();
        });
    }
}
