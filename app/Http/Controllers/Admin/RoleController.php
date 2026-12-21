<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ProjectRole;
use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Services\RolePermissionService;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Vai trò và quyền theo từng vai trò — chỉ Admin hệ thống, áp dụng cho mọi project (docs/PLAN.md mục 9.1).
 * 4 vai trò có sẵn: chỉnh quyền, không đổi tên hay xoá. Vai trò tự tạo: thêm, đổi tên, xoá khi không còn ai giữ.
 */
class RoleController extends Controller
{
    public function __construct(private RolePermissionService $roles) {}

    public function index(Request $request): Response
    {
        $this->adminOnly($request);

        $current = $this->roles->current();
        $counts = $this->roles->memberCounts();

        return Inertia::render('admin/roles', [
            'roles' => $this->roles->all()->map(fn (Role $role) => [
                'id' => $role->id,
                'name' => $role->name,
                'built_in' => $role->isBuiltIn(),
                'label' => $role->label,
                'description' => $role->description,
                'members' => $counts[$role->name] ?? 0,
                'permissions' => $current[$role->name],
                'defaults' => $role->isBuiltIn()
                    ? array_values(array_intersect(ProjectRole::allPermissions(), ProjectRole::from($role->name)->permissions()))
                    : null,
            ]),
            'groups' => ProjectRole::GROUPS,
            'locked' => ProjectRole::LOCKED,
            'dangerous' => ProjectRole::DANGEROUS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->adminOnly($request);
        $data = $this->validated($request, null, ['copy_from' => ['nullable', 'string', Rule::in($this->roles->names())]]);

        $role = $this->roles->create($data['label'], $data['description'] ?? null, $data['copy_from'] ?? null, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.roles.created', ['name' => $data['label']])]);

        // trang mở sẵn vai trò vừa tạo để chọn quyền
        return redirect()->route('admin.roles.index', ['role' => $role->name]);
    }

    public function rename(Request $request, Role $role): RedirectResponse
    {
        $this->adminOnly($request);
        abort_if($role->isBuiltIn(), 422);
        $data = $this->validated($request, $role);

        $this->roles->rename($role, $data['label'], $data['description'] ?? null, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.roles.renamed')]);

        return back();
    }

    public function destroy(Request $request, Role $role): RedirectResponse
    {
        $this->adminOnly($request);
        abort_if($role->isBuiltIn(), 422);
        // còn người giữ mà xoá thì họ mất quyền vào project
        abort_if(($this->roles->memberCounts()[$role->name] ?? 0) > 0, 422, __('admin.roles.in_use'));

        $label = $role->displayName();
        $this->roles->delete($role, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.roles.deleted', ['name' => $label])]);

        return redirect()->route('admin.roles.index');
    }

    /** Lưu quyền của các vai trò có thay đổi: { roles: { qa: ["task.create", …] } } */
    public function update(Request $request): RedirectResponse
    {
        $this->adminOnly($request);

        $data = $request->validate([
            'roles' => ['required', 'array:'.implode(',', $this->roles->names())],
            'roles.*' => ['array'],
            'roles.*.*' => ['string', Rule::in(ProjectRole::allPermissions())],
        ]);

        DB::transaction(function () use ($data, $request): void {
            foreach ($data['roles'] as $name => $permissions) {
                $role = Role::query()->where('name', $name)->where('guard_name', 'web')->firstOrFail();
                $this->roles->update($role, array_values($permissions), $request->user());
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.roles.saved')]);

        return back();
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, string|null>
     */
    private function validated(Request $request, ?Role $except, array $extra = []): array
    {
        // so tên với mọi vai trò khác, kể cả tên có sẵn ở cả hai ngôn ngữ, không phân biệt hoa thường
        $taken = $this->roles->all()->reject(fn (Role $r) => $r->is($except))
            ->flatMap(fn (Role $r) => $r->label !== null ? [$r->label] : [__('roles.'.$r->name, [], 'vi'), __('roles.'.$r->name, [], 'en')])
            ->push('Admin')->map(fn ($label) => Str::lower((string) $label))->all();

        return $request->validate([
            'label' => ['required', 'string', 'max:50', function (string $attribute, mixed $value, Closure $fail) use ($taken): void {
                if (in_array(Str::lower(trim((string) $value)), $taken, true)) {
                    $fail(__('admin.roles.name_taken'));
                }
            }],
            'description' => ['nullable', 'string', 'max:255'],
            ...$extra,
        ]);
    }

    private function adminOnly(Request $request): void
    {
        abort_unless($request->user()->is_admin, 403);
    }
}
