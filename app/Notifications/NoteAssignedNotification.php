<?php

namespace App\Notifications;

use App\Models\ModuleNote;
use App\Models\User;
use Illuminate\Notifications\Notification;

/** Được nhờ trả lời một điểm chưa rõ (AMB). Câu chữ dựng ở giao diện. */
class NoteAssignedNotification extends Notification
{
    public function __construct(private ModuleNote $note, private User $actor) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return ['kind' => 'note_assigned', 'project_id' => $this->note->project_id, 'module_note_id' => $this->note->id, 'actor' => $this->actor->name, 'status' => null];
    }
}
