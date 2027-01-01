<?php

namespace App\Http\Controllers\Admin;

use App\Auth\MicrosoftLogin;
use App\Auth\Sso;
use App\Http\Controllers\Controller;
use App\Integrations\BaseUrl;
use App\Models\SocialAccount;
use App\Models\SystemSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Quản trị → Đăng nhập SSO: bật / tắt riêng từng nhà cung cấp, nhập Client ID / Secret của OAuth app,
 * tên miền được tự tạo tài khoản. Mặc định tắt hết. Secret mã hoá, chỉ hiện đuôi để nhận ra.
 */
class SsoSettingsController extends Controller
{
    public function index(Request $request): Response
    {
        $this->adminOnly($request);
        $linked = SocialAccount::query()->selectRaw('provider, count(*) as n')->groupBy('provider')->pluck('n', 'provider');
        $providers = [];
        SystemSetting::warnUnreadable([
            ...array_combine(array_map(fn (string $p): string => "sso.{$p}.secret", Sso::PROVIDERS), array_map(fn (string $p): string => (string) __("sso.provider.{$p}"), Sso::PROVIDERS)),
            'recaptcha.secret' => 'reCAPTCHA',
        ]);

        foreach (Sso::PROVIDERS as $p) {
            $providers[$p] = [
                'on' => SystemSetting::flag("sso.{$p}.on"),
                'client_id' => SystemSetting::get("sso.{$p}.client_id"),
                'secret_hint' => SystemSetting::secret("sso.{$p}.secret") === null ? null : SystemSetting::get("sso.{$p}.secret_hint"),
                'callback' => Sso::callbackUrl($p),
                ...($p === 'gitlab' ? ['host' => SystemSetting::get('sso.gitlab.host')] : []),
                ...($p === 'microsoft' ? ['tenant' => SystemSetting::get('sso.microsoft.tenant')] : []),
                'linked' => (int) ($linked[$p] ?? 0),
            ];
        }

        return Inertia::render('admin/sso', [
            'providers' => $providers,
            'domains' => (string) SystemSetting::get('sso.domains', ''),
            'recaptcha' => [
                'on' => SystemSetting::flag('recaptcha.on'),
                'site_key' => SystemSetting::get('recaptcha.site_key'),
                'secret_hint' => SystemSetting::secret('recaptcha.secret') === null ? null : SystemSetting::get('recaptcha.secret_hint'),
                'forced_off' => (bool) config('services.recaptcha.off'),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $this->adminOnly($request);
        $rules = ['domains' => ['nullable', 'string', 'max:500', 'regex:/^[A-Za-z0-9.\-,;\s@]*$/']];

        foreach (Sso::PROVIDERS as $p) {
            $rules["{$p}.on"] = ['required', 'boolean'];
            $rules["{$p}.client_id"] = ['nullable', 'string', 'max:200', 'regex:/^[A-Za-z0-9._\-]+$/'];
            $rules["{$p}.secret"] = ['nullable', 'string', 'max:200'];
        }

        $data = $request->validate([...$rules, 'gitlab.host' => ['nullable', 'string', 'max:200'], 'microsoft.tenant' => ['nullable', 'string', 'max:200']]);
        $host = trim((string) ($data['gitlab']['host'] ?? ''));
        $host = $host === '' ? null : BaseUrl::clean($host) ?? throw ValidationException::withMessages(['gitlab.host' => __('integrations.error.base_url')]);

        $tenant = Str::lower(trim((string) ($data['microsoft']['tenant'] ?? ''))) ?: null;

        if ($tenant === null ? $data['microsoft']['on'] : preg_match(MicrosoftLogin::TENANT, $tenant) !== 1) {
            throw ValidationException::withMessages(['microsoft.tenant' => __('sso.admin.need_tenant')]);
        }

        // kiểm hết rồi mới ghi: form bị từ chối thì không được đổi dở dang, nhất là không được gỡ tài khoản đã nối
        foreach (Sso::PROVIDERS as $p) {
            $missing = trim((string) ($data[$p]['client_id'] ?? '')) === '' || (trim((string) ($data[$p]['secret'] ?? '')) === '' && SystemSetting::secret("sso.{$p}.secret") === null);

            if ($data[$p]['on'] && $missing) {
                throw ValidationException::withMessages(["{$p}.client_id" => __('sso.admin.need_keys', ['provider' => __("sso.provider.{$p}")])]);
            }
        }

        DB::transaction(fn () => $this->save($request, $data, $host, $tenant));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('sso.admin.saved')]);

        return back();
    }

    /** @param  array<string, mixed>  $data  đã kiểm đủ */
    private function save(Request $request, array $data, ?string $host, ?string $tenant): void
    {
        $changed = [];

        if ($tenant !== SystemSetting::get('sso.microsoft.tenant')) {
            $changed[] = 'microsoft.tenant';
            SystemSetting::put('sso.microsoft.tenant', $tenant);
        }

        // tài khoản đã nối thuộc máy chủ cũ: số tài khoản của máy chủ mới trùng số là vào nhầm người
        if ($host !== SystemSetting::get('sso.gitlab.host')) {
            $changed[] = 'gitlab.host';
            SystemSetting::put('sso.gitlab.host', $host);
            SocialAccount::query()->where('provider', 'gitlab')->delete();
        }

        foreach (Sso::PROVIDERS as $p) {
            $values = $data[$p];
            $clientId = trim((string) ($values['client_id'] ?? '')) ?: null;
            $secret = trim((string) ($values['secret'] ?? ''));

            if ($clientId !== SystemSetting::get("sso.{$p}.client_id")) {
                $changed[] = "{$p}.client_id";
                SystemSetting::put("sso.{$p}.client_id", $clientId);
            }

            if ($secret !== '') {
                $changed[] = "{$p}.secret";
                SystemSetting::putSecret("sso.{$p}.secret", $secret);
                SystemSetting::put("sso.{$p}.secret_hint", '…'.substr($secret, -4));
            }

            if (SystemSetting::flag("sso.{$p}.on") !== (bool) $values['on']) {
                $changed[] = "{$p}.".($values['on'] ? 'on' : 'off');
            }

            SystemSetting::put("sso.{$p}.on", $values['on'] ? '1' : '0');
        }

        $domains = implode(', ', Sso::normalizeDomains((string) ($data['domains'] ?? '')));

        if ($domains !== (string) SystemSetting::get('sso.domains', '')) {
            $changed[] = 'domains';
            SystemSetting::put('sso.domains', $domains === '' ? null : $domains);
        }

        if ($changed !== []) {
            activity('sso')->causedBy($request->user())->event('sso_settings_updated')->withProperties(['changed' => $changed])->log('sso_settings_updated');
        }
    }

    /** Xoá Client ID / Secret của một nhà cung cấp và tắt nó; tài khoản đã nối vẫn giữ, bật lại là dùng được */
    public function forget(Request $request, string $provider): RedirectResponse
    {
        $this->adminOnly($request);
        abort_unless(in_array($provider, Sso::PROVIDERS, true), 404);

        foreach (['on', 'client_id', 'secret', 'secret_hint'] as $key) {
            SystemSetting::put("sso.{$provider}.{$key}", null);
        }

        activity('sso')->causedBy($request->user())->event('sso_keys_removed')->withProperties(['provider' => $provider])->log('sso_keys_removed');
        Inertia::flash('toast', ['type' => 'success', 'message' => __('sso.admin.removed', ['provider' => __("sso.provider.{$provider}")])]);

        return back();
    }

    private function adminOnly(Request $request): void
    {
        abort_unless($request->user()->is_admin, 403);
    }
}
