<?php

namespace Tests\Feature\Auth;

use App\Models\SocialAccount;
use App\Models\SystemSetting;
use App\Models\User;
use App\Notifications\InvitationNotification;
use App\Services\InvitationService;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Laravel\Socialite\Contracts\Factory;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialUser;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Đăng nhập bằng Google / GitHub: Admin bật riêng từng nhà cung cấp; chỉ người đã có tài khoản mới vào được. */
class SsoTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        SystemSetting::forget();
    }

    private function turnOn(string $provider): void
    {
        SystemSetting::put("sso.{$provider}.on", '1');
        SystemSetting::put("sso.{$provider}.client_id", 'client-123');
        SystemSetting::putSecret("sso.{$provider}.secret", 'secret-value-xyz');
    }

    /** @param  array<string, mixed>  $raw */
    private function social(string $id, ?string $email, array $raw = [], string $name = 'Lan QA'): SocialUser
    {
        return (new SocialUser)->setRaw($raw)->map(['id' => $id, 'email' => $email, 'name' => $name, 'nickname' => 'lan']);
    }

    public function test_admin_turns_each_provider_on_separately_and_the_secret_stays_on_the_server()
    {
        $admin = $this->admin();
        $page = ['google' => ['on' => false, 'client_id' => '', 'secret' => ''], 'microsoft' => ['on' => false, 'client_id' => '', 'secret' => '', 'tenant' => ''], 'github' => ['on' => false, 'client_id' => '', 'secret' => ''], 'gitlab' => ['on' => false, 'client_id' => '', 'secret' => '', 'host' => ''], 'domains' => ''];

        $this->get('/login')->assertInertia(fn ($p) => $p->where('sso', []));

        // bật mà chưa có khoá: báo cần khoá
        $this->actingAs($admin)->put('/admin/sso', ['google' => ['on' => true] + $page['google']] + $page)->assertSessionHasErrors('google.client_id');
        $this->put('/admin/sso', ['github' => ['on' => true, 'client_id' => 'bad id!', 'secret' => 'x']] + $page)->assertSessionHasErrors('github.client_id');

        $this->put('/admin/sso', ['github' => ['on' => true, 'client_id' => 'Ov23liAbCd12', 'secret' => 'gh-secret-1234']] + $page)->assertSessionHasNoErrors();
        $this->assertSame('gh-secret-1234', SystemSetting::secret('sso.github.secret'));
        $this->assertNotSame('gh-secret-1234', DB::table('system_settings')->where('key', 'sso.github.secret')->value('value'));

        $res = $this->get('/admin/sso')->assertOk()->assertInertia(fn ($p) => $p->component('admin/sso')
            ->where('providers.github.on', true)->where('providers.github.secret_hint', '…1234')->where('providers.google.on', false)
            ->where('providers.github.callback', url('/auth/github/callback')));
        $this->assertStringNotContainsString('gh-secret-1234', $res->getContent());
        $this->assertDatabaseHas('activity_log', ['event' => 'sso_settings_updated', 'causer_id' => $admin->id]);

        // trang đăng nhập chỉ hiện GitHub
        auth()->logout();
        $this->get('/login')->assertInertia(fn ($p) => $p->where('sso', ['github']));
        $this->get('/auth/google/redirect')->assertNotFound();

        $this->actingAs(User::factory()->create())->get('/admin/sso')->assertForbidden();
    }

    public function test_google_signs_in_an_existing_user_by_verified_email()
    {
        $this->turnOn('google');
        $user = User::factory()->create(['email' => 'lan@example.com']);
        Socialite::fake('google', $this->social('g-1', 'Lan@Example.com', ['email_verified' => true]));

        $this->get('/auth/google/callback')->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('social_accounts', ['user_id' => $user->id, 'provider' => 'google', 'provider_id' => 'g-1']);
        $this->assertDatabaseHas('activity_log', ['event' => 'login', 'causer_id' => $user->id]);
        $this->assertSame('google', DB::table('activity_log')->where('event', 'login')->latest('id')->value('properties') ? json_decode((string) DB::table('activity_log')->where('event', 'login')->latest('id')->value('properties'), true)['via'] : null);
    }

    public function test_only_known_people_get_in_unless_their_domain_is_allowed()
    {
        $this->turnOn('google');

        // email chưa xác minh: không dùng để khớp
        User::factory()->create(['email' => 'lan@example.com']);
        Socialite::fake('google', $this->social('g-1', 'lan@example.com', ['email_verified' => false]));
        $this->get('/auth/google/callback')->assertRedirect('/login')->assertSessionHasErrors('sso');
        $this->assertGuest();

        // chưa có tài khoản
        Socialite::fake('google', $this->social('g-2', 'new@example.org', ['email_verified' => true]));
        $this->get('/auth/google/callback')->assertSessionHasErrors('sso');
        $this->assertGuest();
        $this->assertDatabaseHas('activity_log', ['event' => 'login_failed', 'properties->via' => 'google', 'properties->reason' => 'no_account', 'properties->email' => 'new@example.org']);

        // tên miền được phép: tự tạo tài khoản, không có quyền Admin
        SystemSetting::put('sso.domains', 'example.org');
        $this->get('/auth/google/callback')->assertRedirect('/dashboard');
        $created = User::query()->where('email', 'new@example.org')->sole();
        $this->assertAuthenticatedAs($created);
        $this->assertFalse((bool) $created->is_admin);
        $this->assertNotNull($created->email_verified_at);
        $this->assertDatabaseHas('activity_log', ['event' => 'sso_signup', 'subject_id' => $created->id]);
    }

    public function test_locked_accounts_are_refused_and_two_factor_still_asks_for_the_code()
    {
        $this->turnOn('github');
        $locked = User::factory()->create(['email' => 'off@example.com', 'disabled_at' => now()]);
        Socialite::fake('github', $this->social('1', 'off@example.com'));
        $this->get('/auth/github/callback')->assertSessionHasErrors('sso');
        $this->assertGuest();

        $guarded = User::factory()->create(['email' => '2fa@example.com']);
        $guarded->forceFill(['two_factor_secret' => encrypt('secret'), 'two_factor_confirmed_at' => now()])->save();
        Socialite::fake('github', $this->social('2', '2fa@example.com'));
        $this->get('/auth/github/callback')->assertRedirect(route('two-factor.login'))->assertSessionHas('login.id', $guarded->id);
        $this->assertGuest();
        $this->assertNotNull($locked->refresh()->disabled_at);
    }

    public function test_a_linked_github_account_signs_in_even_if_its_email_changed()
    {
        $this->turnOn('github');
        $user = User::factory()->create(['email' => 'lan@example.com']);
        SocialAccount::query()->create(['user_id' => $user->id, 'provider' => 'github', 'provider_id' => '555']);
        Socialite::fake('github', $this->social('555', 'other@personal.dev'));

        $this->get('/auth/github/callback')->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_signing_in_with_a_second_account_does_not_replace_the_linked_one()
    {
        $this->turnOn('google');
        $user = User::factory()->create(['email' => 'lan@example.com']);
        SocialAccount::query()->create(['user_id' => $user->id, 'provider' => 'google', 'provider_id' => 'rieng']);
        Socialite::fake('google', $this->social('cong-ty', 'lan@example.com', ['email_verified' => true]));

        $this->get('/auth/google/callback')->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->assertSame('rieng', SocialAccount::query()->sole()->provider_id);
    }

    public function test_a_self_managed_gitlab_signs_people_in_through_its_own_address()
    {
        $page = ['google' => ['on' => false], 'microsoft' => ['on' => false], 'github' => ['on' => false], 'gitlab' => ['on' => true, 'client_id' => 'abc123', 'secret' => 'FAKE-secret-0000', 'host' => 'gitlab.congty.test/'], 'domains' => ''];
        $user = User::factory()->create(['email' => 'lan@example.com']);
        SocialAccount::query()->create(['user_id' => $user->id, 'provider' => 'gitlab', 'provider_id' => '7']);
        $this->actingAs($this->admin())->put('/admin/sso', ['gitlab' => ['host' => 'http://a:b@x.vn'] + $page['gitlab']] + $page)->assertSessionHasErrors('gitlab.host');
        $this->put('/admin/sso', $page)->assertSessionHasNoErrors();
        // số tài khoản của gitlab.com không được dùng cho máy chủ khác
        $this->assertSame(0, SocialAccount::count());
        auth()->logout();

        $target = (string) $this->get('/auth/gitlab/redirect')->headers->get('Location');
        $this->assertStringStartsWith('https://gitlab.congty.test/oauth/authorize?', $target);
        parse_str((string) parse_url($target, PHP_URL_QUERY), $query);

        $sent = [];
        $answers = new MockHandler([new Response(200, [], '{"access_token":"FAKE-access"}'), new Response(200, [], '{"id":7,"username":"lan","name":"Lan","email":"lan@example.com","avatar_url":null,"confirmed_at":"2026-01-01T00:00:00Z"}')]);
        $stack = HandlerStack::create($answers);
        $stack->push(Middleware::history($sent));
        config(['services.gitlab.guzzle' => ['handler' => $stack]]);
        app(Factory::class)->forgetDrivers(); // yêu cầu thật nào cũng dựng driver mới
        $this->get('/auth/gitlab/callback?code=x&state='.$query['state'])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->assertSame(['https://gitlab.congty.test/oauth/token', 'https://gitlab.congty.test/api/v4/user'], array_map(fn ($s) => (string) $s['request']->getUri(), $sent));
        $this->assertSame('Bearer FAKE-access', $sent[1]['request']->getHeaderLine('Authorization'));
    }

    public function test_an_unverified_email_never_opens_someone_elses_account()
    {
        $this->turnOn('gitlab');
        // GitLab chưa xác minh email
        User::factory()->create(['email' => 'lan@example.com']);
        Socialite::fake('gitlab', $this->social('9', 'lan@example.com', ['confirmed_at' => null]));
        $this->get('/auth/gitlab/callback')->assertSessionHasErrors('sso');

        // tài khoản ở đây tự đổi email thành email của người khác, chưa xác minh
        $squatter = User::factory()->unverified()->create(['email' => 'boss@example.com']);
        Socialite::fake('gitlab', $this->social('10', 'boss@example.com', ['confirmed_at' => '2026-01-01']));
        $this->get('/auth/gitlab/callback')->assertSessionHasErrors('sso');
        $this->assertGuest();
        $this->assertSame(0, $squatter->socialAccounts()->count());
    }

    public function test_the_invitation_link_stops_working_after_signing_in_another_way()
    {
        $this->turnOn('google');
        $user = User::factory()->unverified()->create(['email' => 'lan@example.com']);
        Notification::fake();
        app(InvitationService::class)->send($user, null);
        $token = '';
        Notification::assertSentTo($user, InvitationNotification::class, function (InvitationNotification $n) use (&$token, $user) {
            return preg_match('~/invitation/([\\w-]+)~', $n->toMail($user)->actionUrl, $m) === 1 && ($token = $m[1]) !== '';
        });
        $this->get("/invitation/{$token}")->assertInertia(fn ($p) => $p->where('valid', true));

        Socialite::fake('google', $this->social('g-1', 'lan@example.com', ['email_verified' => true]));
        $this->get('/auth/google/callback')->assertRedirect('/dashboard');
        auth()->logout();
        $this->get("/invitation/{$token}")->assertInertia(fn ($p) => $p->where('valid', false));
        $this->post("/invitation/{$token}", ['password' => 'Password-123', 'password_confirmation' => 'Password-123'])->assertStatus(410);
        $this->assertGuest();
    }

    public function test_people_connect_and_disconnect_their_own_accounts_from_settings()
    {
        $this->turnOn('github');
        $lan = User::factory()->create();
        $other = User::factory()->create();
        SocialAccount::query()->create(['user_id' => $other->id, 'provider' => 'github', 'provider_id' => '999']);

        // đang đăng nhập bấm Nối: callback nối vào chính người đó, không đổi người đăng nhập
        Socialite::fake('github', $this->social('777', 'lan-gh@personal.dev'));
        $this->actingAs($lan)->get('/auth/github/redirect')->assertRedirect();
        $this->get('/auth/github/callback')->assertRedirect('/settings/security');
        $this->assertDatabaseHas('social_accounts', ['user_id' => $lan->id, 'provider' => 'github', 'provider_id' => '777']);
        $this->assertAuthenticatedAs($lan);

        // tài khoản GitHub của người khác: không nối
        Socialite::fake('github', $this->social('999', 'x@personal.dev'));
        $this->get('/auth/github/redirect');
        $this->get('/auth/github/callback')->assertRedirect('/settings/security');
        $this->assertSame('777', $lan->socialAccounts()->sole()->provider_id);

        $this->delete('/settings/sso/github')->assertRedirect();
        $this->assertSame(0, $lan->socialAccounts()->count());
        $this->assertDatabaseHas('activity_log', ['event' => 'sso_unlinked', 'causer_id' => $lan->id]);
    }

    public function test_microsoft_only_lets_members_of_the_configured_tenant_in()
    {
        $page = ['google' => ['on' => false], 'github' => ['on' => false], 'gitlab' => ['on' => false], 'domains' => ''];
        $keys = ['on' => true, 'client_id' => 'abc-123', 'secret' => 'FAKE-secret-0000'];
        $user = User::factory()->create(['email' => 'lan@congty.test']);
        $this->actingAs($this->admin());

        // địa chỉ chung nhận mọi tenant: ai cũng tự đặt được email của người khác ở tenant của mình
        foreach (['', 'common', 'organizations', 'consumers', 'a/b.c'] as $tenant) {
            $this->put('/admin/sso', ['microsoft' => ['tenant' => $tenant] + $keys] + $page)->assertSessionHasErrors('microsoft.tenant');
        }
        $this->put('/admin/sso', ['microsoft' => ['tenant' => 'CongTy.onmicrosoft.com'] + $keys] + $page)->assertSessionHasNoErrors();
        auth()->logout();
        $this->get('/login')->assertInertia(fn ($p) => $p->where('sso', ['microsoft']));

        $signIn = function (array $profile) use (&$sent) {
            $target = (string) $this->get('/auth/microsoft/redirect')->headers->get('Location');
            $this->assertStringStartsWith('https://login.microsoftonline.com/congty.onmicrosoft.com/oauth2/v2.0/authorize?', $target);
            parse_str((string) parse_url($target, PHP_URL_QUERY), $query);
            $this->assertStringContainsString('User.Read', $query['scope']);
            $sent = [];
            $stack = HandlerStack::create(new MockHandler([new Response(200, [], (string) json_encode(['access_token' => 'FAKE'])), new Response(200, [], (string) json_encode($profile))]));
            $stack->push(Middleware::history($sent));
            config(['services.microsoft.guzzle' => ['handler' => $stack]]);
            Socialite::forgetDrivers();

            return $this->get('/auth/microsoft/callback?code=x&state='.$query['state']);
        };

        // khách mời của tenant: email không do tenant quản lý
        $signIn(['id' => 'g-1', 'displayName' => 'Khách', 'mail' => 'lan@congty.test', 'userPrincipalName' => 'lan_congty.test#EXT#@congty.onmicrosoft.com'])->assertSessionHasErrors('sso');
        $this->assertGuest();

        $signIn(['id' => 'm-1', 'displayName' => 'Lan', 'mail' => 'Lan@congty.test', 'userPrincipalName' => 'lan@congty.onmicrosoft.com'])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('social_accounts', ['user_id' => $user->id, 'provider' => 'microsoft', 'provider_id' => 'm-1']);
        $this->assertSame(['login.microsoftonline.com', 'graph.microsoft.com'], array_map(fn ($s) => $s['request']->getUri()->getHost(), $sent));
    }
}
