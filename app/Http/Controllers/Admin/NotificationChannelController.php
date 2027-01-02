<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use App\Models\UserChannel;
use App\Notifications\ChannelMailNotification;
use App\Notify\Deliver;
use App\Notify\MailServer;
use App\Notify\NotifyError;
use App\Notify\Telegram;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Quản trị → Kênh thông báo: Admin bật / tắt email, Telegram, Slack cho cả hệ thống, nhập máy chủ gửi mail và token
 * Telegram bot. Mật khẩu, token mã hoá, không trả ra trình duyệt. Chưa nhập máy chủ mail thì dùng MAIL_* của .env.
 */
class NotificationChannelController extends Controller
{
    private const CHANNELS = ['email', 'telegram', 'slack'];

    public function index(Request $request): Response
    {
        $this->adminOnly($request);
        $linked = UserChannel::query()->whereNotNull('linked_at')->selectRaw('channel, count(*) as n')->groupBy('channel')->pluck('n', 'channel');
        MailServer::apply();
        $mailer = (string) config('mail.default');
        SystemSetting::warnUnreadable(['mail.password' => __('notify.channel.email'), 'telegram.token' => __('notify.channel.telegram')]);

        return Inertia::render('admin/notifications', [
            'email' => [
                'on' => SystemSetting::flag('notify.email'),
                'mailer' => $mailer,
                'host' => $mailer === 'smtp' ? config('mail.mailers.smtp.host') : null,
                'from' => config('mail.from.address'),
                'sends' => ! in_array($mailer, ['log', 'array'], true),
                'server' => MailServer::form(),
            ],
            'telegram' => [
                'on' => SystemSetting::flag('notify.telegram'),
                'bot' => SystemSetting::get('telegram.bot'),
                'token_hint' => SystemSetting::secret('telegram.token') === null ? null : SystemSetting::get('telegram.token_hint'),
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
        $mail = $this->mailData($request);

        if (! empty($data['telegram_token'])) {
            try {
                $me = (new Telegram($data['telegram_token']))->me();
            } catch (NotifyError $e) {
                throw ValidationException::withMessages(['telegram_token' => __("notify.error.{$e->reason}")]);
            }

            // bot khác: mọi người phải bấm Start với bot mới, giữ liên kết cũ thì trang báo đã nối mà tin không tới
            $old = SystemSetting::get('telegram.bot');
            $old !== null && $old !== (string) $me['username'] && UserChannel::query()->where('channel', 'telegram')->delete();
            SystemSetting::putSecret('telegram.token', $data['telegram_token']);
            SystemSetting::put('telegram.bot', (string) $me['username']);
            SystemSetting::put('telegram.token_hint', '…'.substr($data['telegram_token'], -4));
            SystemSetting::put('telegram.offset', null);
        }

        if ($data['telegram'] && SystemSetting::secret('telegram.token') === null) {
            throw ValidationException::withMessages(['telegram_token' => __('notify.error.token_required')]);
        }

        $mailChanged = [];

        if ($mail !== null) {
            $before = MailServer::form();
            MailServer::save($mail['server'], $mail['password']);
            $fields = array_keys(array_diff_assoc(MailServer::form(), $before));
            $fields = array_diff($fields, ['has_password']);

            if ($mail['password'] !== null) {
                $fields[] = 'password';
            }

            // tên khoá trùng audit.field.* để Nhật ký hoạt động đọc được
            $mailChanged = array_values(array_map(fn (string $field) => "mail_{$field}", $fields));
        }

        $changed = [];

        foreach (self::CHANNELS as $channel) {
            $old = SystemSetting::flag("notify.{$channel}");

            if ($old !== (bool) $data[$channel]) {
                $changed[(bool) $data[$channel] ? 'channels_on' : 'channels_off'][] = $channel;
            }

            SystemSetting::put("notify.{$channel}", $data[$channel] ? '1' : '0');
        }

        if ($changed !== [] || ! empty($data['telegram_token']) || $mailChanged !== []) {
            activity('notify')->causedBy($request->user())->event('notify_settings_updated')
                ->withProperties(array_filter([...$changed, 'telegram_token' => ! empty($data['telegram_token']), 'mail_server' => $mailChanged]))
                ->log('notify_settings_updated');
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

    /** Gỡ máy chủ mail đã nhập trên web: quay về MAIL_* của .env */
    public function removeMail(Request $request): RedirectResponse
    {
        $this->adminOnly($request);
        MailServer::remove();
        activity('notify')->causedBy($request->user())->event('notify_mail_removed')->log('notify_mail_removed');
        Inertia::flash('toast', ['type' => 'success', 'message' => __('notify.admin.mail_removed')]);

        return back();
    }

    /** Gửi thử email tới địa chỉ Admin nhập, ngay lúc bấm, để kiểm cấu hình máy chủ gửi mail */
    public function testEmail(Request $request): RedirectResponse
    {
        $this->adminOnly($request);
        $user = $request->user();
        $to = $request->validate(['test_to' => ['required', 'string', 'email', 'max:200']])['test_to'];
        MailServer::apply();
        Mail::forgetMailers();

        try {
            Deliver::inLocale($user, fn () => Notification::route('mail', $to)->notifyNow(new ChannelMailNotification(
                __('notify.test.text'), __('notify.test.title', ['app' => config('app.name')]), url('/admin/notifications'),
            )));
            Inertia::flash('toast', ['type' => 'success', 'message' => __('notify.admin.email_sent', ['email' => $to])]);
        } catch (Throwable $e) {
            report($e);
            // lý do máy chủ mail trả về giúp sửa đúng chỗ; không để lộ mật khẩu
            $password = (string) config('mail.mailers.smtp.password');
            $reason = $password === '' ? $e->getMessage() : str_replace([$password, base64_encode($password)], '***', $e->getMessage());
            $message = match (true) {
                str_contains($reason, 'TLS required') => __('notify.error.mail_no_tls', ['host' => config('mail.mailers.smtp.host'), 'port' => config('mail.mailers.smtp.port')]),
                str_contains($reason, 'Failed to authenticate') => __('notify.error.mail_auth'),
                default => __('notify.error.mail_failed', ['reason' => Str::limit($reason, 200)]),
            };
            Inertia::flash('toast', ['type' => 'error', 'message' => $message]);
        }

        return back();
    }

    /**
     * Phần máy chủ mail của form; null = không đổi gì (chỉ bật tắt kênh, hoặc để trống hết và đang dùng .env).
     *
     * @return array{server: array{host: string, port: int, encryption: string, username: string|null, from: string, from_name: string|null}, password: string|null}|null
     */
    private function mailData(Request $request): ?array
    {
        $typed = collect(['mail_host', 'mail_port', 'mail_username', 'mail_password', 'mail_from', 'mail_from_name'])
            ->contains(fn (string $key) => $request->filled($key));
        $sent = $request->hasAny(['mail_host', 'mail_port', 'mail_from']);

        if (! $sent || (! $typed && ! MailServer::configured())) {
            return null;
        }

        $data = $request->validate([
            'mail_host' => ['required', 'string', 'max:200', 'regex:~^[A-Za-z0-9.-]+$~'],
            'mail_port' => ['nullable', 'integer', 'between:1,65535'],
            'mail_encryption' => ['required', Rule::in(MailServer::ENCRYPTIONS)],
            'mail_username' => ['nullable', 'string', 'max:200'],
            'mail_password' => ['nullable', 'string', 'max:500'],
            'mail_from' => ['required', 'email', 'max:200'],
            'mail_from_name' => ['nullable', 'string', 'max:100'],
        ]);
        $server = [
            'host' => $data['mail_host'], 'port' => (int) ($data['mail_port'] ?? ($data['mail_encryption'] === 'ssl' ? 465 : 587)), 'encryption' => $data['mail_encryption'],
            'username' => $data['mail_username'] ?? null, 'from' => $data['mail_from'], 'from_name' => $data['mail_from_name'] ?? null,
        ];
        $password = $data['mail_password'] ?? null;
        $old = MailServer::form();

        // đổi máy chủ hay tài khoản thì phải nhập lại mật khẩu: không gửi mật khẩu đã lưu sang máy chủ khác
        $moved = [$old['host'], $old['port'], $old['username']] !== [$server['host'], $server['port'], $server['username']];

        if ($server['username'] !== null && $password === null && ($moved || ! $old['has_password'])) {
            throw ValidationException::withMessages(['mail_password' => __('notify.error.mail_password_required')]);
        }

        return ['server' => $server, 'password' => $password];
    }

    private function adminOnly(Request $request): void
    {
        abort_unless($request->user()->is_admin, 403);
    }
}
