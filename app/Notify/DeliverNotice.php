<?php

namespace App\Notify;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Đưa một thông báo trong app ra email / Telegram / Slack. Chạy trong hàng đợi để thao tác của người dùng không phải chờ
 * mạng ngoài; cPanel xử lý hàng đợi bằng cron mỗi phút (routes/console.php), VPS dùng worker.
 */
class DeliverNotice implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public function __construct(public string $notificationId) {}

    public function handle(): void
    {
        $notification = DatabaseNotification::query()->find($this->notificationId);
        $user = $notification?->notifiable;

        if (! $user instanceof User) {
            return;
        }

        $channels = Channels::targets($user, (string) ($notification->data['kind'] ?? ''));

        if ($channels === []) {
            return;
        }

        Deliver::inLocale($user, function () use ($user, $notification, $channels): void {
            $message = NoticePresenter::message($user, $notification);

            if ($message !== null) {
                Deliver::send($user, $channels, $message);
            }
        });
    }
}
