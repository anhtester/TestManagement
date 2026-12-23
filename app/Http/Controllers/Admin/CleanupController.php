<?php

namespace App\Http\Controllers\Admin;

use App\Automation\ReportStore;
use App\Cleanup\DataCleaner;
use App\Cleanup\DataWiper;
use App\Demo\DemoProject;
use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\SystemSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Number;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Dọn dẹp dữ liệu: xem file nào đang chiếm chỗ rồi xoá theo nhóm. Chỉ Admin; mỗi lần dọn ghi một dòng nhật ký. */
class CleanupController extends Controller
{
    public function index(Request $request, DataCleaner $cleaner, DataWiper $wiper): Response
    {
        $this->adminOnly($request);
        $scope = $this->scope($request);

        return Inertia::render('admin/cleanup', [
            'groups' => $cleaner->measure($scope),
            'filters' => ['project' => (string) ($request->query('project') ?? ''), 'days' => (string) $scope['days'], 'milestones' => $scope['keep_milestones'] ? '' : 'include'],
            'days' => DataCleaner::DAYS,
            'projects' => Project::query()->orderBy('code')->get()->map(fn (Project $p) => $p->only(['code', 'name'])),
            'keep' => ReportStore::keep(),
            'demo' => DemoProject::find()?->only(['code', 'name']),
            'counts' => $wiper->counts(),
        ]);
    }

    public function destroy(Request $request, DataCleaner $cleaner): RedirectResponse
    {
        $this->adminOnly($request);
        $groups = array_values($request->validate(['groups' => ['required', 'array', 'min:1'], 'groups.*' => [Rule::in(DataCleaner::GROUPS)]])['groups']);
        $scope = $this->scope($request);
        set_time_limit(600);
        $done = array_filter($cleaner->clean($groups, $scope), fn (array $g) => $g['count'] > 0);
        $count = array_sum(array_column($done, 'count'));
        $size = Number::fileSize(array_sum(array_column($done, 'size')), maxPrecision: 1);
        $size = app()->getLocale() === 'vi' ? str_replace('.', ',', $size) : $size;

        if ($count > 0) {
            activity('cleanup')->causedBy($request->user())->event('data_cleaned')->withProperties([
                ...($request->input('project') ? ['project' => $request->input('project')] : []), 'days' => $scope['days'], 'groups' => array_keys($done), 'files' => $count, 'file_size' => $size,
            ])->log('data_cleaned');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.cleanup.done', ['count' => $count, 'size' => $size])]);

        return back();
    }

    /** Số lần chạy gần nhất được giữ report, áp dụng ngay cho mọi dự án */
    public function settings(Request $request, ReportStore $reports): RedirectResponse
    {
        $this->adminOnly($request);
        $keep = (int) $request->validate(['keep' => ['required', 'integer', 'between:1,500']])['keep'];

        if ($keep !== ReportStore::keep()) {
            SystemSetting::put(ReportStore::SETTING, (string) $keep);
            activity('cleanup')->causedBy($request->user())->event('cleanup_settings_updated')->withProperties(['reports_keep' => $keep])->log('cleanup_settings_updated');
            $reports->prune();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.cleanup.saved')]);

        return back();
    }

    /** @return array{project: int|null, days: int, keep_milestones: bool} */
    private function scope(Request $request): array
    {
        $data = $request->validate([
            'project' => ['nullable', 'string', Rule::exists('projects', 'code')->whereNull('deleted_at')],
            'days' => ['nullable', Rule::in(array_map(strval(...), DataCleaner::DAYS))],
            'milestones' => ['nullable', Rule::in(['include'])],
        ]);

        return [
            'project' => empty($data['project']) ? null : (int) Project::query()->where('code', $data['project'])->value('id'),
            // chưa chọn thì chỉ tính file đã cũ 30 ngày: mở trang lên không đề nghị xoá thứ vừa tạo
            'days' => (int) ($data['days'] ?? 30), 'keep_milestones' => ($data['milestones'] ?? '') !== 'include',
        ];
    }

    private function adminOnly(Request $request): void
    {
        abort_unless($request->user()->is_admin, 403);
    }
}
