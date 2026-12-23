<?php

namespace App\Notifications;

use App\Models\AutomationRun;
use App\WorkItems\Mentions;
use Illuminate\Notifications\Notification;

/**
 * Lần chạy automation do máy gửi (CI, tm allure push, tự lấy từ GitHub) có test fail. Số test fail đếm lúc đọc
 * (NoticePresenter), vì CI chia nhiều máy gửi nhiều file cho cùng một lần chạy: mỗi lần chạy chỉ báo một lần.
 */
class AutomationFailedNotification extends Notification
{
    /** Lấy bù lượt chạy cũ thì không báo: không còn là tin mới */
    private const FRESH_DAYS = 2;

    public function __construct(private AutomationRun $run) {}

    /** Báo cho người quản lý lần chạy trong dự án */
    public static function send(AutomationRun $run): void
    {
        if ($run->started_at->isBefore(now()->subDays(self::FRESH_DAYS)) || ! $run->results()->where('result', 'fail')->exists()) {
            return;
        }

        foreach (Mentions::members($run->project) as $user) {
            if ($user->canInProject($run->project, 'test_run.manage') && $user->wantsNotification('automation_failed')
                && ! $user->notifications()->where('data->automation_run_id', $run->id)->exists()) {
                $user->notify(new self($run));
            }
        }
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return ['kind' => 'automation_failed', 'project_id' => $this->run->project_id, 'automation_run_id' => $this->run->id, 'actor' => null, 'status' => null];
    }
}
