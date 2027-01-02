<?php

namespace App\Services;

use App\Enums\ProjectRole;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;

/**
 * Vai trò và quyền của từng vai trò (docs/PLAN.md mục 9.1). Bộ quyền đang dùng nằm trong cơ sở dữ liệu
 * (role_has_permissions), Admin chỉnh trên web, áp dụng cho mọi project. App\Enums\ProjectRole chỉ là mặc định
 * ban đầu và nút "Về mặc định". Thêm quyền mới bằng migration thì chỉ cấp riêng quyền đó, không syncPermissions
 * cả bộ: sẽ xoá phần Admin đã chỉnh.
 */
class RolePermissionService
{
    /** Tên trong mã không dùng cho vai trò tự tạo: trùng khoá dịch roles.* */
    private const RESERVED = ['admin', 'view_all'];

    /**
     * Vai trò có sẵn đứng trước theo thứ tự trong enum, rồi tới vai trò tự tạo theo tên.
     *
     * @return Collection<int, Role>
     */
    public function all(): Collection
    {
        $order = array_flip(array_column(ProjectRole::cases(), 'value'));

        return Role::query()->where('guard_name', 'web')->get()
            ->sortBy(fn (Role $r) => sprintf('%03d%s', $order[$r->name] ?? 999, Str::lower((string) $r->label)))
            ->values();
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_values($this->all()->map(fn (Role $r): string => $r->name)->all());
    }

    /**
     * Tên và mô tả của vai trò tự tạo, dạng khoá dịch: mọi chỗ gọi t('roles.<tên>') đều hiện đúng.
     *
     * @return array<string, string>
     */
    public function customLabels(): array
    {
        $labels = [];

        foreach (Role::query()->whereNotNull('label')->get() as $role) {
            $labels['roles.'.$role->name] = (string) $role->label;
            $labels['roles.'.$role->name.'_help'] = (string) $role->description;
        }

        return $labels;
    }

    /**
     * Quyền đang có của mọi vai trò.
     *
     * @return array<string, list<string>>
     */
    public function current(): array
    {
        $rows = DB::table('role_has_permissions')
            ->join('roles', 'roles.id', '=', 'role_has_permissions.role_id')
            ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
            ->get(['roles.name as role', 'permissions.name as permission'])
            ->groupBy('role');

        $current = [];

        foreach ($this->names() as $name) {
            $owned = $rows->get($name)?->pluck('permission')->all() ?? [];
            // giữ thứ tự khai trong enum để so sánh và hiển thị ổn định
            $current[$name] = array_values(array_intersect(ProjectRole::allPermissions(), $owned));
        }

        return $current;
    }

    /**
     * Số người đang giữ từng vai trò (mỗi người đếm một lần dù ở nhiều project).
     *
     * @return array<string, int>
     */
    public function memberCounts(): array
    {
        return DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_type', User::class)->groupBy('roles.name')
            ->selectRaw('roles.name as role, count(distinct model_id) as total')->pluck('total', 'role')
            ->map(fn ($n) => (int) $n)->all();
    }

    /** Tạo vai trò mới, bắt đầu từ bộ quyền của vai trò $from (hoặc chỉ quyền xem project). */
    public function create(string $label, ?string $description, ?string $from, User $by): Role
    {
        return DB::transaction(function () use ($label, $description, $from, $by): Role {
            $role = Role::query()->create([
                'name' => $this->uniqueName($label), 'guard_name' => 'web', 'label' => $label, 'description' => $description,
            ]);
            $this->log($role, 'role_created', $by, ['name' => $label]);
            $this->update($role, $from !== null ? ($this->current()[$from] ?? []) : [], $by);

            return $role;
        });
    }

    /** Đổi tên, mô tả của vai trò tự tạo. Tên trong mã giữ nguyên để nhật ký cũ vẫn khớp. */
    public function rename(Role $role, string $label, ?string $description, User $by): void
    {
        $old = ['name' => $role->label, 'description' => $role->description];
        $new = ['name' => $label, 'description' => $description];

        if ($old === $new) {
            return;
        }

        $role->update(['label' => $label, 'description' => $description]);
        $changed = array_keys(array_diff_assoc($new, $old));
        activity('role')->causedBy($by)->performedOn($role)->event('role_updated')
            ->withChanges(['old' => array_intersect_key($old, array_flip($changed)), 'attributes' => array_intersect_key($new, array_flip($changed))])
            ->withProperties(['role' => $role->name])->log('role_updated');
    }

    /** Xoá vai trò tự tạo khi không còn ai giữ (RoleController chặn trước). */
    public function delete(Role $role, User $by): void
    {
        DB::transaction(function () use ($role, $by): void {
            // ghi tên vào nhật ký vì sau khi xoá không tra lại được
            $this->log($role, 'role_deleted', $by, ['name' => $role->label]);
            $role->delete();
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Lưu bộ quyền mới của một vai trò. Quyền khoá (ProjectRole::LOCKED) giữ nguyên, gửi khác cũng bỏ qua;
     * có quyền thao tác trên requirement / test case thì luôn kèm quyền xem.
     *
     * @param  list<string>  $permissions
     */
    public function update(Role $role, array $permissions, User $by): void
    {
        $wanted = [...$role->lockedPermissions(), ...array_diff($permissions, ProjectRole::LOCKED)];

        foreach (['requirement', 'test_case'] as $area) {
            if (collect($wanted)->contains(fn (string $p) => str_starts_with($p, $area.'.'))) {
                $wanted[] = $area.'.view';
            }
        }

        $next = array_values(array_intersect(ProjectRole::allPermissions(), $wanted));

        DB::transaction(function () use ($role, $next, $by): void {
            $before = $this->current()[$role->name] ?? [];
            $granted = array_values(array_diff($next, $before));
            $revoked = array_values(array_diff($before, $next));

            if ($granted === [] && $revoked === []) {
                return;
            }

            $role->syncPermissions($next);
            $this->log($role, 'role_permissions_changed', $by, array_filter(['granted' => $granted, 'revoked' => $revoked]));
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** @param  array<string, mixed>  $properties */
    private function log(Role $role, string $event, User $by, array $properties): void
    {
        activity('role')->causedBy($by)->performedOn($role)->event($event)
            ->withProperties(['role' => $role->name, ...$properties])->log($event);
    }

    /** "Người duyệt" → nguoi_duyet; trùng thì thêm số */
    private function uniqueName(string $label): string
    {
        $base = Str::slug($label, '_') ?: 'role';
        $taken = [...self::RESERVED, ...$this->names()];
        $name = $base;

        // đuôi _help là khoá dịch mô tả của vai trò khác
        for ($i = 2; in_array($name, $taken, true) || str_ends_with($name, '_help'); $i++) {
            $name = "{$base}_{$i}";
        }

        return $name;
    }
}
