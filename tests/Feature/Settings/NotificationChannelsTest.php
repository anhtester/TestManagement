<?php

namespace Tests\Feature\Settings;

use App\Models\SystemSetting;
use App\Models\User;
use App\Models\UserChannel;
use App\WorkItems\WorkItemService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Thông báo ra email, Telegram, Slack: Admin bật kênh, mỗi người nối và chọn loại theo kênh. */
class NotificationChannelsTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private const TG = 'https://api.telegram.org/bot123456789:AAHfakefakefakefakefakefakefakefake1';

    private const TOKEN = '123456789:AAHfakefakefakefakefakefakefakefake1';

    private const HOOK = 'https://hooks.slack.com/services/T000/B000/abcdefXYZ123';

    protected function setUp(): void
    {
        parent::setUp();
        SystemSetting::forget();
    }

    private function turnOn(string ...$channels): void
    {
        foreach ($channels as $channel) {
            SystemSetting::put("notify.{$channel}", '1');
        }

        if (in_array('telegram', $channels, true)) {
            SystemSetting::putSecret('telegram.token', self::TOKEN);
            SystemSetting::put('telegram.bot', 'tm_test_bot');
        }
    }

    private function link(User $user, string $channel, string $address): void
    {
        UserChannel::query()->create(['user_id' => $user->id, 'channel' => $channel, 'address' => $address, 'label' => 'x', 'linked_at' => now()]);
    }

    /** @return list<SentMessage> */
    private function mails(): array
    {
        return app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()->all();
    }

    public function test_admin_turns_channels_on_and_the_bot_token_never_leaves_the_server()
    {
        $admin = $this->admin();
        Http::fake([
            self::TG.'/getMe' => Http::response(['ok' => true, 'result' => ['id' => 1, 'username' => 'tm_test_bot']]),
            'api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'Unauthorized'], 401),
        ]);

        // bật Telegram khi chưa có token: báo cần token
        $this->actingAs($admin)->put('/admin/notifications', ['email' => true, 'telegram' => true, 'slack' => false])->assertSessionHasErrors('telegram_token');
        // token sai định dạng, token Telegram không nhận
        $this->put('/admin/notifications', ['email' => true, 'telegram' => true, 'slack' => false, 'telegram_token' => 'abc'])->assertSessionHasErrors('telegram_token');
        $this->put('/admin/notifications', ['email' => true, 'telegram' => true, 'slack' => false, 'telegram_token' => '999999:AAHwrongwrongwrongwrongwrongwrongwrong'])->assertSessionHasErrors('telegram_token');

        $this->put('/admin/notifications', ['email' => true, 'telegram' => true, 'slack' => true, 'telegram_token' => self::TOKEN])->assertSessionHasNoErrors();
        $this->assertSame(self::TOKEN, SystemSetting::secret('telegram.token'));
        $this->assertNotSame(self::TOKEN, DB::table('system_settings')->where('key', 'telegram.token')->value('value'));

        $page = $this->get('/admin/notifications')->assertOk()->assertInertia(fn ($p) => $p->component('admin/notifications')
            ->where('telegram.bot', 'tm_test_bot')->where('telegram.token_hint', '…ake1')->where('email.on', true)->where('slack.on', true));
        $this->assertStringNotContainsString(self::TOKEN, $page->getContent());
        $this->assertDatabaseHas('activity_log', ['event' => 'notify_settings_updated', 'causer_id' => $admin->id]);

        // người thường không vào được
        $this->actingAs(User::factory()->create())->get('/admin/notifications')->assertForbidden();
    }

    public function test_switching_to_another_bot_asks_everyone_to_link_again()
    {
        $this->turnOn('telegram');
        $user = User::factory()->create();
        $this->link($user, 'telegram', '42');
        $bot = 'tm_test_bot';
        Http::fake(['api.telegram.org/*' => function () use (&$bot) {
            return Http::response(['ok' => true, 'result' => ['id' => 1, 'username' => $bot]]);
        }]);
        $save = fn () => $this->actingAs($this->admin())->put('/admin/notifications', ['email' => true, 'telegram' => true, 'slack' => false, 'telegram_token' => self::TOKEN])->assertSessionHasNoErrors();

        $save(); // cấp lại token của chính bot đó: liên kết còn nguyên
        $this->assertSame(1, UserChannel::query()->count());
        $bot = 'bot_khac';
        $save();
        $this->assertSame(0, UserChannel::query()->count());
    }

    public function test_admin_enters_the_mail_server_and_the_password_stays_on_the_server()
    {
        $admin = $this->admin();
        $channels = ['email' => true, 'telegram' => false, 'slack' => false];
        $server = [
            'mail_host' => 'smtp.example.test', 'mail_port' => '', 'mail_encryption' => 'tls', 'mail_username' => 'tm@example.test',
            'mail_password' => 'fake-app-password', 'mail_from' => 'tm@example.test', 'mail_from_name' => '',
        ];

        // chỉ bật tắt kênh, ô máy chủ để trống: vẫn dùng .env
        $this->actingAs($admin)->put('/admin/notifications', [...$channels, ...array_fill_keys(array_keys($server), ''), 'mail_encryption' => 'tls'])->assertSessionHasNoErrors();
        $this->assertNull(SystemSetting::get('mail.host'));

        $this->put('/admin/notifications', [...$channels, ...$server, 'mail_host' => 'http://smtp.example.test'])->assertSessionHasErrors('mail_host');
        $this->put('/admin/notifications', [...$channels, ...$server, 'mail_password' => ''])->assertSessionHasErrors('mail_password');
        $this->put('/admin/notifications', [...$channels, ...$server])->assertSessionHasNoErrors();
        $this->assertSame('fake-app-password', SystemSetting::secret('mail.password'));
        $this->assertNotSame('fake-app-password', DB::table('system_settings')->where('key', 'mail.password')->value('value'));

        $page = $this->get('/admin/notifications')->assertInertia(fn ($p) => $p->where('email.server.host', 'smtp.example.test')
            ->where('email.server.port', 587)->where('email.server.has_password', true)->where('email.sends', true));
        $this->assertStringNotContainsString('fake-app-password', $page->getContent());

        // mọi email của hệ thống đi qua máy chủ vừa nhập
        app()->forgetInstance('mail.manager');
        app('mail.manager');
        $this->assertSame(['smtp', 'smtp.example.test', 'fake-app-password', 'tm@example.test'], [
            config('mail.default'), config('mail.mailers.smtp.host'), config('mail.mailers.smtp.password'), config('mail.from.address'),
        ]);
        $transport = Mail::mailer('smtp')->getSymfonyTransport();
        $this->assertInstanceOf(EsmtpTransport::class, $transport);
        $this->assertTrue($transport->isTlsRequired(), 'Mật khẩu không được đi qua đường chưa mã hoá');

        // để trống mật khẩu là giữ nguyên; đổi máy chủ thì phải nhập lại, không gửi mật khẩu cũ sang chỗ khác
        $this->put('/admin/notifications', [...$channels, ...$server, 'mail_port' => '587', 'mail_password' => ''])->assertSessionHasNoErrors();
        $this->assertSame('fake-app-password', SystemSetting::secret('mail.password'));
        $this->put('/admin/notifications', [...$channels, ...$server, 'mail_host' => 'other.example.test', 'mail_password' => ''])->assertSessionHasErrors('mail_password');

        // gửi thử không tới được máy chủ: báo lý do, không lộ mật khẩu
        $this->put('/admin/notifications', [...$channels, ...$server, 'mail_host' => '127.0.0.1', 'mail_port' => '1'])->assertSessionHasNoErrors();
        $this->post('/admin/notifications/test-email', ['test_to' => 'khong-phai-email'])->assertSessionHasErrors('test_to');
        $this->post('/admin/notifications/test-email', ['test_to' => 'hop-thu@example.test'])->assertRedirect()->assertSessionHasNoErrors();
        $toast = session('inertia.flash_data.toast') ?? [];
        $this->assertSame('error', $toast['type'] ?? null);
        $this->assertStringContainsString('127.0.0.1', $toast['message']);
        $this->assertStringNotContainsString('fake-app-password', $toast['message']);

        $this->actingAs(User::factory()->create())->delete('/admin/notifications/mail')->assertForbidden();
        $this->actingAs($admin)->delete('/admin/notifications/mail')->assertRedirect();
        $this->assertSame(0, DB::table('system_settings')->where('key', 'like', 'mail.%')->count());
        $this->assertDatabaseHas('activity_log', ['event' => 'notify_mail_removed', 'causer_id' => $admin->id]);
    }

    public function test_the_test_email_goes_to_the_address_typed()
    {
        config(['mail.default' => 'array']);
        $this->actingAs($this->admin())->post('/admin/notifications/test-email', ['test_to' => 'hop-thu@example.test'])->assertSessionHasNoErrors();

        $this->assertSame('success', session('inertia.flash_data.toast')['type'] ?? null);
        $this->assertStringContainsString('hop-thu@example.test', session('inertia.flash_data.toast')['message']);
        $this->assertCount(1, $this->mails());
        $this->assertSame('hop-thu@example.test', $this->mails()[0]->getEnvelope()->getRecipients()[0]->getAddress());
    }

    public function test_account_emails_have_no_untranslated_sentence()
    {
        $user = User::factory()->create();
        app()->setLocale('vi');
        $words = json_decode((string) file_get_contents(lang_path('vi.json')), true);

        foreach ([new ResetPassword('fake-token'), new VerifyEmail] as $notification) {
            $mail = $notification->toMail($user);

            // câu mẫu nằm trong Laravel: bản mới đổi chữ thì khoá trong vi.json không còn khớp, thư hiện tiếng Anh
            foreach ([$mail->subject, $mail->actionText, ...$mail->introLines, ...$mail->outroLines] as $line) {
                $this->assertArrayNotHasKey((string) $line, $words, "Chưa dịch: {$line}");
                $this->assertMatchesRegularExpression('/[^\x00-\x7F]/', (string) $line, "Chưa dịch: {$line}");
            }
        }
    }

    public function test_an_assigned_ticket_reaches_email_telegram_and_slack()
    {
        $this->turnOn('email', 'telegram', 'slack');
        $project = $this->project();
        $pm = $this->member($project, ['project_manager']);
        $qa = $this->member($project, ['qa']);
        $this->link($qa, 'telegram', '777');
        $this->link($qa, 'slack', self::HOOK);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => []]), 'hooks.slack.com/*' => Http::response('ok')]);

        app(WorkItemService::class)->create($project, $pm, ['type' => 'task', 'title' => 'Kiểm tra <đăng nhập>', 'assignee_id' => $qa->id]);

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/sendMessage') && $r['chat_id'] === '777'
            && str_contains($r['text'], 'CRM-1') && str_contains($r['text'], 'Kiểm tra &lt;đăng nhập&gt;') && $r['parse_mode'] === 'HTML');
        Http::assertSent(fn (Request $r) => $r->url() === self::HOOK && str_contains($r['text'], 'CRM-1')
            && str_contains($r['text'], 'Kiểm tra &lt;đăng nhập&gt;') && str_contains($r['text'], url('/projects/CRM/ticket/CRM-1')));
        $mail = collect($this->mails())->sole();
        $this->assertSame($qa->email, $mail->getEnvelope()->getRecipients()[0]->getAddress());
        $this->assertStringContainsString('CRM-1', $mail->getOriginalMessage()->getSubject());

        // trong app vẫn có như cũ
        $this->assertSame('assigned', $qa->notifications()->sole()->data['kind']);
    }

    public function test_each_channel_follows_its_own_switch_kinds_and_the_admin_switch()
    {
        $this->turnOn('email', 'telegram');
        $project = $this->project();
        $pm = $this->member($project, ['project_manager']);
        $qa = $this->member($project, ['qa']);
        $this->link($qa, 'telegram', '777');
        $this->link($qa, 'slack', self::HOOK);
        Http::fake();

        // email tắt, Telegram chỉ nhận "nhắc tên", Slack: Admin chưa bật
        $this->actingAs($qa)->put('/settings/notifications', [
            'enabled' => User::NOTIFICATION_KINDS,
            'channels' => ['email' => ['on' => false, 'kinds' => ['assigned']], 'telegram' => ['on' => true, 'kinds' => ['mentioned']]],
        ])->assertSessionHasNoErrors();

        $tickets = app(WorkItemService::class);
        $item = $tickets->create($project, $pm, ['type' => 'task', 'title' => 'x', 'assignee_id' => $qa->id]);
        Http::assertNothingSent();
        $this->assertSame([], $this->mails());

        $tickets->comment($item, $pm, "@{$qa->name} xem giúp");
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/sendMessage'));

        $this->get('/settings/notifications')->assertInertia(fn ($p) => $p->where('channels.email.on', false)
            ->where('channels.telegram.kinds', ['mentioned'])->where('channels.slack.available', false)->where('channels.telegram.linked', true));
    }

    public function test_telegram_is_linked_by_the_start_code_without_a_webhook()
    {
        $this->turnOn('telegram');
        $user = User::factory()->create(['name' => 'Lan']);
        $code = null;

        $url = $this->actingAs($user)->postJson('/settings/notifications/telegram')->assertOk()->json('data.url');
        $this->assertMatchesRegularExpression('~^https://t\.me/tm_test_bot\?start=([A-Za-z0-9]{32})$~', $url);
        $code = substr($url, -32);

        Http::fake([
            self::TG.'/getUpdates' => Http::response(['ok' => true, 'result' => [
                ['update_id' => 40, 'message' => ['text' => '/start '.str_repeat('x', 32), 'chat' => ['id' => 1], 'from' => ['username' => 'la']]],
                ['update_id' => 41, 'message' => ['text' => "/start {$code}", 'chat' => ['id' => 777001], 'from' => ['username' => 'lan_qa']]],
            ]]),
            self::TG.'/sendMessage' => Http::response(['ok' => true, 'result' => []]),
        ]);

        $this->postJson('/settings/notifications/telegram/check')->assertOk()->assertJsonPath('data.linked', true);
        $row = $user->channels()->sole();
        $this->assertSame(['777001', '@lan_qa', null], [$row->address, $row->label, $row->link_code]);
        $this->assertNotSame('777001', DB::table('user_channels')->value('address'));
        $this->assertSame('42', SystemSetting::get('telegram.offset'));
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/sendMessage') && $r['chat_id'] === '777001' && str_contains($r['text'], 'Lan'));

        // trang cài đặt không lộ chat id
        $this->assertStringNotContainsString('777001', $this->get('/settings/notifications')->getContent());

        $this->delete('/settings/notifications/telegram')->assertRedirect();
        $this->assertSame(0, $user->channels()->count());
    }

    public function test_slack_webhook_is_checked_and_tested_before_it_is_saved()
    {
        $this->turnOn('slack');
        $user = User::factory()->create();
        Http::fake(['hooks.slack.com/services/T000/B000/dead*' => Http::response('no_service', 404), 'hooks.slack.com/*' => Http::response('ok')]);

        $this->actingAs($user)->put('/settings/notifications/slack', ['webhook' => 'https://evil.example.com/services/T000/B000/abcdefXYZ123'])->assertSessionHasErrors('webhook');
        $this->put('/settings/notifications/slack', ['webhook' => 'https://hooks.slack.com/services/T000/B000/deadbeef12'])->assertSessionHasErrors('webhook');
        $this->assertSame(0, $user->channels()->count());

        $this->put('/settings/notifications/slack', ['webhook' => self::HOOK])->assertSessionHasNoErrors();
        $this->assertSame(self::HOOK, $user->channels()->sole()->address);
        $this->assertStringNotContainsString(self::HOOK, $this->get('/settings/notifications')->getContent());

        // gửi thử ngay
        $this->post('/settings/notifications/test', ['channel' => 'slack'])->assertSessionHasNoErrors();
        Http::assertSentCount(3);

        $this->delete('/settings/notifications/slack');
        $this->assertSame(0, $user->channels()->count());
        $this->post('/settings/notifications/test', ['channel' => 'slack'])->assertSessionHasErrors('channel');
    }

    public function test_channels_the_admin_has_not_turned_on_cannot_be_used()
    {
        $user = User::factory()->create();
        $this->actingAs($user)->postJson('/settings/notifications/telegram')->assertNotFound();
        $this->put('/settings/notifications/slack', ['webhook' => self::HOOK])->assertNotFound();
        $this->post('/settings/notifications/test', ['channel' => 'email'])->assertNotFound();
        $this->get('/settings/notifications')->assertInertia(fn ($p) => $p->where('channels.email.available', false)->where('telegramBot', null));
    }
}
