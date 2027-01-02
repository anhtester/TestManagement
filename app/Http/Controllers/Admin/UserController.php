<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ProjectRole;
use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\User;
use App\Services\InvitationService;
use App\Services\MembershipService;
use App\Services\RolePermissionService;
use App\Support\Search;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Quản lý tài khoản - chỉ Admin hệ thống (docs/PLAN.md mục 9.1): tạo tài khoản theo từng project, đặt sẵn mật khẩu để
 * dùng ngay hoặc để trống và gửi email mời,
 * đổi vai trò ở từng project, gửi lại lời mời, khoá / mở khoá (khoá thay cho xoá), cấp / gỡ Admin (luôn còn ít nhất một Admin).
 */
class UserController extends Controller
{
    /** Giá trị của ô lọc Dự án: tài khoản chưa vào dự án nào (mã dự án thật luôn viết hoa) */
    private const NO_PROJECT = 'none';

    public function __construct(private InvitationService $invitations, private RolePermissionService $roles, private MembershipService $members) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', User::class);

        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['active', 'invited', 'disabled'])],
            'project' => ['nullable', 'string', 'max:50'],
            'role' => ['nullable', 'string', 'max:100'],
        ]);
        $filters = ['q' => $data['q'] ?? '', 'status' => $data['status'] ?? '', 'project' => $data['project'] ?? '', 'role' => $data['role'] ?? ''];

        $memberships = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->join('projects', 'projects.id', '=', 'model_has_roles.project_id')
            ->where('model_has_roles.model_type', User::class)
            ->whereNull('projects.deleted_at')
            ->get(['model_has_roles.model_id as user_id', 'projects.id', 'projects.code', 'projects.name', 'roles.name as role'])
            ->groupBy('user_id');
        $managers = $memberships->flatten(1)->where('role', ProjectRole::ProjectManager->value)->countBy('id');

        // so bằng PHP như mọi ô tìm người: "dang" ra "Đặng", "%" và "_" là chữ thường
        $words = Search::words($filters['q']);
        $users = User::query()->orderByDesc('is_admin')->orderBy('name')->get()
            ->filter(fn (User $u) => Search::matches($words, $u->name, $u->email)
                && ($filters['status'] === '' || $this->status($u) === $filters['status'])
                && $this->inProjectWithRole($u, collect($memberships->get($u->id, [])), $filters['project'], $filters['role']))
            ->values();

        return Inertia::render('admin/users', [
            'filters' => $filters,
            'users' => $users->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'avatar' => $u->avatar,
                'is_admin' => $u->is_admin,
                'can_view_all' => $u->can_view_all,
                'status' => $this->status($u),
                'invited_at' => $u->invited_at?->toIso8601String(),
                'projects' => collect($memberships->get($u->id, []))->groupBy('code')->map(fn ($rows, $code) => [
                    'id' => (int) $rows->first()->id,
                    'code' => $code,
                    'name' => $rows->first()->name,
                    'roles' => $rows->pluck('role')->values(),
                    'last_manager' => $rows->contains('role', ProjectRole::ProjectManager->value) && $managers[$rows->first()->id] === 1,
                ])->values(),
                'is_self' => $u->id === $request->user()->id,
            ]),
            'projects' => Project::query()->orderBy('code')->get(['id', 'code', 'name']),
            'roles' => $this->roles->names(),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', User::class);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class)],
            // không bắt buộc: có người không thuộc dự án nào (ví dụ CEO), hoặc thêm vào dự án sau
            'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')->whereNull('deleted_at')],
            'roles' => ['required_with:project_id', 'array'],
            'roles.*' => [Rule::in($this->roles->names())],
            'password' => ['nullable', 'string', Password::default()],
            'can_view_all' => ['boolean'],
        ]);
        $password = $data['password'] ?? null;

        $project = isset($data['project_id']) ? Project::query()->findOrFail((int) $data['project_id']) : null;
        $roles = $project === null ? [] : array_values(array_unique($data['roles']));
        $user = $this->invitations->createAccount($data['name'], $data['email'], $project, $roles, $request->user(), $password, $request->boolean('can_view_all'));

        if ($password !== null) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.users.created', ['email' => $user->email])]);

            return back();
        }

        $this->invite($user, $request->user());

        return back();
    }

    /**
     * Đổi vai trò của một người ở nhiều project trong một lần lưu; vai trò để trống là gỡ khỏi project đó. Project không gửi
     * lên thì giữ nguyên, để không gỡ nhầm project vừa được người khác thêm. Gỡ được cả Project Manager cuối cùng: Admin vẫn
     * quản lý được project đó.
     */
    public function updateProjects(Request $request, User $user): RedirectResponse
    {
        $this->authorize('update', $user);
        $data = $request->validate([
            'projects' => ['required', 'array', 'min:1'],
            'projects.*.id' => ['required', 'integer', 'distinct', Rule::exists('projects', 'id')->whereNull('deleted_at')],
            'projects.*.roles' => ['present', 'array'],
            'projects.*.roles.*' => [Rule::in($this->roles->names())],
        ]);
        $projects = Project::query()->findMany(array_column($data['projects'], 'id'))->keyBy('id');

        DB::transaction(function () use ($data, $projects, $user, $request): void {
            foreach ($data['projects'] as $row) {
                $project = $projects->get((int) $row['id']);
                $roles = array_values(array_unique($row['roles']));
                sort($roles); // cùng thứ tự với rolesInProject: không đổi gì thì không ghi nhật ký

                if ($roles !== $user->rolesInProject($project)) {
                    $this->members->setRoles($project, $user, $roles, $request->user());
                }
            }
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => __('projects.member_updated', ['name' => $user->name])]);

        return back();
    }

    public function resendInvitation(Request $request, User $user): RedirectResponse
    {
        $this->authorize('update', $user);
        abort_if($user->invitation_accepted_at !== null || $user->invited_at === null, 422);

        $this->invite($user, $request->user());

        return back();
    }

    private function invite(User $user, User $by): void
    {
        $sent = $this->invitations->send($user, $by);
        Inertia::flash('toast', $sent
            ? ['type' => 'success', 'message' => __('admin.users.invited', ['email' => $user->email])]
            : ['type' => 'error', 'message' => __('admin.users.invite_failed', ['email' => $user->email])]);
    }

    public function toggleDisabled(Request $request, User $user): RedirectResponse
    {
        $this->authorize('update', $user);
        abort_if($user->id === $request->user()->id, 422); // không tự khoá mình

        $disable = $user->disabled_at === null;
        abort_if($disable && $user->is_admin && $this->lastAdmin($user), 422);

        $user->forceFill(['disabled_at' => $disable ? now() : null])->save();
        Inertia::flash('toast', ['type' => 'success', 'message' => __($disable ? 'admin.users.disabled' : 'admin.users.enabled', ['email' => $user->email])]);

        return back();
    }

    public function toggleAdmin(Request $request, User $user): RedirectResponse
    {
        $this->authorize('update', $user);
        abort_if($user->id === $request->user()->id, 422); // không tự gỡ / cấp cho mình
        abort_if($user->is_admin && $this->lastAdmin($user), 422); // luôn còn ít nhất một Admin

        // Admin đã xem được hết: bỏ quyền xem mọi dự án, để sau này gỡ Admin thì không còn sót quyền nào
        $user->forceFill(['is_admin' => ! $user->is_admin, 'can_view_all' => false])->save();
        Inertia::flash('toast', ['type' => 'success', 'message' => __($user->is_admin ? 'admin.users.made_admin' : 'admin.users.removed_admin', ['email' => $user->email])]);

        return back();
    }

    /** Cấp, gỡ quyền xem mọi dự án. Admin vốn xem được hết nên không cần */
    public function viewAll(Request $request, User $user): RedirectResponse
    {
        $this->authorize('update', $user);
        $allowed = (bool) $request->validate(['allowed' => ['required', 'boolean']])['allowed'];
        abort_if($user->is_admin, 422);

        $user->forceFill(['can_view_all' => $allowed])->save();
        Inertia::flash('toast', ['type' => 'success', 'message' => __($allowed ? 'admin.users.granted_view_all' : 'admin.users.revoked_view_all', ['email' => $user->email])]);

        return back();
    }

    /** Ngoài người này không còn Admin nào đăng nhập được */
    private function lastAdmin(User $user): bool
    {
        return User::activeAdmins()->whereKeyNot($user->id)->doesntExist();
    }

    /**
     * Chọn cả dự án lẫn vai trò thì phải là vai trò trong chính dự án đó. Admin, xem mọi dự án là cờ trên tài khoản, không thuộc dự án nào.
     *
     * @param  Collection<int, \stdClass>  $memberships
     */
    private function inProjectWithRole(User $u, Collection $memberships, string $project, string $role): bool
    {
        if ($role === 'admin' || $role === 'view_all') {
            if (! ($role === 'admin' ? $u->is_admin : $u->can_view_all)) {
                return false;
            }
            $role = '';
        }
        if ($project === self::NO_PROJECT) {
            return $role === '' && $memberships->isEmpty();
        }

        return ($project === '' && $role === '')
            || $memberships->contains(fn ($m) => ($project === '' || $m->code === $project) && ($role === '' || $m->role === $role));
    }

    private function status(User $u): string
    {
        return match (true) {
            $u->disabled_at !== null => 'disabled',
            $u->invited_at !== null && $u->invitation_accepted_at === null => 'invited',
            default => 'active',
        };
    }
}
