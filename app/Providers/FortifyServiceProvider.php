<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Auth\Recaptcha;
use App\Auth\Sso;
use App\Http\Controllers\Auth\ResetLinkController;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Controllers\PasswordResetLinkController;
use Symfony\Component\HttpFoundation\Response;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // route của Fortify giữ nguyên, thêm bước reCAPTCHA ở trang Quên mật khẩu
        $this->app->bind(PasswordResetLinkController::class, ResetLinkController::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::createUsersUsing(CreateNewUser::class);

        // Tài khoản bị khoá hoặc chưa nhận lời mời: từ chối như sai mật khẩu (không lộ tài khoản nào tồn tại)
        Fortify::authenticateUsing(function (Request $request) {
            Recaptcha::check($request);
            $user = User::query()->where('email', Str::lower(trim((string) $request->input('email'))))->first();

            if (! $user || ! Hash::check((string) $request->input('password'), $user->password)) {
                return null;
            }

            if ($user->disabled_at !== null || ($user->invited_at !== null && $user->invitation_accepted_at === null)) {
                return null;
            }

            return $user;
        });
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/login', [
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'canRegister' => Features::enabled(Features::registration()),
            'status' => $request->session()->get('status'),
            // nút Đăng nhập bằng Google / GitHub: chỉ nhà cung cấp Admin đã bật và nhập đủ khoá
            'sso' => Sso::enabled(),
            'captcha' => Recaptcha::siteKey(),
        ]));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/reset-password', [
            'email' => $request->email,
            'token' => $request->route('token'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/forgot-password', [
            'status' => $request->session()->get('status'),
            'captcha' => Recaptcha::siteKey(),
        ]));

        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/verify-email', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/two-factor-challenge'));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/confirm-password'));
    }

    /**
     * Chống dò mật khẩu, mã 2 lớp: chỉ đếm lần sai, quá 5 lần trong một phút thì báo ngay dưới ô nhập, không trả 429.
     * Ngoài các chỗ này hệ thống không giới hạn tần suất ở đâu nữa (người dùng chốt 24-12-2026, RateLimitTest canh).
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('login', fn (Request $request) => $this->guard(
            Str::transliterate(Str::lower((string) $request->input(Fortify::username())).'|'.$request->ip()), Fortify::username(),
        ));
        RateLimiter::for('two-factor', fn (Request $request) => $this->guard(
            (string) ($request->session()->get('login.id') ?? $request->ip()), $request->filled('recovery_code') ? 'recovery_code' : 'code',
        ));
        RateLimiter::for('confirm-password', fn (Request $request) => $this->guard((string) $request->user()?->getAuthIdentifier(), 'password'));
        RateLimiter::for('password-change', fn (Request $request) => $this->guard((string) $request->user()?->getAuthIdentifier(), 'current_password'));

        // passkey là chữ ký số, không dò được; link xác minh email đã ký sẵn
        RateLimiter::for('unlimited', fn () => Limit::none());
    }

    private function guard(string $key, string $field): Limit
    {
        return Limit::perMinute(5)->by($key)
            ->after(fn (Response $response): bool => $response->getStatusCode() === 422
                || (in_array('errors', (array) session('_flash.new', []), true) && session('errors')?->has($field)))
            ->response(fn (Request $request, array $headers) => throw ValidationException::withMessages([
                $field => __('auth.throttle', ['seconds' => $headers['Retry-After'] ?? 60]),
            ]));
    }
}
