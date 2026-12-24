<?php

namespace App\Cleanup;

use App\Automation\ReportStore;
use App\Enums\WorkItemType;
use App\Models\Attachment;
use App\Models\AutomationResult;
use App\Models\AutomationRun;
use App\Models\PendingUpload;
use App\Models\TestResult;
use App\Models\User;
use App\Models\WorkItem;
use App\Models\WorkItemComment;
use App\Support\SecureUpload;
use App\WorkItems\Statuses;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * Dọn file chiếm chỗ (người dùng yêu cầu 23-12-2026): report, ảnh, video, evidence, đính kèm, file rác. Chỉ Admin, chỉ khi bấm.
 * Xoá hẳn file, không qua thùng rác, vì mục đích là lấy lại chỗ. Chỉ đụng tới file: kết quả, ticket, lịch sử, nhật ký còn nguyên.
 * Luôn giữ evidence của bug đang mở và đính kèm của ticket chưa đóng.
 *
 * @phpstan-type Scope array{project: int|null, days: int, keep_milestones: bool}
 */
class DataCleaner
{
    /** Nhóm chọn được, theo thứ tự hiện trên trang */
    public const GROUPS = ['reports', 'run_images', 'run_videos', 'run_files', 'ticket_files', 'trash', 'leftovers', 'logs'];

    public const DAYS = [0, 7, 30, 90, 180, 365];

    /** File chưa có chủ nhưng còn mới: có thể đang được lưu dở */
    private const ORPHAN_MIN_HOURS = 24;

    public function __construct(private ReportStore $reports) {}

    /**
     * @param  Scope  $scope
     * @return array<string, array{count: int, size: int}>
     */
    public function measure(array $scope): array
    {
        $out = [];

        foreach (self::GROUPS as $group) {
            $out[$group] = match ($group) {
                'reports' => $this->sum($this->runs($scope), 'report_size'),
                'leftovers' => $this->files($this->leftovers($scope)),
                'logs' => $this->logs($scope),
                default => $this->sum($this->attachments($group, $scope), 'size'),
            };
        }

        return $out;
    }

    /**
     * @param  list<string>  $groups
     * @param  Scope  $scope
     * @return array<string, array{count: int, size: int}> số đã xoá của từng nhóm
     */
    public function clean(array $groups, array $scope): array
    {
        $done = [];

        foreach (array_values(array_intersect(self::GROUPS, $groups)) as $group) {
            $done[$group] = match ($group) {
                'reports' => $this->cleanReports($scope),
                'leftovers' => $this->cleanLeftovers($scope),
                'logs' => $this->cleanLogs($scope),
                default => $this->cleanAttachments($group, $scope),
            };
        }

        return $done;
    }

    /**
     * @param  Scope  $scope
     * @return Builder<AutomationRun>
     */
    private function runs(array $scope): Builder
    {
        return AutomationRun::withTrashed()->whereNotNull('report_path')
            ->when($scope['project'], fn ($q, $id) => $q->where('project_id', $id))
            ->when($scope['days'] > 0, fn ($q) => $q->where('started_at', '<', now()->subDays($scope['days'])))
            ->when($scope['keep_milestones'], fn ($q) => $q->whereNull('milestone_id'));
    }

    /**
     * @param  Scope  $scope
     * @return Builder<Attachment>
     */
    private function attachments(string $group, array $scope): Builder
    {
        $query = ($group === 'trash' ? Attachment::onlyTrashed() : Attachment::query())
            ->when($scope['project'], fn ($q, $id) => $q->where('project_id', $id))
            ->when($scope['days'] > 0, fn ($q) => $q->where($group === 'trash' ? 'deleted_at' : 'created_at', '<', now()->subDays($scope['days'])));

        if ($group === 'trash') {
            return $query;
        }

        if ($group === 'ticket_files') {
            $closed = WorkItem::query()->select('work_items.id');
            Statuses::whereClosed($closed);

            return $query->where(fn ($q) => $q
                ->where(fn ($w) => $w->where('attachable_type', WorkItem::class)->whereIn('attachable_id', $closed))
                ->orWhere(fn ($w) => $w->where('attachable_type', WorkItemComment::class)
                    ->whereIn('attachable_id', WorkItemComment::query()->select('id')->whereIn('work_item_id', clone $closed))));
        }

        // evidence là bằng chứng của bug: bug chưa đóng thì giữ
        $open = WorkItem::query()->where('type', WorkItemType::Bug)->join('bug_details', 'bug_details.work_item_id', '=', 'work_items.id')
            ->whereNotNull('bug_details.test_result_id')->select('bug_details.test_result_id');
        Statuses::whereClosed($open, false);

        $kept = fn (string $model) => fn ($q) => $q->whereNotIn('attachable_id', $model::query()->select('id')->whereHas('run', fn ($r) => $r->whereNotNull('milestone_id')));

        return $query->where(fn ($q) => $q
            ->where(fn ($w) => $w->where('attachable_type', TestResult::class)->whereNotIn('attachable_id', $open)->when($scope['keep_milestones'], $kept(TestResult::class)))
            ->orWhere(fn ($w) => $w->where('attachable_type', AutomationResult::class)->when($scope['keep_milestones'], $kept(AutomationResult::class))))
            ->when($group === 'run_images', fn ($q) => $q->where('mime', 'like', 'image/%'))
            ->when($group === 'run_videos', fn ($q) => $q->where('mime', 'like', 'video/%'))
            ->when($group === 'run_files', fn ($q) => $q->where('mime', 'not like', 'image/%')->where('mime', 'not like', 'video/%'));
    }

