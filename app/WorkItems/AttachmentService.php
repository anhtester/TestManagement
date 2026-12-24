<?php

namespace App\WorkItems;

use App\Models\Attachment;
use App\Models\User;
use App\Models\WorkItem;
use App\Models\WorkItemComment;
use App\Rules\SafeFile;
use App\Support\SecureUpload;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Đính kèm của ticket và comment, theo luật tải lên chung (docs/PLAN.md mục 9). */
class AttachmentService
{
    public function __construct(private WorkItemService $tickets) {}

    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        return ['files' => ['array', 'max:'.config('uploads.attachments_per_request')], 'files.*' => ['file', new SafeFile(html: true)]];
    }

    /**
     * @param  array<int, UploadedFile>  $files  đã qua rules()
     * @return list<Attachment> theo đúng thứ tự file gửi lên
     */
    public function store(WorkItem $item, User $user, array $files, ?WorkItemComment $comment = null): array
    {
        $paths = $stored = [];

        try {
            DB::transaction(function () use ($item, $user, $files, $comment, &$paths, &$stored): void {
                foreach ($files as $i => $file) {
                    $path = SecureUpload::storeClean($file, "attachments/{$item->project_id}");

                    if ($path === null) {
                        throw ValidationException::withMessages(["files.{$i}" => __('tickets.error.image', ['name' => $file->getClientOriginalName()])]);
                    }

                    $paths[] = $path;
                    $name = mb_substr($file->getClientOriginalName(), -255);
                    $stored[] = ($comment ?? $item)->attachments()->create([
                        'project_id' => $item->project_id, 'path' => $path, 'original_name' => $name,
                        'mime' => mb_substr((string) $file->getMimeType(), 0, 100), 'size' => $file->getSize(), 'uploaded_by' => $user->id,
                    ]);
                    $this->tickets->log($item, $user, 'attachment_added', ['file' => $name]);
                }
            });
        } catch (Throwable $e) {
            // không để lại file mồ côi khi không ghi được
            array_map(SecureUpload::delete(...), $paths);

            throw $e;
        }

        return $stored;
    }

    public function delete(Attachment $attachment, WorkItem $item, User $user): void
    {
        // vào thùng rác: file giữ 30 ngày để phục hồi được, trash:purge mới xoá hẳn
        DB::transaction(function () use ($attachment, $item, $user): void {
            $attachment->forceFill(['deleted_by' => $user->id])->save();
            $attachment->delete();
            $this->tickets->log($item, $user, 'attachment_removed', [], ['file' => $attachment->original_name]);
        });
    }
}
