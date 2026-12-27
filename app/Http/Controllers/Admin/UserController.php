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
use Illuminate\Validation\ValidationException;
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
                'status' => $this->status($u),
                'invited_at' => $u->invited_at?->toIso8601String(),
                'projects' => collect($memberships->get($u->id, []))->groupBy('code')->map(fn ($rows, $code) => [
                    'id' => (int) $rows->first()->id,
                    'code' => $code,
                    'name' => $rows->first()->name,
                    'roles' => $rows->pluck('role')->values(),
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
            'project_id' => ['required', 'integer', Rule::exists('projects', 'id')->whereNull('deleted_at')],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => [Rule::in($this->roles->names())],
            'password' => ['nullable', 'string', Password::default()],
        ]);
        $password = $data['password'] ?? null;

        $project = Project::query()->findOrFail((int) $data['project_id']);
        $user = $this->invitations->createAccount($data['name'], $data['email'], $project, array_values(array_unique($data['roles'])), $request->user(), $password);

        if ($password !== null) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.users.created', ['email' => $user->email])]);

            return back();
        }

        $this->invite($user, $request->user());

        return back();
    }

    /**
     * Đổi vai trò của một người ở nhiều project trong một lần lưu; vai trò để trống là gỡ khỏi project đó. Project không gửi
     * lên thì giữ nguyên, để không gỡ nhầm project vừa được người khác thêm.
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
            $errors = [];

            foreach ($data['projects'] as $i => $row) {
                $project = $projects->get((int) $row['id']);
                $roles = array_values(array_unique($row['roles']));
                sort($roles); // cùng thứ tự với rolesInProject: không đổi gì thì không ghi nhật ký

                if (! in_array(ProjectRole::ProjectManager->value, $roles, true) && $this->members->isLastManager($project, $user)) {
                    $errors["projects.{$i}.roles"] = __('projects.last_manager');
                } elseif ($roles !== $user->rolesInProject($project)) {
                    $this->members->setRoles($project, $user, $roles, $request->user());
                }
            }

            // một project không đổi được thì không ghi project nào
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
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
        abort_if($disable && $user->is_admin && $this->activeAdminCount() <= 1, 422);

        $user->forceFill(['disabled_at' => $disable ? now() : null])->save();
        Inertia::flash('toast', ['type' => 'success', 'message' => __($disable ? 'admin.users.disabled' : 'admin.users.enabled', ['email' => $user->email])]);

        return back();
    }

    public function toggleAdmin(Request $request, User $user): RedirectResponse
    {
        $this->authorize('update', $user);
        abort_if($user->id === $request->user()->id, 422); // không tự gỡ / cấp cho mình
        abort_if($user->is_admin && $this->activeAdminCount() <= 1, 422); // luôn còn ít nhất một Admin

        $user->forceFill(['is_admin' => ! $user->is_admin])->save();
        Inertia::flash('toast', ['type' => 'success', 'message' => __($user->is_admin ? 'admin.users.made_admin' : 'admin.users.removed_admin', ['email' => $user->email])]);

        return back();
    }

    private function activeAdminCount(): int
    {
        return User::query()->where('is_admin', true)->whereNull('disabled_at')->count();
    }

    /**
     * Chọn cả dự án lẫn vai trò thì phải là vai trò trong chính dự án đó. Admin là cờ trên tài khoản, không thuộc dự án nào.
     *
     * @param  Collection<int, \stdClass>  $memberships
     */
    private function inProjectWithRole(User $u, Collection $memberships, string $project, string $role): bool
    {
        if ($role === 'admin') {
            if (! $u->is_admin) {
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
