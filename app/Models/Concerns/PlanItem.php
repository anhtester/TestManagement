<?php

namespace App\Models\Concerns;

use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Phần chung của mốc release, bộ test, checklist, change request: thùng rác, project, người tạo. */
trait PlanItem
{
    use HasTrash;

    /** Mã người đọc nhận ra được: hiện ở thùng rác và nhật ký */
    abstract public function key(): string;

    abstract public function displayName(): ?string;

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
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
}
