<?php

namespace App\Http\Controllers\Admin;

use App\Backup\BackupStore;
use App\Cleanup\DataWiper;
use App\Demo\DemoProject;
use App\Http\Controllers\Controller;
use App\Support\FailureLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Throwable;

/** Dữ liệu mẫu và xoá sạch dữ liệu, ở trang Quản trị → Dọn dẹp dữ liệu. Chỉ Admin. */
class DataController extends Controller
{
    public function demo(Request $request, DemoProject $demo): RedirectResponse
    {
        $this->adminOnly($request);
        set_time_limit(300);

        try {
            $project = $demo->create($request->user());
        } catch (Throwable $e) {
            report($e); // mọi thứ đã hoàn lại, không để dự án dở dang

            return $this->toast('error', __('admin.demo.failed'));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.demo.created', ['code' => $project->code])]);

        return redirect()->route('projects.show', $project);
    }

    public function removeDemo(Request $request, DemoProject $demo): RedirectResponse
    {
        $this->adminOnly($request);
        $done = $demo->remove($request->user());
        Inertia::flash('toast', ['type' => $done ? 'success' : 'info', 'message' => __($done ? 'admin.demo.removed' : 'admin.demo.none')]);

        return back();
    }

    /** Sao lưu trước, không sao lưu được thì không xoá gì. */
    public function wipe(Request $request, BackupStore $backups, DataWiper $wiper): RedirectResponse
    {
        $this->adminOnly($request);

        if (! DataWiper::confirmed((string) $request->validate(['confirm' => ['present', 'nullable', 'string', 'max:100']])['confirm'])) {
            throw ValidationException::withMessages(['confirm' => __('admin.wipe.confirm_wrong', ['phrase' => __('admin.wipe.phrase')])]);
        }

        set_time_limit(900);
        $lock = Cache::lock('data-wipe', 900);

        if (! $lock->get()) {
            return $this->toast('warning', __('admin.wipe.busy'));
        }

        try {
            try {
                $backup = $backups->create();
            } catch (Throwable $e) {
                report($e);
                FailureLog::record('backup', 'backup_failed', ['reason' => FailureLog::reason($e)]);

                return $this->toast('error', __('admin.wipe.backup_failed'));
            }

            if ($backup === null) {
                return $this->toast('warning', __('admin.backups.busy'));
            }

            $counts = $wiper->everything();
        } finally {
            $lock->release();
        }

        activity('backup')->causedBy($request->user())->event('backup_created')->withProperties(['file' => $backup])->log('backup_created');
        activity('cleanup')->causedBy($request->user())->event('data_wiped')->withProperties([
            ...array_filter(array_diff_key($counts, ['tickets' => 1])), 'tickets_deleted' => $counts['tickets'], 'file' => $backup,
        ])->log('data_wiped');

        return $this->toast('success', __('admin.wipe.done', ['name' => $backup]));
    }

    private function toast(string $type, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);

        return back();
    }

    private function adminOnly(Request $request): void
    {
        abort_unless($request->user()->is_admin, 403);
    }
}
