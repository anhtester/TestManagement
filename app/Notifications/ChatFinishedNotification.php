<?php

namespace App\Notifications;

use App\Models\AiChat;
use App\Models\User;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;

/** Agent trong Chat AI đã trả lời, báo lỗi, hoặc im lặng quá lâu: người gửi lệnh thường không ngồi chờ, có khi chỉ cầm điện thoại. */
class ChatFinishedNotification extends Notification
{
    /** @param  'done'|'failed'|'tests_failed'|'no_reply'  $outcome */
    public function __construct(private AiChat $chat, private string $outcome) {}

    /**
     * @param  Collection<int, User>  $users  người đã gửi lệnh
     * @param  'done'|'failed'|'tests_failed'|'no_reply'  $outcome
     */
    public static function send(AiChat $chat, Collection $users, string $outcome): void
    {
        foreach ($users as $user) {
            if (! $user->isDisabled() && $user->can('viewChats', $chat->project) && $user->wantsNotification('chat_finished')) {
                $user->notify(new self($chat, $outcome));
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
        return ['kind' => "chat_{$this->outcome}", 'project_id' => $this->chat->project_id, 'ai_chat_id' => $this->chat->id, 'actor' => null, 'status' => null];
    }
}
