<?php

namespace App\Models;

use App\Enums\RequirementStatus;
use App\Models\Concerns\HasTrash;
use App\Models\Concerns\HasVersions;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * REQ-<MODULE>-nn. REQ ID duy nhất trong project, không bao giờ cấp lại.
 *
 * @property int $id
 * @property int $project_id
 * @property int $module_id
 * @property string $req_id
 * @property RequirementStatus $status
 * @property array<string, string>|null $extra cột tài liệu có mà hệ thống chưa biết
 * @property int $version
 * @property string|null $title
 * @property list<string>|null $platforms
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property int|null $deleted_by
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $purged_at
 */
#[Fillable(['project_id', 'module_id', 'story_id', 'req_id', 'title', 'description', 'acceptance_criteria', 'status', 'status_note', 'source', 'platforms', 'source_file', 'extra'])]
class Requirement extends Model
{
    use HasTrash, HasVersions, LogsActivity;

    /** Nội dung theo dõi phiên bản */
    public const VERSIONED_FIELDS = ['req_id', 'story_id', 'title', 'description', 'acceptance_criteria', 'status', 'status_note', 'source', 'platforms', 'extra'];

    /** Còn giữ khi xoá vĩnh viễn */
    public const PURGE_KEEP = ['req_id', 'status'];

    /** Có sẵn ngay khi tạo, để phiên bản đầu tiên ghi đủ giá trị và hoàn tác về được */
    protected $attributes = ['status' => 'active'];

    protected function casts(): array
    {
        return [
            'status' => RequirementStatus::class,
            'platforms' => 'array',
            'extra' => 'array',
            'purged_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        // nội dung đầy đủ nằm ở requirement_versions; nhật ký chỉ ghi các trường nhận diện
        return LogOptions::defaults()->logOnly(['req_id', 'status', 'version', 'deleted_by', 'purged_at'])
            ->logOnlyDirty()->dontLogEmptyChanges()->useLogName('requirement');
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

    /**
     * Story (ticket gốc) mà requirement thuộc về
     *
     * @return BelongsTo<WorkItem, $this>
     */
    public function story(): BelongsTo
    {
        return $this->belongsTo(WorkItem::class, 'story_id');
    }

    /** @return BelongsToMany<TestCase, $this> */
    public function testCases(): BelongsToMany
    {
        return $this->belongsToMany(TestCase::class);
    }

    /** @return HasMany<RequirementVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(RequirementVersion::class)->orderByDesc('version');
    }

    /** @return BelongsTo<User, $this> */
    public function deletedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }
}
