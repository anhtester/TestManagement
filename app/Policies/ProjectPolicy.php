<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\User;
use App\Settings\GeneralSettings;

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
        return $user->canView($project);
    }

    /** Tham gia project (Admin qua Gate::before): mọi yêu cầu ghi đều cần, kiểm ở EnsureProjectMember. Người chỉ xem mọi dự án thì không. */
    public function participate(User $user, Project $project): bool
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

    /** Mời người chưa có tài khoản vào dự án (tạo tài khoản, gửi email mời): Admin; Project Manager khi Admin cho phép */
    public function inviteMembers(User $user, Project $project): bool
    {
        return GeneralSettings::managersInvite() && $this->manageMembers($user, $project);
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

    /** Lần chạy hiện nội dung test case nên theo quyền xem test case */
    public function viewRuns(User $user, Project $project): bool
    {
        return $user->canInProject($project, 'test_case.view');
    }

    /** Tạo lần chạy, phân công, chấm kết quả, tải evidence */
    public function manageRuns(User $user, Project $project): bool
    {
        return $user->canInProject($project, 'test_run.manage') && $this->viewRuns($user, $project);
    }

    /** Báo cáo gộp requirement với kết quả chạy nên cần xem được cả hai */
    public function viewReports(User $user, Project $project): bool
    {
        return $this->viewRequirements($user, $project) && $this->viewRuns($user, $project);
    }

    /** Mốc release, tiêu chí exit, bộ test, checklist */
    public function managePlans(User $user, Project $project): bool
    {
        return $user->canInProject($project, 'plan.manage') && $this->viewRuns($user, $project);
    }

    /** Quyết định go / no-go, duyệt ngoại lệ cho tiêu chí chưa đạt */
    public function decideRelease(User $user, Project $project): bool
    {
        return $user->canInProject($project, 'release.decide') && $this->viewRuns($user, $project);
    }

    /** Đăng ký runner trên máy của mình */
    public function manageRunners(User $user, Project $project): bool
    {
        return $user->canInProject($project, 'runner.manage');
    }

    /** Giao lần chạy cho agent: agent ghi kết quả bằng quyền của người giao nên phải có cả quyền chấm kết quả */
    public function runJobs(User $user, Project $project): bool
    {
        return $this->manageRunners($user, $project) && $this->manageRuns($user, $project);
    }

    /** Xem hội thoại Chat AI của dự án: agent làm trên repo test case nên cần xem được test case */
    public function viewChats(User $user, Project $project): bool
    {
        return $user->canInProject($project, 'test_case.view');
    }

    /** Ra lệnh cho agent trên repo skills qua GitHub (docs/AI-CHAT.md) */
    public function chatAi(User $user, Project $project): bool
    {
        return $user->canInProject($project, 'ai.chat') && $this->viewChats($user, $project);
    }

    public function editRequirements(User $user, Project $project): bool
    {
        return $user->canInProject($project, 'requirement.edit');
    }

    public function deleteRequirements(User $user, Project $project): bool
    {
        return $user->canInProject($project, 'requirement.delete');
    }

    /** Tạo, sửa, gắn @Deprecated test case ngay trên web */
    public function editTestCases(User $user, Project $project): bool
    {
        return $user->canInProject($project, 'test_case.edit');
    }

    public function deleteTestCases(User $user, Project $project): bool
    {
        return $user->canInProject($project, 'test_case.delete');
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

    /** Nhập requirement, test case, kết quả chạy hoặc bug; từng loại kiểm quyền riêng ở IngestService */
    public function import(User $user, Project $project): bool
    {
        foreach (['requirement.import', 'test_case.import', 'test_run.manage', 'bug.edit', 'plan.manage'] as $permission) {
            if ($user->canInProject($project, $permission)) {
                return true;
            }
        }

        return false;
    }

    /** Xem cả thùng rác của project và phục hồi mọi mục */
    public function manageTrash(User $user, Project $project): bool
    {
        return $user->canInProject($project, 'trash.restore_any');
    }

    /** Xoá vĩnh viễn trước hạn 30 ngày, dọn sạch thùng rác: chỉ Project Manager (và Admin), không bật được cho vai trò khác */
    public function purgeTrash(User $user, Project $project): bool
    {
        return $user->canInProject($project, 'project.manage');
    }
}
