<?php

namespace App\Enums;

/**
 * Vai trò trong từng project (spatie/laravel-permission, team = project). Admin là cờ users.is_admin,
 * vượt mọi kiểm tra quyền. Ma trận quyền: docs/PLAN.md mục 9.1 (đề xuất, người dùng chốt bộ vai trò 21-12-2026).
 * Quyền "◐" (chỉ mục mình tạo / được giao) không có tên riêng: policy so created_by, assignee_id, deleted_by.
 */
enum ProjectRole: string
{
    case ProjectManager = 'project_manager';
    case Qa = 'qa';
    case Developer = 'developer';
    case Ba = 'ba';

    /** Quyền xem mà mọi thành viên đều có; PM không tắt được (docs/PLAN.md mục 11, câu 20). */
    public const VIEW = ['project.view', 'requirement.view', 'test_case.view'];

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
                'test_run.manage', 'runner.manage',
            ],
            self::Developer => $common,
            self::Ba => [
                ...$common, 'epic_story.edit', 'work_item.transition_any',
                'requirement.edit', 'requirement.import', 'requirement.delete', 'test_case.review',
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
            'test_run.manage', 'runner.manage', 'token.create', 'token.trust',
            'batch.review', 'batch.revert_any', 'audit.view', 'trash.restore_any',
        ];
    }

    /**
     * Quyền PM bật / tắt được cho thành viên: mọi quyền trừ quyền xem và quyền quản lý dành riêng cho PM.
     *
     * @return list<string>
     */
    public static function adjustable(): array
    {
        return array_values(array_diff(self::allPermissions(), [...self::VIEW, 'member.manage', 'project.manage']));
    }
}
