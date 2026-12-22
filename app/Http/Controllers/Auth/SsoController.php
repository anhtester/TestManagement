<?php

namespace App\Http\Controllers\Auth;

use App\Auth\Sso;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Laravel\Socialite\Two\InvalidStateException;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Throwable;

/**
 * Đăng nhập bằng Google / GitHub, và nối thêm tài khoản Google / GitHub cho người đã đăng nhập (Cài đặt → Bảo mật).
 * Cùng một địa chỉ callback cho cả hai việc: phiên có cờ sso.link là đang nối.
 */
class SsoController extends Controller
{
    public function redirect(Request $request, string $provider): SymfonyRedirect
    {
        abort_unless(Sso::on($provider), 404);
        $request->session()->put('sso.link', $request->user() !== null);

        return Sso::driver($provider)->redirect();
    }

    public function callback(Request $request, string $provider): RedirectResponse
    {
        abort_unless(Sso::on($provider), 404);
        $linking = (bool) $request->session()->pull('sso.link', false) && $request->user() !== null;

        try {
            $social = Sso::driver($provider)->user();
        } catch (InvalidStateException) {
            return $this->fail($linking, $provider, 'state');
        } catch (Throwable $e) {
            report($e);

            return $this->fail($linking, $provider, 'failed');
        }

        if ($linking) {
            /** @var User $user */
            $user = $request->user();

            if (! Sso::link($user, $provider, $social)) {
                return $this->fail(true, $provider, 'taken');
            }

            activity('auth')->causedBy($user)->performedOn($user)->event('sso_linked')->withProperties(['provider' => $provider])->log('sso_linked');
            Inertia::flash('toast', ['type' => 'success', 'message' => __('sso.linked', ['provider' => __("sso.provider.{$provider}")])]);

            return redirect('/settings/security');
        }

        [$user, $reason] = Sso::resolve($provider, $social);

        if ($user === null) {
            return $this->fail(false, $provider, $reason ?? 'failed', (string) $social->getEmail());
        }

        // đã bật 2FA: vẫn phải nhập mã như đăng nhập bằng mật khẩu (màn two-factor-challenge của Fortify)
        if ($user->two_factor_confirmed_at !== null) {
            $request->session()->put(['login.id' => $user->getKey(), 'login.remember' => true]);

            return redirect()->route('two-factor.login');
        }

        $request->attributes->set('login_via', $provider);
        Auth::login($user, true);
        $request->session()->regenerate();

        return redirect()->intended('/dashboard');
    }

    /** Gỡ tài khoản Google / GitHub đã nối */
    public function unlink(Request $request, string $provider): RedirectResponse
    {
        abort_unless(in_array($provider, Sso::PROVIDERS, true), 404);
        /** @var User $user */
        $user = $request->user();

        if ($user->socialAccounts()->where('provider', $provider)->delete() > 0) {
            activity('auth')->causedBy($user)->performedOn($user)->event('sso_unlinked')->withProperties(['provider' => $provider])->log('sso_unlinked');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('sso.unlinked', ['provider' => __("sso.provider.{$provider}")])]);

        return back();
    }

    /**
     * Không vào / không nối được: báo lý do cho người dùng và ghi nhật ký (Admin thấy ai bị từ chối, vì sao). Lỗi để ở
     * errors.sso, trang đăng nhập hiện thành khung báo đỏ ở đầu trang.
     */
    private function fail(bool $linking, string $provider, string $reason, string $email = ''): RedirectResponse
    {
        $message = __("sso.error.{$reason}", ['email' => $email]);
        $entry = activity('auth')->event('login_failed')->withProperties(array_filter([
            'via' => $provider, 'reason' => $reason, 'email' => mb_substr($email, 0, 255), 'linking' => $linking ?: null,
        ]));

        if ($linking && request()->user()) {
            $entry->causedBy(request()->user())->performedOn(request()->user());
        }

        $entry->log('login_failed');

        if ($linking) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

            return redirect('/settings/security');
        }

        return redirect()->route('login')->withErrors(['sso' => $message]);
    }
}
