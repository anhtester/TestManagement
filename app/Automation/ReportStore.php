<?php

namespace App\Automation;

use App\Models\AutomationRun;
use App\Models\Project;
use App\Models\SystemSetting;
use App\Models\User;
use App\Support\Memory;
use App\Support\SecureUpload;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Report của một lần chạy automation, lưu thành một file HTML: Allure (allure generate --single-file) hoặc Playwright (PlaywrightReport ghép lại).
 * File chỉ phục vụ qua AutomationReportController, trong khung cách ly không chạm tới phiên đăng nhập.
 * Mỗi dự án giữ report của KEEP lần chạy gần nhất; lần chạy gắn mốc release giữ luôn. Bỏ report không đụng tới kết quả đã lưu.
 */
class ReportStore
{
    public const DIR = 'reports';

    public const SETTING = 'reports.keep';

    public const KEEP = 20;

    /** Dấu hiệu của report Allure 2 và 3; report nhúng dữ liệu nên có thể nằm sâu trong file */
    private const MARK = ['allure', 'playwrightreport'];

    public static function keep(): int
    {
        return max(1, (int) SystemSetting::get(self::SETTING, (string) self::KEEP));
    }

    /** Nhận file đã tải xong; report cũ của lần chạy bị thay. */
    public function attach(AutomationRun $run, string $file, User $user): AutomationRun
    {
        Memory::reserve(Memory::REPORT);
        $temp = self::playwright($file);
        $file = $temp ?? $file;

        if (! self::isReport($file)) {
            throw ValidationException::withMessages(['file' => __('automation.error.not_report')]);
        }

        $path = self::DIR."/{$run->project_id}/".Str::uuid()->toString().'.html';
        $stream = fopen($file, 'rb');
        Storage::disk(config('uploads.disk'))->put($path, $stream === false ? '' : $stream);

        if (is_resource($stream)) {
            fclose($stream);
        }

        $size = (int) filesize($file);
        $temp !== null && @unlink($temp);
        $old = $run->report_path;
        $run->forceFill(['report_path' => $path, 'report_size' => $size, 'report_at' => now(), 'report_pruned_at' => null])->save();
        SecureUpload::delete($old);
        $this->log($run, $user, 'report_added', ['file_size' => self::mb((int) $run->report_size)]);
        $this->prune($run->project_id);

        return $run;
    }

    /** Report của Playwright (index.html, hoặc cả thư mục nén .zip) → file tạm mở được một mình; null nếu là loại khác */
    private static function playwright(string $file): ?string
    {
        if (file_get_contents($file, length: 4) === "PK\x03\x04") {
            return PlaywrightReport::fromZip($file);
        }

        $html = (int) filesize($file) <= (int) config('uploads.report_max_kb') * 1024 ? (string) file_get_contents($file) : '';

        if (! PlaywrightReport::is($html)) {
            return null;
        }

        file_put_contents($temp = (string) tempnam(sys_get_temp_dir(), 'tm-pw'), PlaywrightReport::singleFile($html, fn (string $path): bool => false));

        return $temp;
    }

    public function remove(AutomationRun $run, ?User $user): void
    {
        SecureUpload::delete($run->report_path);
        $size = $run->report_size;
        $run->forceFill(['report_path' => null, 'report_size' => null, 'report_pruned_at' => now()])->save();

        if ($user !== null) {
            $this->log($run, $user, 'report_removed', ['file_size' => self::mb((int) $size)]);
        }
    }

    /** Bỏ report cũ vượt số lần giữ, của một dự án hoặc mọi dự án. Trả về số report đã bỏ. */
    public function prune(?int $projectId = null): int
    {
        $keep = self::keep();
        $total = 0;

        foreach ($projectId === null ? Project::query()->pluck('id') : [$projectId] as $id) {
            $old = AutomationRun::query()->where('project_id', $id)->whereNotNull('report_path')->whereNull('milestone_id')
                ->orderByDesc('started_at')->orderByDesc('id')->skip($keep)->take(10000)->get();
            $old->each(fn (AutomationRun $run) => $this->remove($run, null));
            $total += $old->count();
            EvidenceStore::prune((int) $id, $keep);
        }

        return $total;
    }

    /** HTML thật và là report Allure; đọc từng khúc vì file có thể vài chục MB */
    public static function isReport(string $file): bool
    {
        $stream = fopen($file, 'rb');

        if ($stream === false) {
            return false;
        }

        try {
            $head = (string) fread($stream, 4096);

            if (preg_match('/^(\xEF\xBB\xBF)?\s*(<!--.*?-->\s*)*<(!doctype html|html)[\s>]/is', $head) !== 1) {
                return false;
            }

            // index.html của report nhiều file: dữ liệu nằm ở thư mục bên cạnh, mở một mình sẽ trống
            if (preg_match('/<script[^>]+src="(?!https?:|data:)/i', $head) === 1) {
                return false;
            }

            $tail = $head;

            while (true) {
                if (Str::contains($tail, self::MARK, ignoreCase: true)) {
                    return true;
                }

                if (feof($stream)) {
                    return false;
                }

                $tail = substr($tail, -20).fread($stream, 262144);
            }
        } finally {
            fclose($stream);
        }
    }

    private static function mb(int $bytes): string
    {
        return round($bytes / 1048576, 1).' MB';
    }

    /** @param  array<string, mixed>  $with */
    private function log(AutomationRun $run, User $user, string $event, array $with): void
    {
        activity('automation_run')->causedBy($user)->performedOn($run)->event($event)->withChanges(['attributes' => $with])->log($event);
    }
}
