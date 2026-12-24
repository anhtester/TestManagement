<?php

namespace App\Http\Controllers\Projects;

use App\Automation\ReportStore;
use App\Http\Controllers\Controller;
use App\Models\AutomationRun;
use App\Models\Project;
use App\TestRuns\UploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Report Allure của một lần chạy automation. File là HTML có script do CI tạo ra nên không được tin:
 * CSP "sandbox" không có allow-same-origin đặt nó ở origin rỗng, không đọc được cookie, trang ngoài hay localStorage của app,
 * kể cả khi mở thẳng địa chỉ file; connect-src, form-action chặn gửi dữ liệu ra ngoài.
 */
class AutomationReportController extends Controller
{
    private const CSP = [
        "default-src 'none'", "script-src 'unsafe-inline' 'unsafe-eval' data: blob:", "style-src 'unsafe-inline' data: blob:",
        'img-src data: blob:', 'media-src data: blob:', 'font-src data:', 'connect-src data: blob:', 'frame-src data: blob:',
        "base-uri 'none'", "form-action 'none'", "frame-ancestors 'self'", 'sandbox allow-scripts allow-popups allow-downloads',
    ];

    public function show(Request $request, Project $project, int $number): Response|RedirectResponse
    {
        $this->authorize('viewRuns', $project);
        $run = $this->find($project, $number);

        // đã bị dọn hoặc chưa gửi: về trang lần chạy, ở đó nói rõ
        if ($run->report_path === null) {
            return redirect("/projects/{$project->code}/automation/{$run->key()}");
        }

        return Inertia::render('projects/automation/report', [
            'project' => ProjectController::projectProps($project), 'can' => ProjectController::abilities($request->user(), $project),
            'run' => AutomationController::runProps($run), 'at' => $run->report_at?->toIso8601String(),
            // đổi sang report của lần chạy khác ngay tại chỗ; mới nhất trước
            'reports' => AutomationRun::query()->where('project_id', $project->id)->whereNotNull('report_path')
                ->orderByDesc('started_at')->orderByDesc('id')->limit(500)->get(['id', 'project_id', 'number', 'name', 'started_at'])
                ->map(fn (AutomationRun $r) => ['key' => $r->setRelation('project', $project)->key(), 'name' => $r->name, 'started_at' => $r->started_at->toIso8601String()]),
        ]);
    }

    public function file(Project $project, int $number): StreamedResponse
    {
        $this->authorize('viewRuns', $project);
        $run = $this->find($project, $number);
        $disk = Storage::disk(config('uploads.disk'));
        abort_if($run->report_path === null || ! $disk->exists($run->report_path), 404);

        return $disk->response($run->report_path, $run->key().'-allure.html', [
            'Content-Type' => 'text/html; charset=utf-8', 'Content-Security-Policy' => implode('; ', self::CSP), 'Cache-Control' => 'private, max-age=3600',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    /** Xin chỗ tải report lên; trình duyệt gửi từng khúc như evidence */
    public function store(Request $request, Project $project, int $number, UploadService $uploads): JsonResponse
    {
        $this->authorize('manageRuns', $project);
        $data = $request->validate(['name' => ['required', 'string', 'max:255'], 'size' => ['required', 'integer', 'min:1']]);
        $upload = $uploads->start($project, $this->find($project, $number), $request->user(), $data['name'], (int) $data['size']);

        return response()->json(['url' => $uploads->path($upload), 'chunk' => (int) config('uploads.chunk_kb') * 1024]);
    }

    public function destroy(Request $request, Project $project, int $number, ReportStore $reports): RedirectResponse
    {
        $this->authorize('manageRuns', $project);
        $run = $this->find($project, $number);
        $reports->remove($run, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('automation.toast.report_removed', ['key' => $run->key()])]);

        return redirect("/projects/{$project->code}/automation/{$run->key()}");
    }

    private function find(Project $project, int $number): AutomationRun
    {
        return AutomationRun::query()->where('project_id', $project->id)->where('number', $number)->firstOrFail()->setRelation('project', $project);
    }
}
