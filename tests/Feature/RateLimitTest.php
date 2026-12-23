<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Người dùng chốt 24-12-2026: hệ thống riêng, không để ai gặp 429. Chỉ chặn dò mật khẩu, và báo ngay ở form. */
class RateLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_the_password_guards_are_limited(): void
    {
        $limits = collect(Route::getRoutes())->flatMap(fn ($route) => array_filter(
            app('router')->gatherRouteMiddleware($route), fn ($m) => is_string($m) && Str::contains($m, 'Throttle'),
        ))->map(fn (string $m) => Str::after($m, ':'))->unique()->sort()->values()->all();

        $this->assertSame(['confirm-password', 'login', 'password-change', 'two-factor', 'unlimited'], $limits);
    }

    public function test_wrong_passwords_are_stopped_with_a_message_on_the_form(): void
    {
        $user = User::factory()->create();
        $login = fn (string $password) => $this->from('/login')->post(route('login.store'), ['email' => $user->email, 'password' => $password]);

        for ($i = 0; $i < 5; $i++) {
            $login('sai-mat-khau')->assertRedirect('/login')->assertSessionHasErrors(['email' => __('auth.failed')]);
        }

        // đúng mật khẩu cũng phải chờ, nếu không thì vẫn dò được
        $login('password')->assertRedirect('/login')->assertSessionHasErrors('email');
        $this->assertStringContainsString('giây', session('errors')->first('email'));
        $this->assertGuest();

        $this->travel(61)->seconds();
        $login('password');
        $this->assertAuthenticatedAs($user);
    }

    public function test_correct_logins_are_never_counted(): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i < 8; $i++) {
            $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
            $this->assertAuthenticatedAs($user);
            $this->post(route('logout'));
        }
    }

    public function test_guessing_the_current_password_is_stopped_but_a_weak_new_one_is_not(): void
    {
        $user = User::factory()->create();
        $change = fn (string $current, string $new) => $this->actingAs($user)->from('/settings/security')
            ->put('/settings/password', ['current_password' => $current, 'password' => $new, 'password_confirmation' => $new]);

        for ($i = 0; $i < 7; $i++) {
            $change('password', 'x')->assertSessionHasErrors('password')->assertSessionDoesntHaveErrors('current_password');
        }

        for ($i = 0; $i < 5; $i++) {
            $change('sai-mat-khau', 'x')->assertSessionHasErrors('current_password');
        }

        $change('password', 'x')->assertRedirect('/settings/security')->assertSessionHasErrors('current_password')->assertSessionDoesntHaveErrors('password');
        $this->assertStringContainsString('giây', session('errors')->first('current_password'));
    }

    public function test_confirming_the_password_and_the_two_factor_code_are_guarded_too(): void
    {
        $user = User::factory()->withTwoFactor()->create(['two_factor_secret' => encrypt('ABCDEFGHIJKLMNOP')]);

        for ($i = 0; $i < 6; $i++) {
            $this->actingAs($user)->post(route('password.confirm.store'), ['password' => 'sai-mat-khau'])->assertSessionHasErrors('password');
        }
        $this->assertStringContainsString('giây', session('errors')->first('password'));

        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('two-factor.login'));

        for ($i = 0; $i < 6; $i++) {
            $this->post(route('two-factor.login.store'), ['code' => '000000'])->assertSessionHasErrors('code');
        }
        $this->assertStringContainsString('giây', session('errors')->first('code'));
        $this->assertGuest();
    }

    public function test_quick_clicks_are_never_refused(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        for ($i = 0; $i < 25; $i++) {
            $this->actingAs($admin)->delete('/admin/demo')->assertRedirect();
        }
    }
}
