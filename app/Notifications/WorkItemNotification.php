<?php

namespace App\Notifications;

use App\Models\User;
use App\Models\WorkItem;
use Illuminate\Notifications\Notification;

/** Thông báo trong app về một ticket (docs/PLAN.md mục 4.1). Câu chữ dựng ở giao diện theo ngôn ngữ của người đọc. */
class WorkItemNotification extends Notification
{
    /**
     * @param  'assigned'|'mentioned'|'commented'|'status'|'retested'  $kind
     * @param  string|null  $via  tên nơi quản lý issue đã gây ra thay đổi: hiện tên đó thay cho người
     */
    public function __construct(private WorkItem $item, private User $actor, private string $kind, private ?int $commentId = null, private ?string $via = null) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => $this->kind,
            'project_id' => $this->item->project_id,
            'work_item_id' => $this->item->id,
            'comment_id' => $this->commentId,
            'actor' => $this->via ?? $this->actor->name,
            'status' => $this->kind === 'status' ? $this->item->status : null,
            'status_name' => $this->kind === 'status' ? $this->item->statuses()->get($this->item->status)?->label() : null,
        ];
    }
}
