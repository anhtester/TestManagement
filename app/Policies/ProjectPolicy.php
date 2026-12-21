<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\User;

/**
 * Quyền trên project (docs/PLAN.md mục 9.1). Admin hệ thống vượt mọi kiểm tra (Gate::before).
 * Tạo, xoá project và chỉ định Project Manager: chỉ Admin.
 */
class ProjectPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Project $project): bool
    {
        return $user->isMemberOf($project);
    }

    public function create(User $user): bool
    {
        return false; // chỉ Admin
    }

    public function update(User $user, Project $project): bool
    {
        return $user->canInProject($project, 'project.manage');
    }

    public function delete(User $user, Project $project): bool
    {
        return false; // chỉ Admin
    }

    public function manageModules(User $user, Project $project): bool
    {
        return $user->canInProject($project, 'module.manage');
    }

    /** Gán thành viên (Dev, BA, QA), đổi vai trò, bật / tắt quyền chi tiết */
    public function manageMembers(User $user, Project $project): bool
    {
        return $user->canInProject($project, 'member.manage');
    }

    /** Chỉ định / gỡ Project Manager: chỉ Admin */
    public function assignManager(User $user, Project $project): bool
    {
        return false;
    }

    public function viewAudit(User $user, Project $project): bool
    {
        return $user->canInProject($project, 'audit.view');
    }

    public function viewRequirements(User $user, Project $project): bool
    {
        return $user->canInProject($project, 'requirement.view');
    }

    public function viewTestCases(User $user, Project $project): bool
    {
        return $user->canInProject($project, 'test_case.view');
    }

    public function editRequirements(User $user, Project $project): bool
    {
        return $user->canInProject($project, 'requirement.edit');
    }

    public function reviewTestCases(User $user, Project $project): bool
    {
        return $user->canInProject($project, 'test_case.review');
    }

    /** Tạo token API / MCP của mình */
    public function createToken(User $user, Project $project): bool
    {
        return $user->canInProject($project, 'token.create');
    }

    /** Đánh dấu token tin cậy, xem và thu hồi token của người khác */
    public function trustToken(User $user, Project $project): bool
    {
        return $user->canInProject($project, 'token.trust');
    }

    /** Duyệt, từ chối lô đang chờ */
    public function reviewBatches(User $user, Project $project): bool
    {
        return $user->canInProject($project, 'batch.review');
    }

    /** Nhập requirement hoặc test case (file, API / MCP) */
    public function import(User $user, Project $project): bool
    {
        return $user->canInProject($project, 'requirement.import') || $user->canInProject($project, 'test_case.import');
    }

    /** Xem cả thùng rác của project và phục hồi mọi mục */
    public function manageTrash(User $user, Project $project): bool
    {
        return $user->canInProject($project, 'trash.restore_any');
    }
}
