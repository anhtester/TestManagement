<?php

namespace Tests\Feature\Settings;

use App\Models\IngestBatch;
use App\Models\User;
use App\Models\UserInvitation;
use App\Notifications\BatchWaitingNotification;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Lỗi về tài khoản tìm thấy ở đợt rà 03-01-2027 (docs/BUGS.md). */
class AccountReviewTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    public function test_an_admin_who_changes_their_email_is_not_locked_out()
    {
        config(['mail.default' => 'log']);
        $admin = $this->admin();
        $this->actingAs($admin)->patch('/settings/profile', ['name' => 'Admin', 'email' => 'moi@example.com'])->assertSessionHasNoErrors();

        $this->assertSame('moi@example.com', $admin->fresh()->email);
        $this->actingAs($admin->fresh())->get('/admin/notifications')->assertOk();
    }

    public function test_others_only_change_their_email_when_the_verification_mail_can_be_sent()
    {
        $user = User::factory()->create(['email' => 'cu@example.com']);
        config(['mail.default' => 'log']);
        $this->actingAs($user)->patch('/settings/profile', ['name' => 'A', 'email' => 'moi@example.com'])->assertSessionHasErrors('email');
        $this->assertSame('cu@example.com', $user->fresh()->email);
        $this->assertNotNull($user->fresh()->email_verified_at);

        config(['mail.default' => 'array']);
        Notification::fake();
        $this->actingAs($user->fresh())->patch('/settings/profile', ['name' => 'A', 'email' => 'moi@example.com'])->assertSessionHasNoErrors();
        $this->assertSame(['moi@example.com', null], [$user->fresh()->email, $user->fresh()->email_verified_at]);
        Notification::assertSentTo($user->fresh(), VerifyEmail::class);
    }

    public function test_the_rescue_command_opens_a_locked_invited_or_unverified_account()
    {
        $locked = User::factory()->create(['email' => 'khoa@example.com', 'email_verified_at' => null]);
        $locked->forceFill(['disabled_at' => now()])->save();
        $this->artisan('tm:admin', ['email' => 'khoa@example.com'])->assertSuccessful();
        $this->assertSame([true, null], [$locked->fresh()->is_admin, $locked->fresh()->disabled_at]);
        $this->assertNotNull($locked->fresh()->email_verified_at);
        $this->assertTrue(Hash::check('password', $locked->fresh()->password));

        $invited = User::factory()->create(['email' => 'moi@example.com', 'email_verified_at' => null]);
        $invited->forceFill(['invited_at' => now()])->save();
        UserInvitation::create(['user_id' => $invited->id, 'token_hash' => 'x', 'expires_at' => now()->addDay()]);
        $this->artisan('tm:admin', ['email' => 'moi@example.com'])->expectsOutputToContain('mật khẩu tạm')->assertSuccessful();
        $this->assertNotNull($invited->fresh()->invitation_accepted_at);
        $this->assertNotNull(UserInvitation::query()->sole()->revoked_at);
    }

    public function test_admins_hear_about_waiting_batches_when_nobody_in_the_project_can_review()
    {
        $project = $this->project();
        $qa = $this->member($project, ['qa']);
        $admin = $this->admin();
        $batch = fn (): IngestBatch => IngestBatch::create(['code' => 'B'.random_int(1, 99999), 'project_id' => $project->id, 'source' => 'api', 'kind' => 'assets', 'status' => 'pending_review', 'user_id' => $qa->id, 'row_count' => 1]);
        BatchWaitingNotification::send($batch());
        $this->assertSame([1, 0], [$admin->notifications()->count(), $qa->notifications()->count()]);

        // có Project Manager thì như cũ: chỉ báo người duyệt được trong dự án
        $admin->notifications()->delete();
        $pm = $this->member($project, ['project_manager']);
        BatchWaitingNotification::send($batch());
        $this->assertSame([0, 1], [$admin->notifications()->count(), $pm->notifications()->count()]);
    }

    public function test_changing_the_password_signs_out_other_devices_but_not_this_one()
    {
        $user = User::factory()->create();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertOk();
        $other = session()->all(); // thiết bị kia đang đăng nhập

        $this->put('/settings/password', ['current_password' => 'password', 'password' => 'Mat-khau-moi-2027', 'password_confirmation' => 'Mat-khau-moi-2027'])->assertSessionHasNoErrors();
        $this->get('/dashboard')->assertOk();

        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->withSession($other)->get('/dashboard')->assertRedirect('/login');
    }
}
