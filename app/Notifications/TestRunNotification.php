<?php

namespace App\Notifications;

use App\Models\TestRun;
use App\Models\User;
use Illuminate\Notifications\Notification;

/** Được giao test case trong một lần chạy. Câu chữ dựng ở giao diện như WorkItemNotification. */
class TestRunNotification extends Notification
{
    public function __construct(private TestRun $run, private User $actor, private int $count) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'run_assigned', 'project_id' => $this->run->project_id, 'test_run_id' => $this->run->id,
            'actor' => $this->actor->name, 'count' => $this->count, 'status' => null,
        ];
    }
}
