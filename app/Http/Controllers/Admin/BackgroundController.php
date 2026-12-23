<?php

namespace App\Http\Controllers\Admin;

use App\Background\BackgroundTasks;
use App\Http\Controllers\Controller;
use App\Support\Installer;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Chạy nền: việc nào đang tự chạy, lần gần nhất, chạy ngay, và dòng cron cho ai muốn chạy cả ngày. Chỉ Admin. */
class BackgroundController extends Controller
{
    public function index(Request $request): Response
    {
        $this->adminOnly($request);

        return Inertia::render('admin/background', [
            'mode' => BackgroundTasks::mode(),
            'tasks' => array_map(function (string $name): array {
                $last = BackgroundTasks::last($name);

                return [
                    'name' => $name,
                    'minutes' => BackgroundTasks::TASKS[$name]['minutes'],
                    'ran_at' => $last ? CarbonImmutable::createFromTimestamp($last['at'])->toIso8601String() : null,
                    'ok' => $last['ok'] ?? null,
                ];
            }, array_keys(BackgroundTasks::TASKS)),
            'cron' => Installer::cron(),
        ]);
    }

    /** Chỉ đánh dấu; trình duyệt gọi tiếp /background/run, để việc chạy tách khỏi phiên đăng nhập của Admin */
    public function run(Request $request): JsonResponse
    {
        $this->adminOnly($request);
        BackgroundTasks::force();

        return response()->json(['ok' => true]);
    }

    private function adminOnly(Request $request): void
    {
        abort_unless($request->user()->is_admin, 403);
    }
}
