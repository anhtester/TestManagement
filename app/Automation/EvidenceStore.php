<?php

namespace App\Automation;

use App\Ingest\SecretScanner;
use App\Models\Attachment;
use App\Models\AutomationResult;
use App\Models\AutomationRun;
use App\Models\IngestBatch;
use App\Models\User;
use App\Models\WorkItem;
use App\Rules\SafeFile;
use App\Support\SecureUpload;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;
use ZipArchive;

/**
 * Ảnh, video, log mà script (Allure, Playwright) đính vào test hỏng: lấy từ chính file .zip kết quả, lưu cạnh kết quả của test đó.
 * Chỉ lấy của lần thử hỏng, vì đó là bằng chứng của lỗi. File không hợp lệ thì bỏ qua, không làm hỏng việc nhận kết quả.
 * Giữ cùng luật với report: N lần chạy gần nhất, lần chạy gắn mốc release giữ luôn.
 */
class EvidenceStore
{
    private const PER_RESULT = 10;

    private const PER_RUN = 200;

    /** Log che bí mật theo từng dòng; một dòng dài hơn mức này thì không dò chắc được nên không lưu */
    private const MAX_LINE = 2 * 1024 * 1024;

    /** Tính theo nội dung file; .zip chỉ nhận gói trace của Playwright (isTrace) */
    private const TYPES = '~^(image/(png|jpeg|webp|gif)|video/(mp4|webm)|application/(pdf|json)|text/.+)$~';

    /** Trả về số file đã lưu */
    public function save(AutomationRun $run, IngestBatch $batch, ReportFile $report, User $user): int
    {
        $wanted = [];

        foreach ($report->tests as $test) {
            if ($test['evidence'] !== []) {
                $hash = AutomationService::hash($test);
                $wanted[$hash] = [...$wanted[$hash] ?? [], ...$test['evidence']];
            }
        }

        $zip = new ZipArchive;

        if ($wanted === []) {
            return 0;
        }

        // gửi một file index.html lẻ: chỉ có phần chữ nằm sẵn trong đó
        $opened = $report->zip !== null && $zip->open($report->zip, ZipArchive::RDONLY) === true;

        $left = self::PER_RUN - self::ofRuns(fn ($q) => $q->whereKey($run->id))->count();
        $saved = 0;

        try {
            $results = AutomationResult::query()->where('automation_run_id', $run->id)->where('ingest_batch_id', $batch->id)
                ->whereIn('test_hash', array_keys($wanted))->with('attachments')->get();

            foreach ($results as $result) {
                $have = array_values($result->attachments->map(fn (Attachment $a): string => $a->original_name.'|'.$a->size)->all());

                foreach ($wanted[$result->test_hash] as $file) {
                    if ($saved >= $left || count($have) >= self::PER_RESULT) {
                        break;
                    }

                    $mark = $this->store($opened ? $zip : null, $file, $result, $run, $user, $have);

                    if ($mark !== null) {
                        $have[] = $mark;
                        $saved++;
                    }
                }
            }
        } finally {
            $opened && $zip->close();
        }

        $saved > 0 && self::prune($run->project_id, ReportStore::keep());

        return $saved;
    }

    /**
     * @param  array{name: string, source: string, body?: string}  $file
     * @param  list<string>  $have  "tên|dung lượng" đã có: gửi lại cùng kết quả không nhân đôi file
     */
    private function store(?ZipArchive $zip, array $file, AutomationResult $result, AutomationRun $run, User $user, array $have): ?string
    {
        $index = isset($file['body']) || $zip === null ? false : $zip->locateName($file['source'], ZipArchive::FL_NODIR);
        $size = isset($file['body']) ? strlen($file['body']) : ($index === false ? 0 : (int) ($zip->statIndex($index)['size'] ?? 0));

        if ($size < 1 || $size > self::limit($file['source'])) {
            return null;
        }

        $temp = (string) tempnam(sys_get_temp_dir(), 'tm-ev');
        $path = null;

        try {
            // chép theo luồng: gói trace có thể vài chục MB
            file_put_contents($temp, $file['body'] ?? ($zip?->getStreamIndex((int) $index) ?: ''));
            $upload = new UploadedFile($temp, $file['name'], test: true);
            $mime = Str::lower((string) $upload->getMimeType());

            $isTrace = $mime === 'application/zip' && self::isTrace($temp);

            if ((! $isTrace && preg_match(self::TYPES, $mime) !== 1) || Validator::make(['file' => $upload], ['file' => [new SafeFile(intdiv(self::limit($file['source']), 1024))]])->fails()) {
                return null;
            }

            if (str_starts_with($mime, 'text/') || $mime === 'application/json') {
                if (! self::redact($temp)) {
                    return null;
                }

                clearstatcache(true, $temp);
                $size = (int) filesize($temp);
            }

            $mark = $file['name'].'|'.$size;

            if (in_array($mark, $have, true) || ($path = SecureUpload::storeClean($upload, "attachments/{$run->project_id}")) === null) {
                return null;
            }

            $result->attachments()->create([
                'project_id' => $run->project_id, 'path' => $path, 'original_name' => $file['name'],
                'mime' => $isTrace ? Attachment::TRACE : mb_substr($mime, 0, 100), 'size' => $size, 'uploaded_by' => $user->id,
            ]);

            return $mark;
        } catch (Throwable $e) {
            SecureUpload::delete($path);
            report($e);

            return null;
        } finally {
            @unlink($temp);
        }
    }

