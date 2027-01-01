<?php

namespace App\Http\Controllers\Admin;

use App\Backup\BackupStore;
use App\Backup\DatabaseRestore;
use App\Backup\RestoreFailed;
use App\Http\Controllers\Controller;
use App\Support\ConfirmPhrase;
use App\Support\FailureLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Sao lưu cơ sở dữ liệu: tạo, tải về, khôi phục, xoá. Chỉ Admin hệ thống, vì file chứa dữ liệu của mọi dự án và mật khẩu đã băm.
 * Khôi phục ghi đè cả hệ thống nên phải gõ câu xác nhận, và luôn tự sao lưu dữ liệu hiện tại trước.
 */
class BackupController extends Controller
{
    public function __construct(private BackupStore $backups) {}

    public function index(Request $request): Response
    {
        $this->adminOnly($request);

        return Inertia::render('admin/backups', ['backups' => $this->backups->all()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->adminOnly($request);
        set_time_limit(600);

        try {
            $name = $this->backups->create();
        } catch (Throwable $e) {
            report($e);
            FailureLog::record('backup', 'backup_failed', ['reason' => FailureLog::reason($e)]);
            Inertia::flash('toast', ['type' => 'error', 'message' => __('admin.backups.failed')]);

            return back();
        }

        if ($name === null) {
            Inertia::flash('toast', ['type' => 'warning', 'message' => __('admin.backups.busy')]);

            return back();
        }

        $this->log($request, 'backup_created', $name);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.backups.created', ['name' => $name])]);

        return back();
    }

    public function restore(Request $request, string $name, DatabaseRestore $restore): RedirectResponse
    {
        $this->adminOnly($request);
        $this->backups->path($name) ?? abort(404);
        ConfirmPhrase::check($request, 'admin.restore');
        set_time_limit(0);

        if (($problem = $restore->problem($name)) !== null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __("admin.restore.problem.{$problem}", ['name' => $name])]);

            return back();
        }

        try {
            $safety = $this->backups->create();
        } catch (Throwable $e) {
            report($e);
            FailureLog::record('backup', 'backup_failed', ['reason' => FailureLog::reason($e)]);
            Inertia::flash('toast', ['type' => 'error', 'message' => __('admin.restore.backup_failed')]);

            return back();
        }

        if ($safety === null) {
            Inertia::flash('toast', ['type' => 'warning', 'message' => __('admin.backups.busy')]);

            return back();
        }

        $this->log($request, 'backup_created', $safety);

        try {
            $restore->run($name, $safety, $request->user());
        } catch (RestoreFailed $e) {
            report($e);
            $request->session()->migrate(true); // phiên nằm trong database thì phải ghi lại thành phiên mới
            Inertia::flash('toast', ['type' => 'error', 'message' => __('admin.restore.failed')]);

            return back();
        }

        // tài khoản, mật khẩu giờ là của lúc sao lưu: mọi người, kể cả người bấm, đăng nhập lại
        Auth::forgetGuards();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $otherKey = DatabaseRestore::otherKey();
        Inertia::flash('toast', [
            'type' => $otherKey ? 'warning' : 'success',
            'message' => __('admin.restore.done', ['name' => $name, 'safety' => $safety]).($otherKey ? ' '.__('admin.restore.other_key') : ''),
        ]);

        return redirect()->route('login');
    }

    public function download(Request $request, string $name): StreamedResponse
    {
        $this->adminOnly($request);
        $path = $this->backups->path($name) ?? abort(404);
        $this->log($request, 'backup_downloaded', $name);
        set_time_limit(600);

        return Storage::disk('local')->download($path, $name, ['Content-Type' => 'application/sql', 'Cache-Control' => 'no-store, private']);
    }

    public function destroy(Request $request, string $name): RedirectResponse
    {
        $this->adminOnly($request);
        $path = $this->backups->path($name) ?? abort(404);
        $this->backups->disk()->delete($path);
        $this->log($request, 'backup_deleted', $name);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.backups.deleted', ['name' => $name])]);

        return back();
    }

    private function log(Request $request, string $event, string $name): void
    {
        activity('backup')->causedBy($request->user())->event($event)->withProperties(['file' => $name])->log($event);
    }

    private function adminOnly(Request $request): void
    {
        abort_unless($request->user()->is_admin, 403);
    }
}
