<?php

use App\Background\BackgroundTasks;
use App\Support\Installer;
use Illuminate\Support\Facades\Schedule;

// Lịch chạy nền khi máy chủ có cron gọi `php artisan schedule:run` mỗi phút (docs/PLAN.md mục 8).
// Danh sách việc ở BackgroundTasks::TASKS; không có cron thì trình duyệt của người đang mở hệ thống gọi thay.

// nhịp tim: cho biết cron đang chạy, để trình duyệt không làm trùng
Schedule::call(fn () => Installer::beat())->everyMinute()->name('heartbeat');

foreach (BackgroundTasks::TASKS as $name => $task) {
    Schedule::command($task['command'])->cron($task['cron'])->withoutOverlapping(30)
        ->onSuccess(fn () => BackgroundTasks::record($name, true))
        ->onFailure(fn () => BackgroundTasks::record($name, false));
}
