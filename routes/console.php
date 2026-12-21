<?php

use Illuminate\Support\Facades\Schedule;

// Lịch chạy nền: cPanel gọi `php artisan schedule:run` mỗi phút bằng cron (docs/PLAN.md mục 8)

// dọn ảnh đại diện mồ côi, 3 giờ sáng mỗi ngày
Schedule::command('avatars:prune')->dailyAt('03:00')->withoutOverlapping();

// xoá vĩnh viễn mục trong thùng rác quá 30 ngày (chỉ giữ ID), 3 giờ 15 sáng mỗi ngày
Schedule::command('trash:purge')->dailyAt('03:15')->withoutOverlapping();

// kết thúc job của agent đã mất kết nối hoặc quá hạn, xoá nhật ký chạy cũ
Schedule::command('jobs:sweep')->everyFiveMinutes()->withoutOverlapping();
