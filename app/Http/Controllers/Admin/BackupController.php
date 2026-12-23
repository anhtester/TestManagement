<?php

namespace App\Http\Controllers\Admin;

use App\Backup\BackupStore;
use App\Http\Controllers\Controller;
use App\Support\FailureLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Sao lưu cơ sở dữ liệu: tạo, tải về, xoá. Chỉ Admin hệ thống, vì file chứa dữ liệu của mọi dự án và mật khẩu đã băm.
 * Phục hồi không làm trên web: ghi đè cả hệ thống bằng một cú bấm là quá rủi ro.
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
