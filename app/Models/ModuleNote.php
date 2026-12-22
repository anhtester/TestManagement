<?php

namespace App\Models;

use App\Enums\NoteLevel;
use App\Enums\NoteStatus;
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
 * AMB-<MODULE>-nn (điểm chưa rõ trong yêu cầu, chờ PO / BA trả lời) và RISK-<MODULE>-nn (rủi ro cần chú ý khi test).
 * Mã đánh số riêng từng module, không đổi và không cấp lại, như REQ ID. AMB đã trả lời vẫn giữ, để biết quyết định
 * đến từ đâu.
 *
 * @property int $id
 * @property int $project_id
 * @property int $module_id
 * @property string $kind ambiguity | risk
 * @property string $code
 * @property string|null $title
 * @property NoteLevel|null $level
 * @property NoteStatus|null $status
 * @property int $version
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property int|null $deleted_by
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $purged_at
 */
#[Fillable(['project_id', 'module_id', 'kind', 'code', 'title', 'impact', 'level', 'assumption', 'status', 'status_note', 'conclusion', 'description', 'mitigation', 'source_file'])]
class ModuleNote extends Model
{
    use HasTrash, HasVersions, LogsActivity;

    public const KINDS = ['ambiguity', 'risk'];

    /** Nội dung theo dõi phiên bản */
    public const VERSIONED_FIELDS = ['kind', 'code', 'title', 'impact', 'level', 'assumption', 'status', 'status_note', 'conclusion', 'description', 'mitigation'];

    /** Còn giữ khi xoá vĩnh viễn */
    public const PURGE_KEEP = ['kind', 'code'];

    protected function casts(): array
    {
        return ['level' => NoteLevel::class, 'status' => NoteStatus::class, 'purged_at' => 'datetime'];
    }

    /**
     * Người được nhờ trả lời (chỉ dùng cho AMB). Trường quản lý, không phải nội dung: không tạo phiên bản.
     *
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        // nội dung đầy đủ nằm ở module_note_versions; nhật ký chỉ ghi các trường nhận diện
        return LogOptions::defaults()->logOnly(['code', 'status', 'assignee_id', 'version', 'deleted_by', 'purged_at'])
            ->logOnlyDirty()->dontLogEmptyChanges()->useLogName('module_note');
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

    /** @return HasMany<ModuleNoteVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(ModuleNoteVersion::class)->orderByDesc('version');
    }

    /** @return BelongsTo<User, $this> */
    public function deletedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }
}
