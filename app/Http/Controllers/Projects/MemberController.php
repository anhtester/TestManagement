<?php

namespace App\Http\Controllers\Projects;

use App\Enums\ProjectRole;
use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\User;
use App\Services\InvitationService;
use App\Services\MembershipService;
use App\Services\RolePermissionService;
use App\Support\Search;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Thành viên project (docs/PLAN.md mục 9.1): PM gán người đã có tài khoản với vai trò Developer, BA, QA và
 * bật / tắt từng quyền. PM không gán vai trò PM (chỉ Admin), không cấp quyền mình không có, không sửa quyền của mình.
 */
class MemberController extends Controller
{
    private const MAX_INVITES = 20;

    public function __construct(private MembershipService $members, private RolePermissionService $roles, private InvitationService $invitations) {}

    public function index(Request $request, Project $project): Response
    {
        $this->authorize('view', $project);
        $user = $request->user();
        $canManage = $user->can('manageMembers', $project);
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['active', 'disabled'])],
        ]);
        $filters = ['q' => $data['q'] ?? '', 'role' => $data['role'] ?? '', 'status' => $data['status'] ?? ''];
        $words = Search::words($filters['q']);

        $all = $project->members()->orderBy('users.name')->get()->groupBy('id');
        $members = $all->filter(fn ($rows) => Search::matches($words, $rows->first()->name, $rows->first()->email)
            && ($filters['role'] === '' || $rows->contains('project_role', $filters['role']))
            && ($filters['status'] === '' || ($rows->first()->disabled_at !== null) === ($filters['status'] === 'disabled'))
        )->map(function ($rows) use ($project, $canManage, $user) {
            $member = $rows->first();

            return [
                'id' => $member->id,
                'name' => $member->name,
                'email' => $member->email,
                'avatar' => $member->avatar,
                'job_title' => $member->job_title,
                'disabled' => $member->disabled_at !== null,
                'invited' => self::waiting($member),
                'roles' => $rows->pluck('project_role')->sort()->values(),
                // grantable: không cấp được quyền mà chính người cấp không có
                'permissions' => $canManage ? collect($this->members->permissionMatrix($project, $member))
                    ->map(fn (array $state, string $permission) => [...$state, 'grantable' => $user->canInProject($project, $permission)]) : null,
            ];
        })->values();

        return Inertia::render('projects/members', [
            'project' => ProjectController::projectProps($project),
            'can' => ProjectController::abilities($user, $project),
            'filters' => $filters,
            'members' => $members,
            'roles' => $this->roles->names(),
            'permissions' => ProjectRole::adjustable(),
            'candidates' => $canManage
                // trừ mọi thành viên, kể cả người đang bị bộ lọc ẩn
                ? User::query()->whereNull('disabled_at')->whereNotIn('id', $all->keys())->orderBy('name')->get(['id', 'name', 'email'])
                : [],
            'canInvite' => $user->can('inviteMembers', $project),
            'me' => $user->id,
        ]);
    }

    public function store(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('manageMembers', $project);
        $data = $request->validate([
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')->whereNull('disabled_at')],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => [Rule::in($this->assignableRoles($request->user(), $project))],
        ]);

        $member = User::query()->findOrFail((int) $data['user_id']);
        abort_if($member->isMemberOf($project), 422);
        $this->members->setRoles($project, $member, array_values(array_unique($data['roles'])), $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('projects.member_added', ['name' => $member->name])]);

        return back();
    }

    /**
     * Mời bằng email, nhiều người một lần. Đã có tài khoản thì vào dự án luôn và nhận email báo; chưa có thì tạo tài khoản và gửi
     * link đặt mật khẩu, việc này chỉ Admin làm được trừ khi Admin cho phép Project Manager (Cài đặt chung).
     */
    public function invite(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('manageMembers', $project);
        $by = $request->user();
        $data = $request->validate([
            'emails' => ['required', 'string', 'max:5000'],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => [Rule::in($this->assignableRoles($by, $project))],
        ]);
        $roles = array_values(array_unique($data['roles']));
        $emails = array_values(array_unique(array_filter(array_map(fn (string $e): string => Str::lower(trim($e, " \t<>")), preg_split('/[\s,;]+/', $data['emails']) ?: []))));
        $bad = array_filter($emails, fn (string $e): bool => filter_var($e, FILTER_VALIDATE_EMAIL) === false || strlen($e) > 255);
        self::refuse($emails === [] || $bad !== [], 'projects.invite_bad', $bad);
        self::refuse(count($emails) > self::MAX_INVITES, 'projects.invite_too_many', [(string) self::MAX_INVITES]);

        $known = User::query()->whereIn('email', $emails)->get()->keyBy('email');
        self::refuse(($off = $known->filter(fn (User $u): bool => $u->disabled_at !== null)->keys()->all()) !== [], 'projects.invite_disabled', $off);
        $new = array_values(array_diff($emails, $known->keys()->all()));
        // kiểm hết rồi mới ghi: không để nửa số người đã vào, nửa còn lại báo lỗi
        self::refuse($new !== [] && ! $by->can('inviteMembers', $project), 'projects.invite_admin_only', $new);
        [$added, $unsent] = [0, []];

        foreach ($known as $user) {
            if (! $user->isMemberOf($project)) {
                $this->members->setRoles($project, $user, $roles, $by);
                self::waiting($user) ? $this->invitations->send($user, $by, $project) : $this->invitations->notifyAdded($user, $project, $by);
                $added++;
            }
        }

        foreach ($new as $email) {
            // người được mời sửa tên ở Hồ sơ
            $user = $this->invitations->createAccount(Str::title(trim((string) preg_replace('/[._+-]+/', ' ', Str::before($email, '@'))) ?: $email), $email, $project, $roles, $by);

            if (! $this->invitations->send($user, $by, $project)) {
                $unsent[] = $email;
            }
        }

        Inertia::flash('toast', match (true) {
            $unsent !== [] => ['type' => 'error', 'message' => __('projects.invite_unsent', ['emails' => implode(', ', $unsent)])],
            $added + count($new) === 0 => ['type' => 'warning', 'message' => __('projects.invite_already')],
            default => ['type' => 'success', 'message' => __(match (true) {
                $new === [] => 'projects.invited_added',
                $added === 0 => 'projects.invited_sent',
                default => 'projects.invited_both',
            }, ['added' => $added, 'sent' => count($new)])],
        });

        return back();
    }

    /** Gửi lại lời mời cho thành viên chưa đặt mật khẩu; link cũ hết hiệu lực */
    public function resend(Request $request, Project $project, User $member): RedirectResponse
    {
        $this->authorize('inviteMembers', $project);
        abort_unless($member->isMemberOf($project), 404);
        abort_unless(self::waiting($member) && ! $member->is_admin && $member->disabled_at === null, 422);
        $sent = $this->invitations->send($member, $request->user(), $project);
        Inertia::flash('toast', $sent
            ? ['type' => 'success', 'message' => __('admin.users.invited', ['email' => $member->email])]
            : ['type' => 'error', 'message' => __('projects.invite_unsent', ['emails' => $member->email])]);

        return back();
    }

    public function update(Request $request, Project $project, User $member): RedirectResponse
    {
        $this->guardTarget($request, $project, $member);
        $data = $request->validate([
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => [Rule::in($this->assignableRoles($request->user(), $project))],
        ]);

        $this->members->setRoles($project, $member, array_values(array_unique($data['roles'])), $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('projects.member_updated', ['name' => $member->name])]);

        return back();
    }

    public function destroy(Request $request, Project $project, User $member): RedirectResponse
    {
        $this->guardTarget($request, $project, $member);
        $this->members->setRoles($project, $member, [], $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('projects.member_removed', ['name' => $member->name])]);

        return back();
    }

    public function permission(Request $request, Project $project, User $member): RedirectResponse
    {
        $this->guardTarget($request, $project, $member);
        $data = $request->validate([
            'permission' => ['required', Rule::in(ProjectRole::adjustable())],
            'allowed' => ['required', 'boolean'],
        ]);

        // không cấp quyền mà chính người cấp không có
        abort_if($data['allowed'] && ! $request->user()->canInProject($project, $data['permission']), 403);

        $this->members->setPermission($project, $member, $data['permission'], (bool) $data['allowed'], $request->user());

        return back();
    }

    public function resetPermissions(Request $request, Project $project, User $member): RedirectResponse
    {
        $this->guardTarget($request, $project, $member);
        $this->members->resetPermissions($project, $member, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('projects.permissions_reset', ['name' => $member->name])]);

        return back();
    }

    /**
     * PM gán mọi vai trò trừ Project Manager; Admin gán cả Project Manager.
     *
     * @return list<string>
     */
    private function assignableRoles(User $user, Project $project): array
    {
        $roles = $this->roles->names();

        return $user->can('assignManager', $project)
            ? $roles
            : array_values(array_diff($roles, [ProjectRole::ProjectManager->value]));
    }

    /** Đã gửi lời mời mà chưa đặt mật khẩu */
    private static function waiting(User $user): bool
    {
        return $user->invited_at !== null && $user->invitation_accepted_at === null;
    }

    /** @param  array<int, string>  $values */
    private static function refuse(bool $when, string $message, array $values): void
    {
        if ($when) {
            throw ValidationException::withMessages(['emails' => __($message, ['values' => implode(', ', $values)])]);
        }
    }

    /** PM không sửa chính mình và không động tới PM khác; Admin thì được (nhưng không bỏ PM cuối cùng). */
    private function guardTarget(Request $request, Project $project, User $member): void
    {
        $this->authorize('manageMembers', $project);
        abort_unless($member->isMemberOf($project), 404);
        $user = $request->user();
        $targetIsManager = in_array(ProjectRole::ProjectManager->value, $member->rolesInProject($project), true);

        if (! $user->can('assignManager', $project)) {
            abort_if($member->id === $user->id || $targetIsManager, 403);
        }

        // mỗi project luôn còn ít nhất một PM
        $losesManager = $request->isMethod('delete')
            || ($request->has('roles') && ! in_array(ProjectRole::ProjectManager->value, (array) $request->input('roles'), true));

        if ($targetIsManager && $losesManager) {
            $managers = $project->members()->where('roles.name', ProjectRole::ProjectManager->value)->count();
            if ($managers <= 1) {
                Inertia::flash('toast', ['type' => 'error', 'message' => __('projects.last_manager')]);

                throw new HttpResponseException(back());
            }
        }
    }
}
