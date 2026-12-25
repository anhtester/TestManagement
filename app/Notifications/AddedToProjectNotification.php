<?php

namespace App\Notifications;

use App\Models\Project;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Email báo người đã có tài khoản vừa được mời vào một dự án. */
class AddedToProjectNotification extends Notification
{
    public function __construct(private Project $project, private User $by) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $names = ['project' => $this->project->name, 'inviter' => $this->by->name, 'app' => config('app.name')];

        return (new MailMessage)
            ->subject(__('invitation.added.subject', $names))
            ->greeting(__('invitation.mail.greeting', ['name' => $notifiable instanceof User ? $notifiable->name : '']))
            ->line(__('invitation.added.intro', $names))
            ->action(__('invitation.added.action'), url("/projects/{$this->project->code}"));
    }
}
