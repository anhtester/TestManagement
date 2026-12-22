<?php

namespace App\Http\Controllers;

use App\Models\Project;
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
            'projects' => fn () => $projects->map(function (Project $p) use ($user): array {
                // vai trò không được xem test case thì cũng không thấy kết quả chạy
                $sees = $user->canInProject($p, 'test_case.view');

                return [
                    'code' => $p->code, 'name' => $p->name,
                    'cases' => $sees ? ProgressQuery::cases($p)['total'] : null,
                    'open_runs' => $sees ? $p->testRuns()->where('status', 'open')->count() : null,
                    'open_bugs' => ProgressQuery::openBugs($p)['total'],
                ];
            }),
            'work' => fn () => ProgressQuery::workOf($user, array_values(array_map(intval(...), $projects->modelKeys()))),
            // chưa thêm cron sau khi cài trên cPanel: nhắc Admin, kèm đúng dòng cần dán
            'cron' => $user->is_admin && Installer::cronMissing() ? Installer::cron() : null,
        ]);
    }
}
