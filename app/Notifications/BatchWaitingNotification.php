<?php

namespace App\Notifications;

use App\Models\IngestBatch;
use App\WorkItems\Mentions;
use Illuminate\Notifications\Notification;

/**
 * Có lô AI hoặc tm sync push gửi lên đang chờ duyệt. Một lần đẩy có thể tạo hàng chục lô: mỗi dự án chỉ một thông báo chưa đọc,
 * số lô đếm lúc đọc (NoticePresenter), duyệt hết thì thông báo tự hết.
 */
class BatchWaitingNotification extends Notification
{
    public function __construct(private IngestBatch $batch) {}

    /** Báo cho người có quyền duyệt trong dự án */
    public static function send(IngestBatch $batch): void
    {
        $project = $batch->project;

        foreach (Mentions::members($project) as $user) {
            if (! $user->canInProject($project, 'batch.review') || ! $user->wantsNotification('batch_waiting')
                || $user->unreadNotifications()->where('data->kind', 'batch_waiting')->where('data->project_id', $project->id)->exists()) {
                continue;
            }

            $user->notify(new self($batch));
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
        return ['kind' => 'batch_waiting', 'project_id' => $this->batch->project_id, 'actor' => $this->batch->agent ?? $this->batch->user?->name, 'status' => null];
    }
}
