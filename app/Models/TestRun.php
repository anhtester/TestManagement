<?php

namespace App\Models;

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
 * Một lần chạy test trên một nền tảng (run_<timestamp> của repo skills). Mã hiển thị CRM-R12, không cấp lại.
 * Tạo, chấm kết quả đi qua App\TestRuns\TestRunService.
 *
 * @property int $id
 * @property int $project_id
 * @property int $number
 * @property string|null $external_code
 * @property int|null $module_id
 * @property int|null $milestone_id
 * @property int|null $retest_of_id
 * @property string|null $name
 * @property Platform $platform
 * @property string $status
 * @property string|null $environment
 * @property string|null $build
 * @property string|null $device
 * @property string|null $executor
 * @property string|null $note
 * @property CarbonInterface|null $started_at
 * @property CarbonInterface|null $finished_at
 * @property string $source
 * @property int|null $ingest_batch_id
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property int|null $deleted_by
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $purged_at
 */
#[Fillable([
    'project_id', 'number', 'external_code', 'module_id', 'milestone_id', 'retest_of_id', 'name', 'platform', 'status', 'environment', 'build',
    'device', 'executor', 'note', 'started_at', 'finished_at', 'source', 'ingest_batch_id',
])]
class TestRun extends Model
{
    use HasTrash, LogsActivity {
        HasTrash::purge as private purgeRun;
    }

    public const VERSIONED_FIELDS = ['name', 'environment', 'build', 'device', 'executor', 'note'];

    public const PURGE_KEEP = ['number', 'external_code', 'platform', 'status'];

    protected $attributes = ['status' => 'open', 'source' => 'web'];

    protected function casts(): array
    {
        return ['platform' => Platform::class, 'started_at' => 'datetime', 'finished_at' => 'datetime', 'purged_at' => 'datetime'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'platform', 'status', 'environment', 'build', 'device', 'note', 'external_code', 'deleted_by', 'purged_at'])
            ->logOnlyDirty()->dontLogEmptyChanges()->useLogName('test_run');
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<Module, $this> */
    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class);
    }

    /** @return BelongsTo<Milestone, $this> */
    public function milestone(): BelongsTo
    {
        return $this->belongsTo(Milestone::class);
    }

    /** @return BelongsTo<TestRun, $this> */
    public function retestOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'retest_of_id');
    }

    /** @return HasMany<TestResult, $this> */
    public function results(): HasMany
    {
        return $this->hasMany(TestResult::class);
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

    /** @return BelongsTo<IngestBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(IngestBatch::class, 'ingest_batch_id');
    }

    public function key(): string
    {
        return $this->project->code.'-R'.$this->number;
    }

    /**
     * Tìm theo mã (CRM-R12) hoặc mã của repo skills (run_1787215085).
     *
     * @param  Builder<static>  $query
     */
    public function scopeForKey(Builder $query, Project $project, string $key): void
    {
        $number = preg_match('/^'.preg_quote($project->code, '/').'-R(\d{1,9})$/', $key, $m) ? (int) $m[1] : null;

        $query->where('project_id', $project->id)->where(fn ($q) => $q->where('external_code', $key)
            ->when($number !== null, fn ($w) => $w->orWhere('number', $number)));
    }

    /** Xoá vĩnh viễn: bỏ kết quả và evidence, giữ mã lần chạy. Bug đã mở từ lần chạy chỉ mất liên kết. */
    public function purge(): void
    {
        $files = DB::transaction(function (): array {
            $attachments = Attachment::withTrashed()->where('attachable_type', TestResult::class)->whereIn('attachable_id', $this->results()->select('id'))->get();
            $files = $attachments->pluck('path')->all();
            Attachment::withTrashed()->whereKey($attachments->modelKeys())->forceDelete();
            $this->results()->delete();
            $this->purgeRun();

            return $files;
        });

        foreach ($files as $path) {
            SecureUpload::delete($path);
        }
    }
}
