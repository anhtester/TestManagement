<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Models\UserInvitation;
use App\Notifications\InvitationNotification;
use App\Services\MembershipService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Chỉ Admin tạo tài khoản; đặt sẵn mật khẩu hoặc gửi email mời (docs/PLAN.md mục 9.1). */
class UserManagementTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private function inviteToken(User $user): string
    {
        $token = null;
        Notification::assertSentTo($user, InvitationNotification::class, function ($n) use (&$token, $user) {
            preg_match('#/invitation/([A-Za-z0-9]+)#', $n->toMail($user)->actionUrl, $m);
            $token = $m[1] ?? null;

            return true;
        });

        return (string) $token;
    }

    public function test_admin_creates_account_for_a_project_and_sends_invitation()
    {
        Notification::fake();
        $admin = $this->admin();
        $project = $this->project();

        $this->actingAs($admin)->post('/admin/users', [
            'name' => 'Dev One', 'email' => 'Dev.One@Example.com', 'project_id' => $project->id, 'roles' => ['developer'],
        ])->assertSessionHasNoErrors();

        $user = User::where('email', 'dev.one@example.com')->firstOrFail();
        $this->assertNotNull($user->invited_at);
        $this->assertNull($user->invitation_accepted_at);
        $this->assertSame(['developer'], $user->rolesInProject($project));
        Notification::assertSentTo($user, InvitationNotification::class);
        $this->assertDatabaseHas('activity_log', ['event' => 'invited', 'subject_id' => $user->id]);
    }

    public function test_account_can_be_created_before_any_project_exists()
    {
        Notification::fake();
        $admin = $this->admin();
        $this->actingAs($admin)->post('/admin/users', ['name' => 'CEO', 'email' => 'ceo@example.com', 'project_id' => null, 'roles' => []])->assertSessionHasNoErrors();
        $this->post('/admin/users', ['name' => 'Kế toán', 'email' => 'ke.toan@example.com', 'password' => 'Mau-thu-12345'])->assertSessionHasNoErrors();

        $ceo = User::where('email', 'ceo@example.com')->firstOrFail();
        Notification::assertSentTo($ceo, InvitationNotification::class);
        $this->assertDatabaseMissing('model_has_roles', ['model_id' => $ceo->id]);

        // chưa vào dự án nào vẫn đăng nhập và mở được app, chỉ không thấy dự án
        $other = User::where('email', 'ke.toan@example.com')->firstOrFail();
        $this->flushSession(); // người khác, phiên khác: phiên gắn với mật khẩu của người đăng nhập (EndOtherSessions)
        $this->actingAs($other)->get('/dashboard')->assertOk();
        $this->get('/projects')->assertOk()->assertInertia(fn ($p) => $p->count('projects', 0));

        // thêm vào dự án sau
        $project = $this->project();
        $this->flushSession();
        $this->actingAs($admin)->put("/admin/users/{$ceo->id}/projects", ['projects' => [['id' => $project->id, 'roles' => ['ba']]]])->assertSessionHasNoErrors();
        $this->assertSame(['ba'], $ceo->fresh()->rolesInProject($project));
    }

    public function test_choosing_a_project_still_needs_a_role()
    {
        $project = $this->project();
        $this->actingAs($this->admin())->post('/admin/users', ['name' => 'X', 'email' => 'x@example.com', 'project_id' => $project->id, 'roles' => []])
            ->assertSessionHasErrors(['roles' => 'Vui lòng chọn ít nhất một vai trò.']);
        $this->assertDatabaseMissing('users', ['email' => 'x@example.com']);
    }

    public function test_admin_can_set_a_password_so_the_account_works_right_away()
    {
        Notification::fake();
        $project = $this->project();
        $data = ['name' => 'QA Hai', 'email' => 'qa2@example.com', 'project_id' => $project->id, 'roles' => ['qa']];
        $this->actingAs($this->admin())->post('/admin/users', [...$data, 'password' => 'ngan'])->assertSessionHasErrors('password');
        $this->post('/admin/users', [...$data, 'password' => 'Mau-thu-12345'])->assertSessionHasNoErrors();

        $user = User::where('email', 'qa2@example.com')->firstOrFail();
        Notification::assertNothingSent();
        $this->assertNull($user->invited_at);
        $this->assertDatabaseCount('user_invitations', 0);
        $this->assertStringNotContainsString('Mau-thu-12345', (string) json_encode(DB::table('activity_log')->get()));
        $this->get('/admin/users')->assertInertia(fn ($p) => $p->where('users', fn ($users) => collect($users)->firstWhere('email', 'qa2@example.com')['status'] === 'active'));

        // đăng nhập và vào thẳng project, không bị chặn chờ xác minh email
        auth()->logout();
        $this->post('/login', ['email' => 'qa2@example.com', 'password' => 'Mau-thu-12345'])->assertRedirect(route('dashboard'));
        $this->get('/projects/CRM')->assertOk();
    }

    public function test_non_admins_cannot_manage_accounts()
    {
        $project = $this->project();
        $pm = $this->member($project, ['project_manager']);

        $this->actingAs($pm)->get('/admin/users')->assertForbidden();
        $this->actingAs($pm)->post('/admin/users', ['name' => 'X', 'email' => 'x@example.com', 'project_id' => $project->id, 'roles' => ['qa']])->assertForbidden();
    }

    public function test_invited_user_sets_password_once_and_is_signed_in()
    {
        Notification::fake();
        $admin = $this->admin();
        $project = $this->project();
        $this->actingAs($admin)->post('/admin/users', ['name' => 'QA', 'email' => 'qa1@example.com', 'project_id' => $project->id, 'roles' => ['qa']]);
        $user = User::where('email', 'qa1@example.com')->firstOrFail();
        $token = $this->inviteToken($user);
        auth()->logout();

        // chưa nhận lời mời thì chưa đăng nhập được
        $this->post('/login', ['email' => 'qa1@example.com', 'password' => 'whatever-pass'])->assertSessionHasErrors('email');

        $this->get("/invitation/{$token}")->assertOk()->assertInertia(fn ($p) => $p->component('auth/accept-invitation')->where('valid', true));
        $this->post("/invitation/{$token}", ['password' => 'Secret-pass-123', 'password_confirmation' => 'Secret-pass-123'])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user->fresh());
        $this->assertNotNull($user->fresh()->invitation_accepted_at);

        // link chỉ dùng một lần
        auth()->logout();
        $this->get("/invitation/{$token}")->assertInertia(fn ($p) => $p->where('valid', false));
        $this->post("/invitation/{$token}", ['password' => 'Other-pass-123', 'password_confirmation' => 'Other-pass-123'])->assertStatus(410);
    }

    public function test_invitation_expires_and_resend_revokes_old_link()
    {
        Notification::fake();
        $admin = $this->admin();
        $project = $this->project();
        $this->actingAs($admin)->post('/admin/users', ['name' => 'BA', 'email' => 'ba1@example.com', 'project_id' => $project->id, 'roles' => ['ba']]);
        $user = User::where('email', 'ba1@example.com')->firstOrFail();
        $old = $this->inviteToken($user);

        $this->actingAs($admin)->post("/admin/users/{$user->id}/resend")->assertSessionHasNoErrors();
        auth()->logout();
        $this->get("/invitation/{$old}")->assertInertia(fn ($p) => $p->where('valid', false));

        // hết hạn sau 48 giờ
        $this->travel(UserInvitation::VALID_HOURS + 1)->hours();
        $latest = UserInvitation::where('user_id', $user->id)->whereNull('revoked_at')->firstOrFail();
        $this->assertFalse($latest->isUsable());
        $this->assertSame(64, strlen($latest->token_hash)); // chỉ lưu bản băm
    }

    public function test_disabled_users_cannot_sign_in_and_are_signed_out_mid_session()
    {
        $admin = $this->admin();
        $user = User::factory()->create();

        $this->actingAs($admin)->post("/admin/users/{$user->id}/toggle-disabled");
        $this->assertNotNull($user->fresh()->disabled_at);

        auth()->logout();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');

        $this->actingAs($user->fresh())->get('/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_account_list_filters_by_status_project_and_role()
    {
        [$crm, $bk] = [$this->project(), $this->project('BK')];
        $admin = $this->admin();
        $qa = $this->member($crm, ['qa']);
        app(MembershipService::class)->setRoles($bk, $qa, ['developer'], null);
        $dev = $this->member($crm, ['developer']);
        $dev->forceFill(['disabled_at' => now()])->save();
        $invited = User::factory()->create(['invited_at' => now()]);
        $ids = fn (array $query) => collect($this->actingAs($admin)->get('/admin/users?'.http_build_query($query))->assertOk()->inertiaProps('users'))->pluck('id')->sort()->values()->all();

        $this->assertSame([$admin->id, $qa->id, $dev->id, $invited->id], $ids([]));
        $this->assertSame([$admin->id, $qa->id], $ids(['status' => 'active']));
        $this->assertSame([$dev->id], $ids(['status' => 'disabled']));
        $this->assertSame([$invited->id], $ids(['status' => 'invited']));
        $this->assertSame([$qa->id, $dev->id], $ids(['project' => 'CRM']));
        $this->assertSame([$admin->id, $invited->id], $ids(['project' => 'none']));
        $this->assertSame([$admin->id], $ids(['role' => 'admin']));
        $this->assertSame([$qa->id, $dev->id], $ids(['role' => 'developer']));
        // Developer ở BK không tính là Developer của CRM
        $this->assertSame([$dev->id], $ids(['project' => 'CRM', 'role' => 'developer']));
        $this->assertSame([], $ids(['project' => 'BK', 'role' => 'qa']));
        $this->assertSame([$dev->id], $ids(['q' => $dev->email, 'project' => 'CRM', 'status' => 'disabled']));
    }

    public function test_admin_changes_roles_in_several_projects_at_once()
    {
        [$crm, $bk, $shop] = [$this->project(), $this->project('BK'), $this->project('SHOP')];
        $admin = $this->admin();
        $user = $this->member($crm, ['ba']);
        app(MembershipService::class)->setRoles($bk, $user, ['developer'], null);
        app(MembershipService::class)->setPermission($bk, $user, 'test_run.manage', true, null);
        $save = fn (array $rows) => $this->actingAs($admin)->put("/admin/users/{$user->id}/projects", ['projects' => $rows]);
        $logged = fn () => DB::table('activity_log')->where('log_name', 'member')->count();
        $before = $logged();

        $save([
            ['id' => $crm->id, 'roles' => ['qa', 'developer']],
            ['id' => $bk->id, 'roles' => []],
            ['id' => $shop->id, 'roles' => ['project_manager']],
        ])->assertSessionHasNoErrors();
        $this->assertSame(['developer', 'qa'], $user->rolesInProject($crm));
        $this->assertSame([], $user->rolesInProject($bk));
        $this->assertSame(['project_manager'], $user->rolesInProject($shop));
        $this->assertDatabaseMissing('model_has_permissions', ['model_id' => $user->id, 'project_id' => $bk->id]);
        $this->assertSame($before + 3, $logged());
        $this->assertSame($admin->id, (int) DB::table('activity_log')->where('log_name', 'member')->latest('id')->value('causer_id'));

        // dự án không gửi lên thì giữ nguyên; gửi đúng vai trò đang có thì không ghi nhật ký
        $save([['id' => $crm->id, 'roles' => ['qa', 'developer']]])->assertSessionHasNoErrors();
        $this->assertSame(['project_manager'], $user->rolesInProject($shop));
        $this->assertSame($before + 3, $logged());
    }

    public function test_admin_may_remove_the_last_manager_and_is_warned_first()
    {
        [$crm, $bk] = [$this->project(), $this->project('BK')];
        $pm = $this->member($bk, ['project_manager']);
        $rows = [['id' => $crm->id, 'roles' => ['qa']], ['id' => $bk->id, 'roles' => []]];
        $url = "/admin/users/{$pm->id}/projects";

        $admin = $this->admin();
        $warned = fn () => collect($this->actingAs($admin)->get('/admin/users')->assertOk()->inertiaProps('users'))->firstWhere('id', $pm->id)['projects'][0]['last_manager'];

        // còn người khác làm Project Manager thì không cảnh báo
        $other = $this->member($bk, ['project_manager']);
        $this->assertFalse($warned());
        app(MembershipService::class)->setRoles($bk, $other, ['qa'], null);
        $this->assertTrue($warned());

        $this->put($url, ['projects' => $rows])->assertSessionHasNoErrors();
        $this->assertSame(['qa'], $pm->rolesInProject($crm));
        $this->assertSame([], $pm->rolesInProject($bk));
        // dự án không còn Project Manager thì Admin vẫn vào, vẫn chỉ định được người mới
        $this->get('/projects/BK/members')->assertOk();
        $this->patch("/projects/BK/members/{$other->id}", ['roles' => ['project_manager']])->assertSessionHasNoErrors();
        $this->assertSame(['project_manager'], $other->rolesInProject($bk));
    }

    public function test_role_changes_are_checked_and_admin_only()
    {
        $project = $this->project();
        $pm = $this->member($project, ['project_manager']);
        $user = $this->member($project, ['qa']);
        $url = "/admin/users/{$user->id}/projects";

        $this->actingAs($pm)->put($url, ['projects' => [['id' => $project->id, 'roles' => ['project_manager']]]])->assertForbidden();
        $this->actingAs($this->admin())->put($url, ['projects' => []])->assertSessionHasErrors('projects');
        $this->put($url, ['projects' => [['id' => $project->id, 'roles' => ['khong_co']]]])->assertSessionHasErrors('projects.0.roles.0');
        $this->put($url, ['projects' => [['id' => $project->id]]])->assertSessionHasErrors('projects.0.roles');
        $this->put($url, ['projects' => [['id' => 9999, 'roles' => ['qa']]]])->assertSessionHasErrors('projects.0.id');
        $this->assertSame(['qa'], $user->rolesInProject($project));
    }

    public function test_there_is_always_at_least_one_admin()
    {
        $admin = $this->admin();
        $other = $this->admin();

        $this->actingAs($admin)->post("/admin/users/{$other->id}/toggle-admin");
        $this->assertFalse($other->fresh()->is_admin);

        // không tự gỡ / tự khoá mình; không gỡ Admin cuối cùng
        $this->actingAs($admin)->post("/admin/users/{$admin->id}/toggle-admin")->assertStatus(422);
        $this->actingAs($admin)->post("/admin/users/{$admin->id}/toggle-disabled")->assertStatus(422);
        $this->assertTrue($admin->fresh()->is_admin);
    }
}
