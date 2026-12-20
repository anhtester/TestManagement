<?php

use App\Enums\ProjectRole;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Vai trò dùng chung cho mọi project (role.project_id = null) và quyền của từng vai trò
 * (App\Enums\ProjectRole). Gán vai trò cho thành viên thì kèm project_id ở model_has_roles.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (ProjectRole::allPermissions() as $name) {
            Permission::findOrCreate($name, 'web');
        }

        foreach (ProjectRole::cases() as $role) {
            Role::findOrCreate($role->value, 'web')->syncPermissions($role->permissions());
        }
    }

    public function down(): void
    {
        Role::query()->whereIn('name', array_column(ProjectRole::cases(), 'value'))->delete();
        Permission::query()->whereIn('name', ProjectRole::allPermissions())->delete();
    }
};
