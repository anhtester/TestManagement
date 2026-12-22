<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use App\Models\UserChannel;
use App\Notify\Deliver;
use App\Notify\NotifyError;
use App\Notify\Telegram;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Quản trị → Kênh thông báo: Admin bật / tắt email, Telegram, Slack cho cả hệ thống và nhập token Telegram bot.
 * Token mã hoá, không trả ra trình duyệt. Máy chủ gửi mail lấy từ .env (trình cài đặt ghi lúc cài).
 */
class NotificationChannelController extends Controller
{
    private const CHANNELS = ['email', 'telegram', 'slack'];

    public function index(Request $request): Response
    {
        $this->adminOnly($request);
        $linked = UserChannel::query()->whereNotNull('linked_at')->selectRaw('channel, count(*) as n')->groupBy('channel')->pluck('n', 'channel');
        $mailer = (string) config('mail.default');

        return Inertia::render('admin/notifications', [
            'email' => [
                'on' => SystemSetting::flag('notify.email'),
                'mailer' => $mailer,
                'host' => $mailer === 'smtp' ? config('mail.mailers.smtp.host') : null,
                'from' => config('mail.from.address'),
                'sends' => ! in_array($mailer, ['log', 'array'], true),
            ],
            'telegram' => [
                'on' => SystemSetting::flag('notify.telegram'),
                'bot' => SystemSetting::get('telegram.bot'),
                'token_hint' => SystemSetting::get('telegram.token_hint'),
                'linked' => (int) ($linked['telegram'] ?? 0),
            ],
            'slack' => [
                'on' => SystemSetting::flag('notify.slack'),
                'linked' => (int) ($linked['slack'] ?? 0),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $this->adminOnly($request);
        $data = $request->validate([
            'email' => ['required', 'boolean'], 'telegram' => ['required', 'boolean'], 'slack' => ['required', 'boolean'],
            'telegram_token' => ['nullable', 'string', 'max:200', 'regex:~^\d{5,}:[A-Za-z0-9_-]{30,}$~'],
        ]);

        if (! empty($data['telegram_token'])) {
            try {
                $me = (new Telegram($data['telegram_token']))->me();
            } catch (NotifyError $e) {
                throw ValidationException::withMessages(['telegram_token' => __("notify.error.{$e->reason}")]);
            }

            SystemSetting::putSecret('telegram.token', $data['telegram_token']);
            SystemSetting::put('telegram.bot', (string) $me['username']);
            SystemSetting::put('telegram.token_hint', '…'.substr($data['telegram_token'], -4));
            SystemSetting::put('telegram.offset', null);
        }

        if ($data['telegram'] && SystemSetting::get('telegram.token') === null) {
            throw ValidationException::withMessages(['telegram_token' => __('notify.error.token_required')]);
        }

        $changed = [];

        foreach (self::CHANNELS as $channel) {
            $old = SystemSetting::flag("notify.{$channel}");

            if ($old !== (bool) $data[$channel]) {
                $changed[$channel] = ['old' => $old, 'new' => (bool) $data[$channel]];
            }

            SystemSetting::put("notify.{$channel}", $data[$channel] ? '1' : '0');
        }

        if ($changed !== [] || ! empty($data['telegram_token'])) {
            activity('notify')->causedBy($request->user())->event('notify_settings_updated')
                ->withProperties(['channels' => $changed, 'telegram_token' => ! empty($data['telegram_token'])])->log('notify_settings_updated');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('notify.admin.saved')]);

        return back();
    }

    /** Gỡ bot: tắt kênh Telegram, xoá token; mọi người phải nối lại khi có bot mới */
    public function removeTelegram(Request $request): RedirectResponse
    {
        $this->adminOnly($request);

        foreach (['telegram.token', 'telegram.bot', 'telegram.token_hint', 'telegram.offset'] as $key) {
            SystemSetting::put($key, null);
        }

        SystemSetting::put('notify.telegram', '0');
        UserChannel::query()->where('channel', 'telegram')->delete();
        activity('notify')->causedBy($request->user())->event('notify_telegram_removed')->log('notify_telegram_removed');
        Inertia::flash('toast', ['type' => 'success', 'message' => __('notify.admin.telegram_removed')]);

        return back();
    }

    /** Gửi thử email tới chính Admin, ngay lúc bấm, để kiểm cấu hình máy chủ gửi mail */
    public function testEmail(Request $request): RedirectResponse
    {
        $this->adminOnly($request);
        $user = $request->user();
        $error = Deliver::inLocale($user, fn () => Deliver::send($user, ['email'], [
            'text' => __('notify.test.text'), 'key' => '', 'title' => __('notify.test.title', ['app' => config('app.name')]),
            'url' => url('/admin/notifications'),
        ])['email']);

        Inertia::flash('toast', $error === null
            ? ['type' => 'success', 'message' => __('notify.admin.email_sent', ['email' => $user->email])]
            : ['type' => 'error', 'message' => __('notify.error.mail_failed')]);

        return back();
    }

    private function adminOnly(Request $request): void
    {
        abort_unless($request->user()->is_admin, 403);
    }
}
