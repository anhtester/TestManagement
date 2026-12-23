<?php

namespace App\Cleanup;

use App\Automation\ReportStore;
use App\Demo\DemoProject;
use App\Models\Project;
use App\Models\SystemSetting;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Xoá hẳn dữ liệu của dự án (người dùng yêu cầu 23-12-2026), không qua thùng rác: một dự án, hoặc mọi dự án.
 * Mọi bảng của dự án có khoá ngoại xoá theo bảng projects; ở đây dọn thêm vài chỗ không có khoá ngoại và file trên đĩa.
 * Giữ lại: tài khoản, vai trò, cài đặt hệ thống, nhật ký hoạt động, bản sao lưu. Chỉ gọi từ web, bởi Admin; API và MCP không có.
 */
class DataWiper
{
    /** Bảng gắn dự án mà không có khoá ngoại */
    private const LOOSE = ['model_has_roles', 'model_has_permissions'];

    /**
     * Có gì sẽ mất, kể cả thứ đang nằm trong thùng rác.
     *
     * @return array<string, int>
     */
    public function counts(): array
    {
        $tables = [
            'projects' => 'projects', 'requirements' => 'requirements', 'test_cases' => 'test_cases', 'runs' => 'test_runs',
            'automation' => 'automation_runs', 'tickets' => 'work_items', 'files' => 'attachments',
        ];

        return array_map(fn (string $table): int => DB::table($table)->count(), $tables);
    }

    public function project(Project $project): void
    {
        $this->delete([$project->id]);
        $this->disk()->deleteDirectory("attachments/{$project->id}");
        $this->disk()->deleteDirectory(ReportStore::DIR."/{$project->id}");
    }

    /** @return array<string, int> số đã xoá */
    public function everything(): array
    {
        $counts = $this->counts();
        $this->delete(null);

        foreach (['attachments', ReportStore::DIR, 'incoming'] as $folder) {
            $this->disk()->deleteDirectory($folder);
        }

        return $counts;
    }

    /** @param  list<int>|null  $ids  null: mọi dự án */
    private function delete(?array $ids): void
    {
        DB::transaction(function () use ($ids): void {
            foreach (self::LOOSE as $table) {
                DB::table($table)->when($ids === null, fn ($q) => $q->whereNotNull('project_id'), fn ($q) => $q->whereIn('project_id', $ids))->delete();
            }

            // thông báo trong app trỏ vào ticket, lần chạy đã mất
            DB::table('notifications')->when($ids !== null, fn ($q) => $q->whereIn('data->project_id', $ids))->delete();
            // truy vấn thẳng, không qua model: cả nghìn mục chỉ để lại một dòng nhật ký tổng, do nơi gọi ghi
            DB::table('projects')->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))->delete();
            $demo = (int) SystemSetting::query()->where('key', DemoProject::SETTING)->value('value');

            if ($demo > 0 && ($ids === null || in_array($demo, $ids, true))) {
                SystemSetting::put(DemoProject::SETTING, null);
            }
        });
    }

    /** Câu phải gõ để xoá sạch, so không phân biệt hoa thường và dấu: bộ gõ tiếng Việt hay tự thêm dấu */
    public static function confirmed(string $typed): bool
    {
        $plain = fn (string $text): string => Str::upper(Str::ascii(Str::squish($text)));

        return $plain($typed) === $plain(__('admin.wipe.phrase'));
    }

    private function disk(): Filesystem
    {
        return Storage::disk(config('uploads.disk'));
    }
}
