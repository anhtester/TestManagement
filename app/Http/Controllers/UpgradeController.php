<?php

namespace App\Http\Controllers;

use App\Backup\DatabaseUpgrade;
use App\Backup\RestoreFailed;
use App\Backup\UpgradeFailed;
use App\Support\FailureLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Nâng cấp cơ sở dữ liệu sau khi chép bản mới lên máy chủ. Ai cũng thấy trang này, chỉ Admin bấm được. */
class UpgradeController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        $pending = count(DatabaseUpgrade::pending());

        if ($pending === 0) {
            return redirect()->route('dashboard');
        }

        $user = $request->user();

        return Inertia::render('auth/upgrade', [
            'role' => match (true) {
                $user === null => 'guest',
                $user->is_admin && $user->disabled_at === null => 'admin',
                default => 'member',
            },
            'count' => $user?->is_admin ? $pending : null,
            'failure' => $user?->is_admin ? $request->session()->get('upgrade_failure') : null,
        ]);
    }

    public function store(Request $request, DatabaseUpgrade $upgrade): RedirectResponse
    {
        abort_unless($request->user()?->is_admin === true && $request->user()->disabled_at === null, 403);
        $user = $request->user();

        try {
            $backup = $upgrade->run($user);
        } catch (UpgradeFailed $e) {
            report($e);
            FailureLog::record('backup', 'database_upgrade_failed', ['reason' => $reason = FailureLog::reason($e), 'file' => $e->backup], by: $user);
            // phiên nằm trong database thì đã mất khi hoàn lại dữ liệu: ghi thành phiên mới để Admin không bị đăng xuất
            $request->session()->migrate(true);

            return redirect()->route('upgrade.show')->with('upgrade_failure', ['reason' => $reason, 'backup' => $e->backup]);
        } catch (RestoreFailed $e) {
            report($e);

            return redirect()->route('upgrade.show'); // hoàn lại cũng hỏng: trang chờ nói cách xử lý
        }

        Inertia::flash('toast', $backup === null
            ? ['type' => 'info', 'message' => __('upgrade.busy')]
            : ['type' => 'success', 'message' => __('upgrade.done', ['name' => $backup])]);

        return redirect()->route($backup === null ? 'upgrade.show' : 'dashboard');
    }
}
