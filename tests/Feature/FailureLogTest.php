<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\RunEnvironment;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\UserChannel;
use App\Notify\MailServer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Gửi ra ngoài bị hỏng phải thấy trong Nhật ký hoạt động, không kèm bí mật, không văng lỗi 500. */
class FailureLogTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        SystemSetting::forget();
    }

    private function brokenMailServer(): void
    {
        MailServer::save(['host' => '127.0.0.1', 'port' => 1, 'encryption' => 'tls', 'username' => null, 'from' => 'tm@example.test', 'from_name' => null], null);
    }

    private function entry(string $event): AuditLog
    {
        return AuditLog::query()->where('event', $event)->sole();
    }

    public function test_a_test_email_that_fails_is_recorded()
    {
        $this->brokenMailServer();
        $admin = $this->admin();

        $this->actingAs($admin)->post('/admin/notifications/test-email', ['test_to' => 'hop-thu@example.test'])->assertRedirect();

        $log = $this->entry('mail_failed');
        $this->assertSame([$admin->id, 'notice', 'hop-thu@example.test'], [$log->causer_id, $log->properties['mail_kind'], $log->properties['recipient']]);
        $this->assertStringContainsString('127.0.0.1', $log->properties['reason']);
    }

    public function test_a_failed_invitation_keeps_the_account_and_says_so()
    {
        $this->brokenMailServer();
        $project = $this->project();

        $this->actingAs($this->admin())->post('/admin/users', [
            'name' => 'Lan', 'email' => 'lan@example.test', 'project_id' => $project->id, 'roles' => ['qa'],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame('error', session('inertia.flash_data.toast')['type'] ?? null);
        $this->assertTrue(User::query()->where('email', 'lan@example.test')->exists());
        $this->assertSame('invitation', $this->entry('mail_failed')->properties['mail_kind']);
        $this->assertSame(0, AuditLog::query()->where('event', 'invited')->count());
    }

    public function test_a_failed_password_reset_answers_as_usual()
    {
        $this->brokenMailServer();
        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('password_reset', $this->entry('mail_failed')->properties['mail_kind']);
    }

    public function test_a_telegram_message_that_fails_is_recorded_without_the_token()
    {
        $token = '123456789:AAHfakefakefakefakefakefakefakefake1';
        SystemSetting::put('notify.telegram', '1');
        SystemSetting::putSecret('telegram.token', $token);
        $user = User::factory()->create();
        UserChannel::query()->create(['user_id' => $user->id, 'channel' => 'telegram', 'address' => '777', 'label' => 'x', 'linked_at' => now()]);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'Forbidden: bot was blocked by the user'], 403)]);

        $this->actingAs($user)->post('/settings/notifications/test', ['channel' => 'telegram'])->assertRedirect();

        $log = $this->entry('notify_failed');
        $this->assertSame('telegram', $log->properties['channel']);
        $this->assertStringNotContainsString($token, $log->properties->toJson());

        $this->delete('/settings/notifications/telegram')->assertRedirect();
        $this->assertSame('telegram', $this->entry('channel_unlinked')->properties['channel']);
    }

    public function test_run_configurations_are_recorded()
    {
        $this->project();

        $this->actingAs($this->admin())->post('/projects/CRM/run-environments', ['kind' => 'environment', 'name' => 'Staging'])->assertSessionHasNoErrors();
        $id = $this->entry('environment_added')->subject_id;
        $this->assertNotNull($id);
        $this->delete('/projects/CRM/run-environments/'.RunEnvironment::query()->value('id'))->assertRedirect();

        $this->assertSame('Staging', $this->entry('environment_removed')->properties['name']);
    }
}
