<?php

namespace App\Notifications;

use App\Models\User;
use App\Models\UserInvitation;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Email mời đặt mật khẩu; ngôn ngữ theo cài đặt của người được mời. */
class InvitationNotification extends Notification
{
    public function __construct(private string $token, private ?User $invitedBy) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('invitation.mail.subject', ['app' => config('app.name')]))
            ->greeting(__('invitation.mail.greeting', ['name' => $notifiable instanceof User ? $notifiable->name : '']))
            ->line(__('invitation.mail.intro', ['inviter' => $this->invitedBy->name ?? config('app.name'), 'app' => config('app.name')]))
            ->action(__('invitation.mail.action'), route('invitation.show', $this->token))
            ->line(__('invitation.mail.expires', ['hours' => UserInvitation::VALID_HOURS]))
            ->line(__('invitation.mail.ignore'));
    }
}
