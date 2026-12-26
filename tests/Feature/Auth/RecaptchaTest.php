<?php

namespace Tests\Feature\Auth;

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** reCAPTCHA ở form đăng nhập: mặc định tắt, Admin bật được khi khoá chạy thật, hỏng thì không khoá mọi người ở ngoài. */
class RecaptchaTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        SystemSetting::forget();
        Http::preventStrayRequests();
    }

    private function turnOn(): void
    {
        SystemSetting::put('recaptcha.on', '1');
        SystemSetting::put('recaptcha.site_key', 'site-key-123');
        SystemSetting::putSecret('recaptcha.secret', 'secret-abc-9876');
    }

    /** @param  array<string, mixed>  $body */
    private function google(array $body, int $status = 200): void
    {
        Http::fake(['www.google.com/recaptcha/*' => Http::response($body, $status)]);
    }

    public function test_login_does_not_ask_until_an_admin_turns_it_on()
    {
        $user = User::factory()->create();
        $page = $this->get('/login')->assertInertia(fn ($p) => $p->where('captcha', null));
        $this->assertStringNotContainsString('google.com', (string) $page->headers->get('Content-Security-Policy'));
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasNoErrors();
        $this->assertAuthenticated();
    }

    public function test_login_needs_a_valid_token_once_it_is_on()
    {
        $this->turnOn();
        $user = User::factory()->create();
        $page = $this->get('/login')->assertInertia(fn ($p) => $p->where('captcha', 'site-key-123'))->assertDontSee('secret-abc-9876');
        $this->assertStringContainsString('https://www.google.com/recaptcha/', (string) $page->headers->get('Content-Security-Policy'));

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('captcha');
        $this->google(['success' => false, 'error-codes' => ['timeout-or-duplicate']]);
        $this->post('/login', ['email' => $user->email, 'password' => 'password', 'captcha' => 'old'])->assertSessionHasErrors('captcha');
        $this->assertGuest();
    }

    public function test_the_token_is_checked_once_per_login_and_never_replaces_the_password()
    {
        $this->turnOn();
        $user = User::factory()->create();
        $this->google(['success' => true]);
        $this->post('/login', ['email' => $user->email, 'password' => 'sai', 'captcha' => 'tok'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->post('/login', ['email' => $user->email, 'password' => 'password', 'captcha' => 'tok2'])->assertSessionHasNoErrors();
        $this->assertAuthenticated();
        Http::assertSentCount(2);
        Http::assertSent(fn ($r) => $r['secret'] === 'secret-abc-9876' && $r['response'] === 'tok2' && ! isset($r['remoteip']));
    }

    public function test_google_being_down_or_a_dead_key_does_not_lock_everyone_out()
    {
        $this->turnOn();
        $user = User::factory()->create();

        foreach ([fn () => throw new ConnectionException('down'), Http::response('', 503), Http::response(['success' => false, 'error-codes' => ['invalid-input-secret']])] as $answer) {
            Http::swap(new Factory);
            Http::fake(['www.google.com/recaptcha/*' => $answer]);
            $this->post('/login', ['email' => $user->email, 'password' => 'password', 'captcha' => 'tok'])->assertSessionHasNoErrors();
            $this->assertAuthenticated();
            $this->post('/logout');
        }
    }

    public function test_the_env_switch_turns_it_off_when_nobody_can_sign_in()
    {
        $this->turnOn();
        config(['services.recaptcha.off' => true]);
        $user = User::factory()->create();
        $this->get('/login')->assertInertia(fn ($p) => $p->where('captcha', null));
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasNoErrors();
        $this->assertAuthenticated();
    }

    public function test_admin_can_only_turn_it_on_with_keys_that_work()
    {
        $this->actingAs($this->admin());
        $keys = ['on' => true, 'site_key' => 'site-key-123', 'secret' => 'secret-abc-9876'];

        $this->put('/admin/sso/recaptcha', ['on' => true])->assertSessionHasErrors('site_key');
        $this->put('/admin/sso/recaptcha', $keys)->assertSessionHasErrors('captcha');
        $this->google(['success' => false, 'error-codes' => ['invalid-input-secret']]);
        $this->put('/admin/sso/recaptcha', $keys + ['captcha' => 'tok'])->assertSessionHasErrors('secret');
        $this->assertFalse(SystemSetting::flag('recaptcha.on'));

        Http::swap(new Factory);
        $this->google(['success' => true]);
        $this->put('/admin/sso/recaptcha', $keys + ['captcha' => 'tok'])->assertSessionHasNoErrors();
        $this->assertTrue(SystemSetting::flag('recaptcha.on'));
        $this->assertStringNotContainsString('9876', (string) DB::table('system_settings')->where('key', 'recaptcha.secret')->value('value'));
        $this->get('/admin/sso')->assertInertia(fn ($p) => $p->where('recaptcha.on', true)->where('recaptcha.secret_hint', '…9876')->missing('recaptcha.secret'))
            ->assertDontSee('secret-abc-9876');
        $this->assertDatabaseHas('activity_log', ['event' => 'recaptcha_updated']);

        // tắt thì không cần tick; xoá khoá là sạch
        $this->put('/admin/sso/recaptcha', ['on' => false, 'site_key' => 'site-key-123'])->assertSessionHasNoErrors();
        $this->assertFalse(SystemSetting::flag('recaptcha.on'));
        $this->delete('/admin/sso/recaptcha')->assertSessionHasNoErrors();
        $this->assertNull(SystemSetting::get('recaptcha.secret'));
    }

    public function test_only_admins_change_it()
    {
        $this->actingAs(User::factory()->create());
        $this->put('/admin/sso/recaptcha', ['on' => false])->assertForbidden();
        $this->delete('/admin/sso/recaptcha')->assertForbidden();
    }
}
