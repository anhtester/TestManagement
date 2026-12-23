<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Queries\OverviewQuery;
use App\Queries\ProgressQuery;
use App\Support\Installer;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Tổng quan: số liệu các dự án người dùng vào được, và việc đang chờ chính họ. */
class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $projects = $user->accessibleProjects()->orderBy('code')->get();

        return Inertia::render('dashboard', [
            'projects' => fn () => $projects->map(fn (Project $p) => OverviewQuery::project($user, $p)),
            'runs' => fn () => OverviewQuery::runs($user, $projects),
            'milestones' => fn () => OverviewQuery::milestones($user, $projects),
            'work' => fn () => ProgressQuery::workOf($user, array_values(array_map(intval(...), $projects->modelKeys()))),
            // máy chủ chưa có cron: việc nền chỉ chạy khi có người mở hệ thống, gợi ý Admin xem trang Chạy nền
            'cron' => $user->is_admin && Installer::cronMissing(),
        ]);
    }
}
