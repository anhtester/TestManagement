<?php

use App\Background\BackgroundTasks;
use App\Backup\DatabaseRestore;
use App\Support\Installer;
use Illuminate\Console\Scheduling\Schedule;

// Lịch chạy nền khi máy chủ có cron gọi `php artisan schedule:run` mỗi phút (docs/PLAN.md mục 8).
// Danh sách việc ở BackgroundTasks::TASKS; không có cron thì trình duyệt của người đang mở hệ thống gọi thay.

// chưa cài xong thì chưa có bảng nào để làm việc; đang khôi phục bản sao lưu thì bảng đang được nạp lại
if (Installer::active() || DatabaseRestore::running()) {
    return;
}

// nhịp tim: cho biết cron đang chạy, để trình duyệt không làm trùng
app(Schedule::class)->call(fn () => Installer::beat())->everyMinute()->name('heartbeat');

BackgroundTasks::schedule(app(Schedule::class), spawn: function_exists('proc_open'));
