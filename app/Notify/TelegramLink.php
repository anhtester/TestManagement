<?php

namespace App\Notify;

use App\Models\SystemSetting;
use App\Models\User;
use App\Models\UserChannel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Nối tài khoản với chat Telegram, không cần webhook: người dùng mở t.me/<bot>?start=<mã> và bấm Start; hệ thống đọc
 * getUpdates (khi trang hỏi lại, hoặc cron mỗi phút) và nhận ra mã. Mã dùng một lần, hết hạn sau 15 phút.
 */
final class TelegramLink
{
    public const MINUTES = 15;

    /** @return array{url: string, expires_at: string} */
    public static function start(User $user): array
    {
        $code = Str::random(32);
        UserChannel::query()->updateOrCreate(
            ['user_id' => $user->id, 'channel' => 'telegram'],
            ['link_code' => $code, 'link_expires_at' => now()->addMinutes(self::MINUTES)]
                + ($user->channels()->where('channel', 'telegram')->whereNotNull('linked_at')->exists() ? [] : ['address' => null, 'label' => null, 'linked_at' => null]),
        );

        return ['url' => 'https://t.me/'.SystemSetting::get('telegram.bot').'?start='.$code, 'expires_at' => now()->addMinutes(self::MINUTES)->toIso8601String()];
    }

    /** Có ai đang chờ nối không: không có thì cron khỏi gọi Telegram */
    public static function pending(): bool
    {
        return UserChannel::query()->where('channel', 'telegram')->whereNotNull('link_code')->where('link_expires_at', '>', now())->exists();
    }

    /** Đọc tin mới của bot, nối những ai đã bấm Start. Trả về số người vừa nối. */
    public static function poll(): int
    {
        // trang hỏi lại vài giây một lần và cron mỗi phút: không gọi Telegram dồn dập
        if (! Channels::systemOn('telegram') || ! Cache::add('telegram:poll', true, 2)) {
            return 0;
        }

        $bot = Telegram::fromSettings();
        $offset = (int) SystemSetting::get('telegram.offset', '0');
        $linked = 0;

        foreach ($bot->updates($offset) as $update) {
            $offset = max($offset, (int) $update['update_id'] + 1);
            $message = $update['message'] ?? null;

            if (! is_array($message) || preg_match('~^/start\s+([A-Za-z0-9]{32})$~', trim((string) ($message['text'] ?? '')), $m) !== 1) {
                continue;
            }

            $row = UserChannel::query()->where('channel', 'telegram')->where('link_code', $m[1])->where('link_expires_at', '>', now())->first();

            if ($row === null) {
                continue;
            }

            $from = (array) ($message['from'] ?? []);
            $row->forceFill([
                'address' => (string) $message['chat']['id'],
                'label' => isset($from['username']) ? '@'.$from['username'] : trim(($from['first_name'] ?? '').' '.($from['last_name'] ?? '')),
                'linked_at' => now(), 'link_code' => null, 'link_expires_at' => null,
            ])->save();
            $linked++;
            activity('notify')->causedBy($row->user)->performedOn($row->user)->event('channel_linked')
                ->withProperties(['channel' => 'telegram'])->log('channel_linked');

            Deliver::inLocale($row->user, function () use ($bot, $row): void {
                try {
                    $bot->send((string) $row->address, Telegram::escape(__('notify.telegram.welcome', ['app' => config('app.name'), 'name' => $row->user->name])));
                } catch (NotifyError) {
                    // đã nối xong; lời chào không tới cũng không sao
                }
            });
        }

        SystemSetting::put('telegram.offset', (string) $offset);

        return $linked;
    }
}
