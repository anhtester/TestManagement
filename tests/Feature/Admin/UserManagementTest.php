<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Models\UserInvitation;
use App\Notifications\InvitationNotification;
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
