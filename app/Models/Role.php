<?php

namespace App\Models;

use App\Enums\ProjectRole;
use Spatie\Permission\Models\Role as SpatieRole;

/**
 * Vai trò trong project: 4 vai trò có sẵn (App\Enums\ProjectRole) và vai trò Admin tự tạo.
 *
 * @property int $id
 * @property string $name
 * @property string|null $label
 * @property string|null $description
 */
class Role extends SpatieRole
{
    public function isBuiltIn(): bool
    {
        return ProjectRole::tryFrom($this->name) !== null;
    }

    /** Tên hiển thị: vai trò có sẵn theo ngôn ngữ, vai trò tự tạo giữ nguyên chữ Admin đặt */
    public function displayName(): string
    {
        return $this->label ?? (string) __('roles.'.$this->name);
    }

    /**
     * Quyền không bật / tắt được của vai trò này (luôn có).
     *
     * @return list<string>
     */
    public function lockedPermissions(): array
    {
        $defaults = ProjectRole::tryFrom($this->name)?->permissions() ?? ['project.view'];

        return array_values(array_intersect(ProjectRole::LOCKED, $defaults));
    }
}
