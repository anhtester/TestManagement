<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\UserChannel;
use App\Notify\Channels;
use App\Notify\Deliver;
use App\Notify\NotifyError;
use App\Notify\Slack;
use App\Notify\TelegramLink;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Mỗi người chọn nhận thông báo ở đâu: trong app, email, Telegram, Slack. Mỗi kênh bật / tắt riêng và chọn loại
 * thông báo riêng. Kênh nào Admin chưa bật cho hệ thống thì không hiện ra.
 */
class NotificationSettingsController extends Controller
{
    public function edit(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $prefs = Channels::prefs($user);
        $rows = $user->channels()->get()->keyBy('channel');
        $channels = [];

        foreach (Channels::ALL as $channel) {
            /** @var UserChannel|null $row */
            $row = $rows->get($channel);
            $channels[$channel] = [
                'available' => Channels::systemOn($channel),
                'on' => $prefs[$channel]['on'],
                'kinds' => $prefs[$channel]['kinds'],
                'linked' => $channel === 'email' ? $user->email_verified_at !== null : (bool) $row?->linked(),
                'label' => $channel === 'email' ? $user->email : $row?->label,
            ];
        }

        return Inertia::render('settings/notifications', [
            'kinds' => User::NOTIFICATION_KINDS,
            'enabled' => array_values(array_diff(User::NOTIFICATION_KINDS, $user->muted_notifications ?? [])),
            'channels' => $channels,
            'telegramBot' => Channels::systemOn('telegram') ? SystemSetting::get('telegram.bot') : null,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $kinds = Rule::in(User::NOTIFICATION_KINDS);
        $data = $request->validate([
            'enabled' => ['present', 'array'], 'enabled.*' => ['string', $kinds],
            'channels' => ['sometimes', 'array'],
            'channels.*.on' => ['boolean'],
            'channels.*.kinds' => ['present', 'array'], 'channels.*.kinds.*' => ['string', $kinds],
        ]);

        /** @var User $user */
        $user = $request->user();
        $muted = array_values(array_diff(User::NOTIFICATION_KINDS, $data['enabled']));
        $prefs = $user->channel_prefs ?? [];

        foreach (array_intersect_key($data['channels'] ?? [], array_flip(Channels::ALL)) as $channel => $values) {
            $prefs[$channel] = ['on' => (bool) ($values['on'] ?? false), 'kinds' => array_values(array_unique($values['kinds']))];
        }

        $user->forceFill(['muted_notifications' => $muted === [] ? null : $muted, 'channel_prefs' => $prefs ?: null])->save();
        Inertia::flash('toast', ['type' => 'success', 'message' => __('settings.notifications.saved')]);

        return back();
    }

    /** Bắt đầu nối Telegram: trả link t.me/<bot>?start=<mã>, trang mở link rồi hỏi lại bằng telegramCheck */
    public function telegramLink(Request $request): JsonResponse
    {
        abort_unless(Channels::systemOn('telegram'), 404);

        return response()->json(['data' => TelegramLink::start($request->user())]);
    }

    public function telegramCheck(Request $request): JsonResponse
    {
        abort_unless(Channels::systemOn('telegram'), 404);

        try {
            TelegramLink::poll();
        } catch (NotifyError $e) {
            return response()->json(['data' => ['linked' => false, 'error' => __("notify.error.{$e->reason}")]]);
        }

        $row = Channels::linked($request->user(), 'telegram');

        return response()->json(['data' => ['linked' => $row !== null && $row->link_code === null, 'label' => $row?->label]]);
    }

    public function telegramUnlink(Request $request): RedirectResponse
    {
        if ($request->user()->channels()->where('channel', 'telegram')->delete() > 0) {
            $this->logChannel($request->user(), 'channel_unlinked', 'telegram');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('notify.telegram.unlinked')]);

        return back();
    }

    /** Lưu Slack webhook: gửi thử một tin trước, không tới được thì không lưu */
    public function slackSave(Request $request): RedirectResponse
    {
        abort_unless(Channels::systemOn('slack'), 404);
        $data = $request->validate(['webhook' => ['required', 'string', 'max:500', 'regex:'.Slack::PATTERN]]);

        /** @var User $user */
        $user = $request->user();

        try {
            Slack::send($data['webhook'], Slack::escape(__('notify.slack.welcome', ['app' => config('app.name'), 'name' => $user->name])));
        } catch (NotifyError $e) {
            throw ValidationException::withMessages(['webhook' => __("notify.error.{$e->reason}")]);
        }

        UserChannel::query()->updateOrCreate(['user_id' => $user->id, 'channel' => 'slack'], [
            'address' => $data['webhook'], 'label' => '…'.substr($data['webhook'], -6), 'linked_at' => now(),
            'link_code' => null, 'link_expires_at' => null,
        ]);
        $this->logChannel($user, 'channel_linked', 'slack');
        Inertia::flash('toast', ['type' => 'success', 'message' => __('notify.slack.linked')]);

        return back();
    }

    public function slackUnlink(Request $request): RedirectResponse
    {
        if ($request->user()->channels()->where('channel', 'slack')->delete() > 0) {
            $this->logChannel($request->user(), 'channel_unlinked', 'slack');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('notify.slack.unlinked')]);

        return back();
    }

    /** Gửi thử tới một kênh đã nối, ngay lúc bấm (không qua hàng đợi) để người dùng thấy kết quả */
    public function test(Request $request): RedirectResponse
    {
        $data = $request->validate(['channel' => ['required', Rule::in(Channels::ALL)]]);
        $channel = $data['channel'];

        /** @var User $user */
        $user = $request->user();
        abort_unless(Channels::systemOn($channel), 404);

        if ($channel !== 'email' && Channels::linked($user, $channel) === null) {
            throw ValidationException::withMessages(['channel' => __('notify.error.not_linked')]);
        }

        $error = Deliver::inLocale($user, fn () => Deliver::send($user, [$channel], [
            'text' => __('notify.test.text'), 'key' => '', 'title' => __('notify.test.title', ['app' => config('app.name')]),
            'url' => url('/settings/notifications'),
        ])[$channel]);

        Inertia::flash('toast', $error === null
            ? ['type' => 'success', 'message' => __('notify.test.sent', ['channel' => __("notify.channel.{$channel}")])]
            : ['type' => 'error', 'message' => __("notify.error.{$error}")]);

        return back();
    }

    /** Đổi nơi nhận thông báo là việc liên quan bảo mật: ghi lại, không ghi địa chỉ */
    private function logChannel(User $user, string $event, string $channel): void
    {
        activity('notify')->causedBy($user)->performedOn($user)->event($event)->withProperties(['channel' => $channel])->log($event);
    }
}
