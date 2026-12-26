<?php

namespace App\Policies;

use App\Models\AutomationRun;
use App\Models\ChangeRequest;
use App\Models\Checklist;
use App\Models\Milestone;
use App\Models\ModuleNote;
use App\Models\ProjectDocument;
use App\Models\Requirement;
use App\Models\TestCase;
use App\Models\TestRun;
use App\Models\TestSuite;
use App\Models\User;
use App\Models\WorkItem;

/**
 * Phục hồi từ thùng rác (người dùng chốt 21-12-2026: "ai xoá thì có thể phục hồi"):
 * người đã xoá (mục do AI xoá thì người sở hữu token - deleted_by là người sở hữu), Project Manager
 * (quyền trash.restore_any), Admin (Gate::before). Đã xoá vĩnh viễn thì không ai phục hồi được.
 */
class TrashPolicy
{
    public function restore(User $user, Requirement|TestCase|WorkItem|ModuleNote|ProjectDocument|TestRun|AutomationRun|Milestone|TestSuite|Checklist|ChangeRequest $item): bool
    {
        if ($item->purged_at !== null || $item->deleted_at === null) {
            return false;
        }

        return ($item->deleted_by === $user->id && $user->isMemberOf($item->project_id)) // đã rời dự án thì thôi
            || $user->canInProject($item->project_id, 'trash.restore_any');
    }
}
