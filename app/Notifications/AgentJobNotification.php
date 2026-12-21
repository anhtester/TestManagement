<?php

namespace App\Notifications;

use App\Models\AgentJob;
use Illuminate\Notifications\Notification;

/** Job giao cho agent đã xong hoặc hỏng: người giao thường không ngồi chờ. Câu chữ dựng ở giao diện. */
class AgentJobNotification extends Notification
{
    public function __construct(private AgentJob $job) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => $this->job->status === 'done' ? 'job_done' : 'job_failed', 'project_id' => $this->job->project_id,
            'agent_job_id' => $this->job->id, 'actor' => $this->job->agent, 'status' => null,
        ];
    }
}
