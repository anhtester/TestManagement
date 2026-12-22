<?php

namespace App\Models;

use App\Models\Concerns\HasTrash;
use App\Models\Concerns\HasVersions;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Một file Markdown không phải bảng dữ liệu: test plan, hướng dẫn sử dụng, báo cáo phân tích, bản đồ khám phá… Giữ nguyên
 * văn. Đường dẫn trong repo skills là mã của tài liệu, không đổi; đẩy lại cùng đường dẫn là phiên bản mới.
 *
 * @property int $id
 * @property int $project_id
 * @property int|null $module_id null: tài liệu chung của dự án
 * @property string $path
 * @property string|null $title
 * @property string|null $content
 * @property string|null $source_file
 * @property int $version
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property int|null $deleted_by
 * @property CarbonInterface|null $updated_at
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $purged_at
 * @property-read Module|null $module
 */
#[Fillable(['project_id', 'module_id', 'path', 'title', 'content', 'source_file'])]
class ProjectDocument extends Model
{
    use HasTrash, HasVersions, LogsActivity;

    /** Nội dung theo dõi phiên bản */
    public const VERSIONED_FIELDS = ['path', 'title', 'content'];

    /** Còn giữ khi xoá vĩnh viễn */
    public const PURGE_KEEP = ['path'];

    protected function casts(): array
    {
        return ['purged_at' => 'datetime'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        // nội dung đầy đủ nằm ở project_document_versions
        return LogOptions::defaults()->logOnly(['path', 'title', 'version', 'deleted_by', 'purged_at'])
            ->logOnlyDirty()->dontLogEmptyChanges()->useLogName('project_document');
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

    /** @return HasMany<ProjectDocumentVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(ProjectDocumentVersion::class)->orderByDesc('version');
    }

    /** @return BelongsTo<User, $this> */
    public function deletedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }
}
