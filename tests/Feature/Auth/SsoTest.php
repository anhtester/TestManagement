<?php

namespace Tests\Feature\Auth;

use App\Models\SocialAccount;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
        $page = ['google' => ['on' => false, 'client_id' => '', 'secret' => ''], 'github' => ['on' => false, 'client_id' => '', 'secret' => ''], 'domains' => ''];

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
        Socialite::fake('google', $this->social('g-2', 'new@tpone.group', ['email_verified' => true]));
        $this->get('/auth/google/callback')->assertSessionHasErrors('sso');
        $this->assertGuest();
        $this->assertDatabaseHas('activity_log', ['event' => 'login_failed', 'properties->via' => 'google', 'properties->reason' => 'no_account', 'properties->email' => 'new@tpone.group']);

        // tên miền được phép: tự tạo tài khoản, không có quyền Admin
        SystemSetting::put('sso.domains', 'tpone.group');
        $this->get('/auth/google/callback')->assertRedirect('/dashboard');
        $created = User::query()->where('email', 'new@tpone.group')->sole();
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
}
