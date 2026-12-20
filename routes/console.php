<?php

use Illuminate\Support\Facades\Schedule;

// Lịch chạy nền: cPanel gọi `php artisan schedule:run` mỗi phút bằng cron (docs/PLAN.md mục 8)

// dọn ảnh đại diện mồ côi, 3 giờ sáng mỗi ngày
Schedule::command('avatars:prune')->dailyAt('03:00')->withoutOverlapping();