    /**
     * File trên đĩa mà không còn dòng nào trong cơ sở dữ liệu trỏ tới, và file tải lên dở đã quá hạn.
     *
     * @param  Scope  $scope
     * @return list<string>
     */
    private function leftovers(array $scope): array
    {
        $disk = $this->disk();
        $before = min(now()->subHours(self::ORPHAN_MIN_HOURS)->getTimestamp(), now()->subDays($scope['days'])->getTimestamp());
        $folder = fn (string $base): string => $scope['project'] === null ? $base : "{$base}/{$scope['project']}";
        $found = [
            ...$this->unknown($folder('attachments'), fn (array $paths) => Attachment::withTrashed()->whereIn('path', $paths)->pluck('path')->all()),
            ...$this->unknown($folder(ReportStore::DIR), fn (array $paths) => AutomationRun::withTrashed()->whereIn('report_path', $paths)->pluck('report_path')->all()),
        ];

        if ($scope['project'] === null) {
            array_push($found,
                ...$this->unknown('avatars', fn (array $paths) => User::query()->whereIn('avatar_path', $paths)->pluck('avatar_path')->all()),
                ...$this->unknown('incoming', fn (array $paths) => PendingUpload::query()->where('expires_at', '>=', now())
                    ->whereIn('id', array_map(basename(...), $paths))->pluck('id')->map(fn ($id) => "incoming/{$id}")->all()),
            );
        }

        return array_values(array_filter($found, fn (string $path) => $disk->lastModified($path) < $before));
    }

    /**
     * @param  callable(list<string>): array<int, mixed>  $known  những đường dẫn còn được dùng trong số đã cho
     * @return list<string>
     */
    private function unknown(string $folder, callable $known): array
    {
        $out = [];

        foreach (array_chunk($this->disk()->allFiles($folder), 500) as $paths) {
            array_push($out, ...array_values(array_diff($paths, $known($paths))));
        }

        return $out;
    }

    /**
     * @param  Scope  $scope
     * @return array{count: int, size: int}
     */
    private function logs(array $scope): array
    {
        $files = $this->logFiles($scope);

        return ['count' => count($files), 'size' => (int) array_sum(array_map(filesize(...), $files))];
    }

    /**
     * Nhật ký lỗi của phần mềm (storage/logs), không phải nhật ký hoạt động. Không thuộc dự án nào nên chọn dự án thì bỏ qua.
     *
     * @param  Scope  $scope
     * @return list<string>
     */
    private function logFiles(array $scope): array
    {
        return $scope['project'] !== null || ! is_dir(storage_path('logs')) ? [] : array_values(array_filter(
            File::glob(storage_path('logs/*.log')),
            fn (string $path) => filesize($path) > 0 && ($scope['days'] === 0 || filemtime($path) < now()->subDays($scope['days'])->getTimestamp()),
        ));
    }

    /**
     * @param  Scope  $scope
     * @return array{count: int, size: int}
     */
    private function cleanReports(array $scope): array
    {
        $done = ['count' => 0, 'size' => 0];
        $this->runs($scope)->chunkById(100, function ($runs) use (&$done): void {
            foreach ($runs as $run) {
                $done['count']++;
                $done['size'] += (int) $run->report_size;
                $this->reports->remove($run, null);
            }
        });

        return $done;
    }

    /**
     * @param  Scope  $scope
     * @return array{count: int, size: int}
     */
    private function cleanAttachments(string $group, array $scope): array
    {
        $done = ['count' => 0, 'size' => 0];
        $this->attachments($group, $scope)->chunkById(200, function ($attachments) use (&$done): void {
            foreach ($attachments as $a) {
                SecureUpload::delete($a->path);
                $a->forceDelete();
                $done['count']++;
                $done['size'] += $a->size;
            }
        });

        return $done;
    }

    /**
     * @param  Scope  $scope
     * @return array{count: int, size: int}
     */
    private function cleanLeftovers(array $scope): array
    {
        $paths = $this->leftovers($scope);
        $done = $this->files($paths);
        $this->disk()->delete($paths);

        if ($scope['project'] === null) {
            PendingUpload::query()->where('expires_at', '<', now())->delete();
        }

        return $done;
    }

    /**
     * @param  Scope  $scope
     * @return array{count: int, size: int}
     */
    private function cleanLogs(array $scope): array
    {
        $done = $this->logs($scope);
        array_map(fn (string $path) => file_put_contents($path, ''), $this->logFiles($scope)); // để trống, không xoá: tiến trình khác có thể đang mở

        return $done;
    }

    /**
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $query
     * @return array{count: int, size: int}
     */
    private function sum(Builder $query, string $column): array
    {
        return ['count' => (clone $query)->count(), 'size' => (int) (clone $query)->sum($column)];
    }

    /**
     * @param  list<string>  $paths
     * @return array{count: int, size: int}
     */
    private function files(array $paths): array
    {
        return ['count' => count($paths), 'size' => (int) array_sum(array_map($this->disk()->size(...), $paths))];
    }

    private function disk(): FilesystemAdapter
    {
        /** @var FilesystemAdapter */
        return Storage::disk(config('uploads.disk'));
    }
}
