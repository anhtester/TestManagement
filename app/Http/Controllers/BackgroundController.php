<?php

namespace App\Http\Controllers;

use App\Background\BackgroundTasks;
use App\Support\Installer;
use Illuminate\Http\JsonResponse;

/**
 * Trình duyệt gọi ngầm để chạy việc nền khi máy chủ không có cron. Không cần đăng nhập và không có phiên: việc nền không thuộc
 * về người đang mở trang; người lạ gọi cũng chỉ làm việc đã tới hạn chạy đúng giờ. Trả về số giây tới lần gọi sau.
 */
class BackgroundController extends Controller
{
    public function __invoke(): JsonResponse
    {
        BackgroundTasks::run();

        return response()->json(['wait' => Installer::cronRunning() ? 600 : 60]);
    }
}
