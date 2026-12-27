<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Email của một thông báo trong app (Cài đặt → Thông báo → Email). Câu chữ đã dựng sẵn theo ngôn ngữ người nhận. */
class ChannelMailNotification extends Notification
{
    public function __construct(private string $text, private ?string $title, private string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject("[{$this->appName()}] {$this->text}")
            ->greeting($this->text);

        if ($this->title !== null && $this->title !== '') {
            $mail->line($this->title);
        }

        return $mail
            ->action(__('notify.mail.open', ['app' => $this->appName()]), $this->url)
            ->salutation(__('notify.mail.footer', ['app' => $this->appName()]));
    }

    private function appName(): string
    {
        return (string) config('app.name');
    }
}
