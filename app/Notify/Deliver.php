<?php

namespace App\Notify;

use App\Models\User;
use App\Notifications\ChannelMailNotification;
use App\Support\FailureLog;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Gửi một tin đã dựng sẵn tới các kênh ngoài app của một người. Kênh lỗi thì ghi log, không chặn kênh khác. */
final class Deliver
{
    /**
     * @param  list<string>  $channels
     * @param  array{text: string, key: string, title: string|null, url: string}  $message
     * @return array<string, string|null> kênh → null nếu gửi được, lý do lỗi nếu không
     */
    public static function send(User $user, array $channels, array $message): array
    {
        $result = [];

        foreach ($channels as $channel) {
            try {
                match ($channel) {
                    'email' => $user->notifyNow(new ChannelMailNotification($message['text'], $message['title'], $message['url'])),
                    'telegram' => Telegram::fromSettings()->send((string) Channels::linked($user, 'telegram')?->address, self::telegram($message)),
                    'slack' => Slack::send((string) Channels::linked($user, 'slack')?->address, self::slack($message)),
                };
                $result[$channel] = null;
            } catch (NotifyError $e) {
                $result[$channel] = $e->reason;
                self::failed($user, $channel, $e->reason);
                Log::warning("notify {$channel} failed", ['user' => $user->id, 'reason' => $e->reason]);
            } catch (Throwable $e) {
                $result[$channel] = 'failed';
                self::failed($user, $channel, FailureLog::reason($e));
                Log::warning("notify {$channel} failed", ['user' => $user->id, 'error' => $e->getMessage()]);
            }
        }

        return $result;
    }

    /** Email hỏng đã được ghi ở AppServiceProvider (NotificationFailed) */
    private static function failed(User $user, string $channel, string $reason): void
    {
        if ($channel !== 'email') {
            FailureLog::record('notify', 'notify_failed', ['channel' => $channel, 'recipient' => $user->email, 'reason' => $reason]);
        }
    }

    /** Chạy trong ngôn ngữ của người nhận */
    public static function inLocale(User $user, callable $fn): mixed
    {
        $before = App::getLocale();
        App::setLocale($user->preferences['lang'] ?? (string) config('app.locale'));

        try {
            return $fn();
        } finally {
            App::setLocale($before);
        }
    }

    /** @param  array{text: string, title: string|null, url: string}  $m */
    private static function telegram(array $m): string
    {
        $lines = ['<b>'.Telegram::escape($m['text']).'</b>'];

        if ($m['title'] !== null && $m['title'] !== '') {
            $lines[] = Telegram::escape($m['title']);
        }

        $lines[] = '<a href="'.Telegram::escape($m['url']).'">'.Telegram::escape(__('notify.open')).'</a>';

        return implode("\n", $lines);
    }

    /** @param  array{text: string, title: string|null, url: string}  $m */
    private static function slack(array $m): string
    {
        $lines = ['*'.Slack::escape($m['text']).'*'];

        if ($m['title'] !== null && $m['title'] !== '') {
            $lines[] = Slack::escape($m['title']);
        }

        $lines[] = '<'.$m['url'].'|'.Slack::escape(__('notify.open')).'>';

        return implode("\n", $lines);
    }
}
