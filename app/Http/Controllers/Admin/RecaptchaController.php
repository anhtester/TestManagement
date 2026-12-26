<?php

namespace App\Http\Controllers\Admin;

use App\Auth\Recaptcha;
use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** Quản trị → Đăng nhập SSO, thẻ reCAPTCHA. Bật hay đổi khoá thì phải tick thử, để khoá sai không chặn mọi người đăng nhập. */
class RecaptchaController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        abort_unless($request->user()->is_admin, 403);
        $data = $request->validate([
            'on' => ['required', 'boolean'],
            'site_key' => ['nullable', 'string', 'max:200', 'regex:/^[A-Za-z0-9_\-]+$/'],
            'secret' => ['nullable', 'string', 'max:200'],
            'captcha' => ['nullable', 'string', 'max:8000'],
        ]);
        $siteKey = trim((string) ($data['site_key'] ?? '')) ?: null;
        $typed = trim((string) ($data['secret'] ?? ''));
        $secret = $typed !== '' ? $typed : SystemSetting::secret('recaptcha.secret');
        $wasOn = SystemSetting::flag('recaptcha.on');
        $changed = array_keys(array_filter([
            'recaptcha.site_key' => $siteKey !== SystemSetting::get('recaptcha.site_key'),
            'recaptcha.secret' => $typed !== '' && $typed !== SystemSetting::secret('recaptcha.secret'),
        ]));

        if ($data['on'] && ($siteKey === null || $secret === null)) {
            throw ValidationException::withMessages([$siteKey === null ? 'site_key' : 'secret' => __('recaptcha.need_keys')]);
        }

        if ($data['on'] && (! $wasOn || $changed !== [])) {
            $token = (string) ($data['captcha'] ?? '');
            $result = $token === '' ? 'untested' : Recaptcha::verify($token, (string) $secret);

            if ($result !== Recaptcha::OK) {
                throw ValidationException::withMessages([$result === Recaptcha::KEYS ? 'secret' : 'captcha' => __("recaptcha.error.{$result}")]);
            }
        }

        SystemSetting::put('recaptcha.site_key', $siteKey);

        if ($typed !== '') {
            SystemSetting::putSecret('recaptcha.secret', $typed);
            SystemSetting::put('recaptcha.secret_hint', '…'.substr($typed, -4));
        }

        if ($wasOn !== (bool) $data['on']) {
            $changed[] = $data['on'] ? 'recaptcha.on' : 'recaptcha.off';
            SystemSetting::put('recaptcha.on', $data['on'] ? '1' : '0');
        }

        if ($changed !== []) {
            activity('sso')->causedBy($request->user())->event('recaptcha_updated')->withProperties(['changed' => $changed])->log('recaptcha_updated');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('sso.admin.saved')]);

        return back();
    }

    public function destroy(Request $request): RedirectResponse
    {
        abort_unless($request->user()->is_admin, 403);

        foreach (['on', 'site_key', 'secret', 'secret_hint'] as $key) {
            SystemSetting::put("recaptcha.{$key}", null);
        }

        activity('sso')->causedBy($request->user())->event('recaptcha_removed')->log('recaptcha_removed');
        Inertia::flash('toast', ['type' => 'success', 'message' => __('recaptcha.removed')]);

        return back();
    }
}
