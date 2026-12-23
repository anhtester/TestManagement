<?php

use App\Notify\TelegramLink;
use App\Support\Installer;
use Illuminate\Support\Facades\Schedule;

// Lịch chạy nền: cPanel gọi `php artisan schedule:run` mỗi phút bằng cron (docs/PLAN.md mục 8)

// nhịp tim: Tổng quan nhắc Admin thêm cron khi cron chưa từng chạy hoặc đã ngừng (Installer::cronMissing)
Schedule::call(fn () => Installer::beat())->everyMinute()->name('heartbeat');

// dọn ảnh đại diện mồ côi, 3 giờ sáng mỗi ngày
Schedule::command('avatars:prune')->dailyAt('03:00')->withoutOverlapping();

// xoá vĩnh viễn mục trong thùng rác quá 30 ngày (chỉ giữ ID), 3 giờ 15 sáng mỗi ngày
Schedule::command('trash:purge')->dailyAt('03:15')->withoutOverlapping();

// kết thúc job của agent đã mất kết nối hoặc quá hạn, xoá nhật ký chạy cũ
Schedule::command('jobs:sweep')->everyFiveMinutes()->withoutOverlapping();

// thông báo ra email / Telegram / Slack nằm trong hàng đợi database: cron mỗi phút xử lý hết rồi thoát (shared hosting
// không có worker chạy nền; VPS chạy queue:work riêng thì dòng này chỉ thấy hàng đợi trống)
Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=1')->everyMinute()->withoutOverlapping()->name('queue');

// nối Telegram: đọc lệnh /start <mã> của người vừa bấm Start trong bot, chỉ khi có người đang chờ nối
Schedule::call(fn () => TelegramLink::pending() && rescue(fn () => TelegramLink::poll(), 0))->everyMinute()->name('telegram-link');

// lấy kết quả automation từ GitHub Actions của các dự án đã nối repo. Đặt cuối: tải artifact có thể lâu, việc khác chạy trước
Schedule::command('automation:fetch')->everyFiveMinutes()->withoutOverlapping(30);
