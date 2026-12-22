<?php

namespace App\Enums;

/**
 * Vai trò trong từng project (spatie/laravel-permission, team = project). Admin là cờ users.is_admin,
 * vượt mọi kiểm tra quyền. Ma trận quyền: docs/PLAN.md mục 9.1.
 * permissions() là bộ MẶC ĐỊNH; bộ đang dùng nằm trong cơ sở dữ liệu, Admin chỉnh ở Quản trị → Vai trò và quyền
 * (RolePermissionService::current()).
 * Quyền "◐" (chỉ mục mình tạo / được giao) không có tên riêng: policy so created_by, assignee_id, deleted_by.
 */
enum ProjectRole: string
{
    case ProjectManager = 'project_manager';
    case Qa = 'qa';
    case Developer = 'developer';
    case Ba = 'ba';

    /**
     * Quyền xem: đi theo vai trò, PM không bật / tắt riêng cho từng người (docs/PLAN.md mục 11, câu 20).
     * Admin tắt được quyền xem requirement, test case của cả vai trò (người dùng chốt 21-12-2026).
     */
    public const VIEW = ['project.view', 'requirement.view', 'test_case.view'];

    /**
     * Quyền không đổi được theo vai trò: đã là thành viên thì luôn thấy project; quản lý project và thành viên
     * thuộc riêng Project Manager, để mỗi project luôn có người quản lý và không ai tự nâng quyền cho nhau.
     */
    public const LOCKED = ['project.view', 'project.manage', 'member.manage'];

    /** Quyền cần cân nhắc khi cấp: xoá dữ liệu, đụng tới việc của người khác, bỏ bước duyệt. Màn hình tô đỏ. */
    public const DANGEROUS = [
        'epic_story.delete', 'task.delete_any', 'bug.delete', 'comment.moderate',
        'requirement.delete', 'test_case.delete', 'token.trust', 'batch.revert_any', 'ai.chat',
    ];

    /** Nhóm quyền trên màn Vai trò và quyền (nhãn: perm.group.*) */
    public const GROUPS = [
        'project' => ['project.view', 'project.manage', 'module.manage', 'member.manage'],
        'ticket' => [
            'epic_story.edit', 'epic_story.delete', 'task.create', 'task.edit_any', 'task.delete_any',
            'bug.create', 'bug.edit', 'bug.close', 'bug.delete',
            'work_item.transition_any', 'comment.create', 'comment.moderate',
        ],
        'requirement' => ['requirement.view', 'requirement.edit', 'requirement.import', 'requirement.delete'],
        'test_case' => ['test_case.view', 'test_case.edit', 'test_case.import', 'test_case.delete', 'test_case.review'],
        'execution' => ['test_run.manage', 'runner.manage', 'plan.manage', 'release.decide'],
        'ai' => ['token.create', 'token.trust', 'batch.review', 'batch.revert_any', 'ai.chat'],
        'control' => ['audit.view', 'trash.restore_any'],
    ];

    /** @return list<string> */
    public function permissions(): array
    {
        $common = [...self::VIEW, 'task.create', 'bug.create', 'comment.create', 'token.create'];

        return match ($this) {
            self::ProjectManager => self::allPermissions(),
            self::Qa => [
                ...$common, 'work_item.transition_any', 'bug.edit', 'bug.close', 'bug.delete',
                'requirement.edit', 'requirement.import', 'requirement.delete',
                'test_case.edit', 'test_case.import', 'test_case.delete', 'test_case.review',
                'test_run.manage', 'runner.manage', 'plan.manage', 'ai.chat',
            ],
            self::Developer => $common,
            self::Ba => [
                ...$common, 'epic_story.edit', 'work_item.transition_any',
                'requirement.edit', 'requirement.import', 'requirement.delete', 'test_case.review', 'ai.chat',
            ],
        };
    }

    /**
     * Toàn bộ quyền trong project (= quyền của PM).
     *
     * @return list<string>
     */
    public static function allPermissions(): array
    {
        return [
            ...self::VIEW,
            'project.manage', 'module.manage', 'member.manage',
            'epic_story.edit', 'epic_story.delete',
            'task.create', 'task.edit_any', 'task.delete_any',
            'bug.create', 'bug.edit', 'bug.close', 'bug.delete',
            'work_item.transition_any', 'comment.create', 'comment.moderate',
            'requirement.edit', 'requirement.import', 'requirement.delete',
            'test_case.edit', 'test_case.import', 'test_case.delete', 'test_case.review',
            'test_run.manage', 'runner.manage', 'plan.manage', 'release.decide', 'token.create', 'token.trust',
            'batch.review', 'batch.revert_any', 'ai.chat', 'audit.view', 'trash.restore_any',
        ];
    }

    /**
     * Quyền PM bật / tắt được cho thành viên: mọi quyền trừ quyền xem và quyền quản lý dành riêng cho PM.
     *
     * @return list<string>
     */
    public static function adjustable(): array
    {
        return array_values(array_diff(self::allPermissions(), self::VIEW, self::LOCKED));
    }
}
