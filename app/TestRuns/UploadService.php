<?php

namespace App\TestRuns;

use App\Automation\ReportStore;
use App\Models\Attachment;
use App\Models\AutomationRun;
use App\Models\PendingUpload;
use App\Models\Project;
use App\Models\TestResult;
use App\Models\User;
use App\Models\WorkItem;
use App\Rules\SafeFile;
use App\Support\SecureUpload;
use App\WorkItems\AttachmentService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Tải evidence lên từng khúc, dùng chung cho web và AI agent (docs/PLAN.md mục 6.3): xin chỗ, gửi các khúc theo thứ tự tới
 * URL ký có hạn, khúc cuối tới thì kiểm cả file (SafeFile) rồi mới thành đính kèm. Hosting giới hạn mỗi lần gửi vài MB vẫn dùng được.
 */
class UploadService
{
    private const TTL_HOURS = 2;

    public function __construct(private AttachmentService $attachments, private TestRunService $runs, private ReportStore $reports) {}

    /** Quyền kiểm ở nơi gọi. Tên và dung lượng sai thì báo ngay, khỏi tải lên rồi mới biết. */
    public function start(Project $project, TestResult|WorkItem|AutomationRun|Project $target, User $user, string $name, int $size, bool $automation = false): PendingUpload
    {
        $name = mb_substr(basename(str_replace('\\', '/', $name)), -255);
        // report Allure là đường riêng: giới hạn riêng, ReportStore kiểm nội dung
        $isReport = $target instanceof AutomationRun || $automation;
        $max = (int) config($automation ? 'ingest.automation_max_kb' : ($isReport ? 'uploads.report_max_kb' : 'uploads.max_kb'));

        if ($size < 1 || $size > $max * 1024) {
            throw ValidationException::withMessages(['size' => __('uploads.too_large', ['max' => SafeFile::formatMb($max)])]);
        }

        if (! $isReport && SafeFile::hasBlockedExtension($name, html: true)) {
            throw ValidationException::withMessages(['name' => __('uploads.blocked')]);
        }

        return PendingUpload::create([
            'project_id' => $project->id, 'user_id' => $user->id, 'attachable_type' => $target::class, 'attachable_id' => $target->id,
            'name' => $name, 'size' => $size, 'received' => 0, 'expires_at' => now()->addHours(self::TTL_HOURS),
        ]);
    }

    /**
     * Gửi file trước, gửi form sau: file nằm chờ ở dự án, form chỉ kèm mã. Nhờ vậy form nào cũng nhận được file lớn hơn
     * upload_max_filesize của máy chủ. $automation: file kết quả automation, được là .html và có giới hạn riêng.
     */
    public function stash(Project $project, User $user, string $name, int $size, bool $automation = false): PendingUpload
    {
        return $this->start($project, $project, $user, $name, $size, $automation);
    }

    /**
     * Đặt các file đã gửi trước vào yêu cầu như thể vừa tải lên, để luật kiểm file của từng form giữ nguyên.
     * Chỉ lấy file của chính người gửi trong dự án này; xong yêu cầu thì bỏ.
     *
     * @param  array<mixed>  $ids
     */
    public function receive(Request $request, Project $project, array $ids, string $field, bool $many = true): void
    {
        $ids = array_values(array_filter(array_slice($ids, 0, (int) config('uploads.attachments_per_request') + 1), is_string(...)));

        if ($ids === []) {
            return;
        }

        $found = PendingUpload::query()->whereKey($ids)->where(['project_id' => $project->id, 'user_id' => $request->user()->id, 'attachable_type' => Project::class])
            ->whereColumn('received', 'size')->where('expires_at', '>', now())->get()->keyBy('id');
        app()->terminating(fn () => $found->each($this->discard(...)));

        if ($found->count() !== count($ids)) {
            throw ValidationException::withMessages([$field => __('uploads.expired')]);
        }

        $disk = Storage::disk(config('uploads.disk'));
        $files = array_map(fn (string $id): UploadedFile => new UploadedFile($disk->path($found[$id]->path()), $found[$id]->name, null, null, true), $ids);
        $request->files->set($field, $many ? $files : $files[0]);
    }

    /** URL ký chỉ gồm đường dẫn, không kèm tên máy chủ: chạy sau proxy vẫn đúng */
    public function path(PendingUpload $upload): string
    {
        return URL::temporarySignedRoute('uploads.append', $upload->expires_at, ['upload' => $upload->id], false);
    }

