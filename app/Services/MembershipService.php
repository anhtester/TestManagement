<?php

namespace App\Services;

use App\Enums\ProjectRole;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Thành viên và quyền trong project (docs/PLAN.md mục 9.1). Mọi thay đổi vào audit log: ai làm, cho ai,
 * project nào, trước và sau. Bật thêm quyền: model_has_permissions (project_id); tắt bớt: member_permission_denials.
 */
class MembershipService
{
    public function __construct(private RolePermissionService $roles) {}

    /** @param  list<string>  $roles */
    public function setRoles(Project $project, User $user, array $roles, ?User $by): void
    {
        $before = $user->rolesInProject($project);
        $this->inProject($project, function () use ($user, $roles): void {
            $user->syncRoles(array_map(fn ($r) => Role::findByName($r, 'web'), $roles));
        });

        if ($roles === []) {
            // gỡ khỏi project: bỏ luôn quyền ghi đè
            $this->resetPermissions($project, $user, null, log: false);
        }

        if ($before !== $roles) {
            activity('member')->causedBy($by)->performedOn($project)->event($roles === [] ? 'member_removed' : ($before === [] ? 'member_added' : 'member_roles_changed'))
                ->withProperties(['user_id' => $user->id, 'email' => $user->email, 'old' => $before, 'attributes' => $roles])
                ->log('member');
        }
    }

    /**
     * Quyền của thành viên: mặc định theo vai trò, cộng / trừ ghi đè.
     *
     * @return array<string, array{default: bool, effective: bool}>
     */
    public function permissionMatrix(Project $project, User $user): array
    {
        // theo bộ quyền Admin đang đặt cho vai trò, không phải mặc định trong mã
        $current = $this->roles->current();
        $defaults = collect($user->rolesInProject($project))->flatMap(fn ($r) => $current[$r] ?? [])->unique()->all();
        $granted = $this->granted($project, $user);
        $denied = DB::table('member_permission_denials')->where(['project_id' => $project->id, 'user_id' => $user->id])->pluck('permission')->all();

        return collect(ProjectRole::adjustable())->mapWithKeys(function ($perm) use ($defaults, $granted, $denied) {
            $default = in_array($perm, $defaults, true);

            return [$perm => [
                'default' => $default,
                'effective' => ! in_array($perm, $denied, true) && ($default || in_array($perm, $granted, true)),
            ]];
        })->all();
    }

    /** PM bật / tắt một quyền cho thành viên (ghi đè vai trò). */
    public function setPermission(Project $project, User $user, string $permission, bool $allowed, ?User $by): void
    {
        $matrix = $this->permissionMatrix($project, $user);
        abort_unless(isset($matrix[$permission]), 422);
        $before = $matrix[$permission]['effective'];
        $default = $matrix[$permission]['default'];

        DB::table('member_permission_denials')->where(['project_id' => $project->id, 'user_id' => $user->id, 'permission' => $permission])->delete();
        $this->inProject($project, fn () => $user->revokePermissionTo(Permission::findByName($permission, 'web')));

        if ($allowed && ! $default) {
            $this->inProject($project, fn () => $user->givePermissionTo(Permission::findByName($permission, 'web')));
        } elseif (! $allowed && $default) {
            DB::table('member_permission_denials')->insert([
                'project_id' => $project->id, 'user_id' => $user->id, 'permission' => $permission,
                'created_by' => $by?->id, 'created_at' => now(),
            ]);
        }

        $this->keepViewRights($project, $user);

        if ($before !== $allowed) {
            activity('member')->causedBy($by)->performedOn($project)->event('permission_changed')
                ->withProperties(['user_id' => $user->id, 'email' => $user->email, 'permission' => $permission, 'old' => $before, 'attributes' => $allowed])
                ->log('member');
        }
    }

    /** Được bật riêng một quyền thao tác trên requirement, test case thì kèm quyền xem, như quyền của vai trò (RolePermissionService::update) */
    private function keepViewRights(Project $project, User $user): void
    {
        $granted = $this->granted($project, $user);

        foreach (['requirement', 'test_case'] as $area) {
            $view = "{$area}.view";
            $needs = collect($granted)->contains(fn (string $p): bool => $p !== $view && str_starts_with($p, "{$area}."));

            if ($needs !== in_array($view, $granted, true)) {
                $this->inProject($project, fn () => $needs ? $user->givePermissionTo(Permission::findByName($view, 'web')) : $user->revokePermissionTo(Permission::findByName($view, 'web')));
            }
        }
    }

    /** Về mặc định của vai trò: bỏ mọi ghi đè. */
    public function resetPermissions(Project $project, User $user, ?User $by, bool $log = true): void
    {
        DB::table('member_permission_denials')->where(['project_id' => $project->id, 'user_id' => $user->id])->delete();
        $this->inProject($project, fn () => $user->syncPermissions([]));

        if ($log) {
            activity('member')->causedBy($by)->performedOn($project)->event('permissions_reset')
                ->withProperties(['user_id' => $user->id, 'email' => $user->email])->log('member');
        }
    }

    /** @return list<string> */
    private function granted(Project $project, User $user): array
    {
        return array_values(DB::table('model_has_permissions')
            ->join('permissions', 'permissions.id', '=', 'model_has_permissions.permission_id')
            ->where(['model_type' => User::class, 'model_id' => $user->id, 'model_has_permissions.project_id' => $project->id])
            ->pluck('permissions.name')
            ->map(fn ($name): string => (string) $name)->all());
    }

    private function inProject(Project $project, callable $callback): void
    {
        $registrar = app(PermissionRegistrar::class);
        $previous = $registrar->getPermissionsTeamId();
        $registrar->setPermissionsTeamId($project->id);

        try {
            $callback();
        } finally {
            $registrar->setPermissionsTeamId($previous);
            $registrar->forgetCachedPermissions();
        }
    }
}