    /** Dung lượng tối đa của một file, theo byte; trace gói cả trang nên được bằng mức của report */
    public static function limit(string $source): int
    {
        return (int) config(str_ends_with(strtolower($source), '.zip') ? 'uploads.report_max_kb' : 'uploads.max_kb') * 1024;
    }

    /** Che bí mật trong file chữ, đọc từng phần vì log có thể tới 100 MB. false: không dò được */
    private static function redact(string $path): bool
    {
        $from = fopen($path, 'rb');
        $clean = $path.'.clean';
        $to = fopen($clean, 'wb');

        if ($from === false || $to === false) {
            return false;
        }

        $block = '';
        $ok = true;

        while (($line = fgets($from, self::MAX_LINE + 2)) !== false) {
            if (strlen($line) > self::MAX_LINE) {
                $ok = false;
                break;
            }

            $block .= $line;

            if (strlen($block) >= 1024 * 1024) {
                fwrite($to, SecretScanner::redact($block));
                $block = '';
            }
        }

        fwrite($to, SecretScanner::redact($block));
        fclose($from);
        fclose($to);
        $ok = $ok && copy($clean, $path);
        @unlink($clean);

        return $ok;
    }

    private static function isTrace(string $path): bool
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return false;
        }

        $found = false;

        for ($i = 0; $i < min($zip->numFiles, 20000) && ! $found; $i++) {
            $found = preg_match('/^[\w-]+\.trace$/', (string) $zip->getNameIndex($i)) === 1;
        }

        $zip->close();

        return $found;
    }

    /** Bug mở từ kết quả automation mang theo bản sao evidence: lần chạy cũ bị dọn thì bug vẫn còn bằng chứng */
    public function copyTo(AutomationResult $result, WorkItem $item, User $user): void
    {
        $disk = Storage::disk(config('uploads.disk'));

        foreach ($result->attachments as $a) {
            $path = "attachments/{$item->project_id}/".Str::uuid()->toString().'.'.pathinfo($a->path, PATHINFO_EXTENSION);

            if ($disk->exists($a->path) && $disk->copy($a->path, $path)) {
                $item->attachments()->create([...$a->only(['original_name', 'mime', 'size']), 'project_id' => $item->project_id, 'path' => $path, 'uploaded_by' => $user->id]);
            }
        }
    }

    /** Bỏ evidence của các lần chạy cũ vượt số lần giữ */
    public static function prune(int $projectId, int $keep): int
    {
        $latest = AutomationRun::query()->where('project_id', $projectId)->whereNull('milestone_id')
            ->orderByDesc('started_at')->orderByDesc('id')->limit($keep)->pluck('id');

        return self::delete(self::ofRuns(fn ($q) => $q->where('project_id', $projectId)->whereNull('milestone_id')
            ->whereNull('deleted_at')->whereNotIn('id', $latest))); // lần chạy ở thùng rác còn phục hồi được: evidence đi theo nó, bị xoá cùng lúc xoá vĩnh viễn
    }

    /** @param  callable(Builder<AutomationRun>): mixed  $runs */
    public static function deleteOf(callable $runs): int
    {
        return self::delete(self::ofRuns($runs));
    }

    /** @param  Builder<Attachment>  $query */
    public static function delete(Builder $query): int
    {
        $total = 0;
        $query->chunkById(200, function ($attachments) use (&$total): void {
            foreach ($attachments as $a) {
                SecureUpload::delete($a->path);
                $a->forceDelete();
                $total++;
            }
        });

        return $total;
    }

    /**
     * @param  callable(Builder<AutomationRun>): mixed  $runs
     * @return Builder<Attachment>
     */
    private static function ofRuns(callable $runs): Builder
    {
        $ids = AutomationRun::withTrashed()->select('id');
        $runs($ids);

        return Attachment::withTrashed()->where('attachable_type', AutomationResult::class)
            ->whereIn('attachable_id', AutomationResult::query()->select('id')->whereIn('automation_run_id', $ids));
    }
}