    /**
     * Nhận một khúc bắt đầu ở $offset. Sai chỗ thì trả 409 kèm số byte đã có để bên gửi tiếp từ đó.
     *
     * @param  resource  $stream
     */
    public function append(PendingUpload $upload, int $offset, $stream): Attachment|AutomationRun|PendingUpload|null
    {
        try {
            // giữ khoá dòng: hai khúc tới cùng lúc không ghi chồng lên nhau
            return DB::transaction(function () use ($upload, $offset, $stream): Attachment|AutomationRun|PendingUpload|null {
                $upload = PendingUpload::query()->lockForUpdate()->findOrFail($upload->id);
                abort_if($offset !== $upload->received, 409, (string) $upload->received);
                $disk = Storage::disk(config('uploads.disk'));
                $disk->makeDirectory('incoming');
                $file = fopen($disk->path($upload->path()), 'c+b');
                abort_if($file === false, 500);
                // khúc trước ghi dở (mất mạng giữa chừng): bỏ phần thừa rồi ghi lại từ đúng chỗ
                ftruncate($file, max(0, $offset));
                fseek($file, $offset);
                $left = $upload->size - $offset;
                $written = (int) stream_copy_to_stream($stream, $file, $left + 1);
                fclose($file);

                if ($written > $left || $written === 0) {
                    throw ValidationException::withMessages(['size' => __('uploads.size_mismatch')]);
                }

                $upload->update(['received' => $offset + $written]);

                return $upload->received === $upload->size ? $this->finish($upload) : null;
            });
        } catch (ValidationException $e) {
            $this->discard($upload); // file không hợp lệ: không giữ lại gì

            throw $e;
        }
    }

    /** Evidence của kết quả automation: vào thùng rác, ghi nhật ký ở lần chạy */
    public function trash(Attachment $attachment, User $user): void
    {
        DB::transaction(function () use ($attachment, $user): void {
            $attachment->forceFill(['deleted_by' => $user->id])->save();
            $attachment->delete();
            $run = AutomationRun::query()->whereHas('results', fn ($q) => $q->whereKey($attachment->attachable_id))->first();
            $run !== null && activity('automation_run')->causedBy($user)->performedOn($run)->event('evidence_removed')
                ->withChanges(['old' => ['file' => $attachment->original_name]])->log('evidence_removed');
        });
    }

    public function delete(Attachment $attachment, TestResult $result, User $user): void
    {
        // vào thùng rác: file giữ 30 ngày để phục hồi được, trash:purge mới xoá hẳn
        DB::transaction(function () use ($attachment, $result, $user): void {
            $attachment->forceFill(['deleted_by' => $user->id])->save();
            $attachment->delete();
            $this->runs->log($result->run, $user, 'evidence_removed', [], ['test_case' => $result->testCase?->tc_id, 'file' => $attachment->original_name]);
        });
    }

    /** Bỏ các lần tải dở đã quá hạn */
    public function prune(): int
    {
        $old = PendingUpload::query()->where('expires_at', '<', now())->get();
        $old->each($this->discard(...));

        return $old->count();
    }

    private function finish(PendingUpload $upload): Attachment|AutomationRun|PendingUpload
    {
        $target = $upload->attachable;

        if ($target instanceof Project) {
            return $upload; // nằm chờ form lấy (receive)
        }

        if ($target instanceof AutomationRun) {
            $run = $this->reports->attach($target, Storage::disk(config('uploads.disk'))->path($upload->path()), $upload->user);
            $this->discard($upload);

            return $run;
        }

        abort_unless($target instanceof TestResult || $target instanceof WorkItem, 404);
        abort_if($target instanceof TestResult && $target->run === null, 404); // lần chạy vừa vào thùng rác
        $file = new UploadedFile(Storage::disk(config('uploads.disk'))->path($upload->path()), $upload->name, null, null, true);

        $check = Validator::make(['file' => $file], ['file' => [new SafeFile(html: true)]]);

        if ($check->fails()) {
            throw ValidationException::withMessages(['file' => $check->errors()->first('file')]);
        }

        if ($target instanceof WorkItem) {
            $this->attachments->store($target, $upload->user, [$file]);
            $attachment = $target->attachments()->reorder()->latest('id')->firstOrFail();
        } else {
            $path = SecureUpload::storeClean($file, "attachments/{$upload->project_id}")
                ?? throw ValidationException::withMessages(['file' => __('tickets.error.image', ['name' => $upload->name])]);
            $attachment = $target->attachments()->create([
                'project_id' => $upload->project_id, 'path' => $path, 'original_name' => $upload->name,
                'mime' => mb_substr((string) $file->getMimeType(), 0, 100), 'size' => $file->getSize(), 'uploaded_by' => $upload->user_id,
            ]);
            $this->runs->log($target->run, $upload->user, 'evidence_added', ['test_case' => $target->testCase?->tc_id, 'file' => $upload->name]);
        }

        $this->discard($upload);

        return $attachment;
    }

    private function discard(PendingUpload $upload): void
    {
        Storage::disk(config('uploads.disk'))->delete($upload->path());
        $upload->delete();
    }
}
