<?php

namespace Tests\Feature\Projects;

use App\Models\Project;
use App\Models\SystemSetting;
use App\Models\User;
use App\Notifications\AddedToProjectNotification;
use App\Notifications\InvitationNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Mời vào dự án qua email (người dùng yêu cầu 26-12-2026). */
class InviteMemberTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private Project $project;

    private User $pm;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        SystemSetting::forget();
        $this->project = $this->project();
        $this->pm = $this->member($this->project, ['project_manager']);
    }

    /** @param  list<string>  $roles */
    private function invite(User $by, string $emails, array $roles = ['qa'])
    {
        return $this->actingAs($by)->post('/projects/CRM/members/invite', ['emails' => $emails, 'roles' => $roles]);
    }

    public function test_admin_invites_new_and_existing_people_at_once()
    {
        $known = User::factory()->create(['email' => 'minh@example.com']);
        $this->invite($this->admin(), "Lan.Tran@example.com, minh@example.com\nlan.tran@example.com")->assertSessionHasNoErrors();

        $new = User::query()->where('email', 'lan.tran@example.com')->sole();
        $this->assertSame(['Lan Tran', null, ['qa'], ['qa']], [$new->name, $new->email_verified_at, $new->rolesInProject($this->project), $known->refresh()->rolesInProject($this->project)]);
        Notification::assertSentTo($new, InvitationNotification::class, fn ($n) => str_contains(implode(' ', $n->toMail($new)->introLines), 'Project CRM'));
        Notification::assertSentTo($known, AddedToProjectNotification::class);
        Notification::assertNotSentTo($known, InvitationNotification::class);

        // mời lại người đã ở trong dự án: không đổi vai trò, không gửi thư lần nữa
        $this->invite($this->admin(), 'minh@example.com', ['developer'])->assertSessionHas('inertia.flash_data.toast.type', 'warning');
        $this->assertSame(['qa'], $known->rolesInProject($this->project));
    }

    public function test_managers_invite_new_people_only_when_the_admin_allows_it()
    {
        $known = User::factory()->create(['email' => 'minh@example.com']);
        // một người chưa có tài khoản thì không ghi gì cả
        $this->invite($this->pm, 'minh@example.com, moi@example.com')->assertSessionHasErrors('emails');
        $this->assertFalse($known->isMemberOf($this->project));
        $this->invite($this->pm, 'minh@example.com')->assertSessionHasNoErrors();
        $this->assertTrue($known->refresh()->isMemberOf($this->project));

        SystemSetting::put('general.managers_invite', '1');
        $this->invite($this->pm, 'moi@example.com')->assertSessionHasNoErrors();
        $new = User::query()->where('email', 'moi@example.com')->sole();
        $this->assertFalse($new->is_admin);
        // vẫn không chỉ định được Project Manager
        $this->invite($this->pm, 'khac@example.com', ['project_manager'])->assertSessionHasErrors('roles.0');
        $this->assertDatabaseMissing('users', ['email' => 'khac@example.com']);

        $this->post("/projects/CRM/members/{$new->id}/invite")->assertSessionHas('inertia.flash_data.toast.type', 'success');
        Notification::assertSentToTimes($new, InvitationNotification::class, 2);
        $this->post("/projects/CRM/members/{$known->id}/invite")->assertUnprocessable();
    }

    public function test_bad_input_and_people_without_the_right_are_refused()
    {
        $admin = $this->admin();
        User::factory()->create(['email' => 'khoa@example.com', 'disabled_at' => now()]);
        $before = User::count();

        foreach (['khong-phai-email', ' , ', 'khoa@example.com', implode(',', array_map(fn ($i) => "a{$i}@example.com", range(1, 21)))] as $emails) {
            $this->invite($admin, $emails)->assertSessionHasErrors('emails');
        }
        $this->assertSame($before, User::count());
        $this->invite($this->member($this->project, ['qa']), 'moi@example.com')->assertForbidden();
    }
}
