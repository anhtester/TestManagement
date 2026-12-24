<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\AutomationResult;
use App\Models\Project;
use App\Models\TestResult;
use App\Models\WorkItem;
use App\Models\WorkItemComment;
use App\Support\Undo;
use App\TestRuns\UploadService;
use App\WorkItems\AttachmentService;
use App\WorkItems\WorkItemAccess;
use Illuminate\Filesystem\LocalFilesystemAdapter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** File đính kèm của ticket, comment. Mở file cần cả URL ký còn hạn lẫn quyền xem project. */
class AttachmentController extends Controller
{
    public function __construct(private AttachmentService $attachments, private UploadService $uploads) {}

    public function store(Request $request, Project $project, int $number): RedirectResponse
    {
        $this->authorize('view', $project);
        abort_unless((new WorkItemAccess($request->user(), $project))->comment(), 403);
        $item = WorkItem::query()->where('project_id', $project->id)->where('number', $number)->firstOrFail();
        $request->validate([...AttachmentService::rules(), 'files' => ['required', 'array', 'max:'.config('uploads.attachments_per_request')]]);
        $this->attachments->store($item, $request->user(), $request->file('files'));

        return back();
    }

    public function show(Request $request, Project $project, Attachment $attachment): BinaryFileResponse|StreamedResponse
    {
        $this->authorize('view', $project);
        abort_unless($attachment->project_id === $project->id, 404);
        // comment đã xoá, ticket hoặc lần chạy trong thùng rác: file cũng không mở được
        $result = $this->result($attachment);
        $result === null && $this->item($attachment);
        // trace ghi cả mật khẩu đã gõ: chép sang bug rồi vẫn chỉ người xem được lần chạy mới mở được
        ($result !== null || $attachment->mime === Attachment::TRACE) && $this->authorize('viewRuns', $project);
        $inline = in_array($attachment->mime, Attachment::INLINE, true) && ! $request->boolean('download');

        $headers = [
            'Content-Type' => $inline ? $attachment->mime : 'application/octet-stream',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox",
            'Cache-Control' => 'private, max-age=86400',
        ];
        $disk = Storage::disk(config('uploads.disk'));

        // đĩa cục bộ: trả theo khoảng byte để tua được video
        return $disk instanceof LocalFilesystemAdapter && $disk->exists($attachment->path)
            ? (new BinaryFileResponse($disk->path($attachment->path), 200, $headers))->setContentDisposition(
                $inline ? 'inline' : 'attachment', $attachment->original_name, Str::ascii(str_replace(['%', '/', '\\'], '-', $attachment->original_name)) ?: 'file')
            : $disk->response($attachment->path, $attachment->original_name, $headers, $inline ? 'inline' : 'attachment');
    }

    /** Mở gói trace của Playwright bằng trình xem đi kèm app; trình xem tải gói qua địa chỉ có ký như mọi tệp khác */
    public function trace(Request $request, Project $project, Attachment $attachment): Response
    {
        $this->authorize('view', $project);
        abort_unless($attachment->project_id === $project->id && $attachment->mime === Attachment::TRACE, 404);
        $this->authorize('viewRuns', $project);
        $result = $this->result($attachment);
        abort_if($result instanceof TestResult, 404);
        // evidence của lần chạy, hoặc bản chép trong bug
        [$tc, $title, $back] = $result === null
            ? [($item = $this->item($attachment)->setRelation('project', $project))->key(), $item->title, "ticket/{$item->key()}"]
            : [$result->tc_key, $result->title, "automation/{$result->run->setRelation('project', $project)->key()}?q=".urlencode(mb_substr((string) ($result->tc_key ?? $result->title), 0, 100)).'#results'];

        return Inertia::render('projects/automation/trace', [
            'project' => ProjectController::projectProps($project), 'can' => ProjectController::abilities($request->user(), $project),
            'file' => $attachment->original_name, 'url' => $attachment->url($project), 'tc' => $tc, 'title' => $title, 'back' => "/projects/{$project->code}/{$back}",
        ]);
    }

    public function destroy(Request $request, Project $project, Attachment $attachment): RedirectResponse
    {
        $this->authorize('view', $project);
        abort_unless($attachment->project_id === $project->id, 404);

        if ($result = $this->result($attachment)) {
            abort_unless($attachment->uploaded_by === $request->user()->id || $request->user()->can('manageRuns', $project), 403);
            $result instanceof AutomationResult ? $this->uploads->trash($attachment, $request->user()) : $this->uploads->delete($attachment, $result, $request->user());
            Undo::flash(__('trash.deleted_file', ['name' => $attachment->original_name]), $project, 'attachment', $attachment->id);

            return back();
        }

        $item = $this->item($attachment);
        $access = new WorkItemAccess($request->user(), $project);
        abort_unless($attachment->uploaded_by === $request->user()->id || $access->edit($item), 403);
        $this->attachments->delete($attachment, $item, $request->user());
        Undo::flash(__('trash.deleted_file', ['name' => $attachment->original_name]), $project, 'attachment', $attachment->id);

        return back();
    }

    /** Evidence của một kết quả chạy; null nếu là đính kèm của ticket, comment */
    private function result(Attachment $attachment): TestResult|AutomationResult|null
    {
        return match ($attachment->attachable_type) {
            TestResult::class => TestResult::query()->whereHas('run')->with('run')->findOrFail($attachment->attachable_id),
            AutomationResult::class => AutomationResult::query()->whereHas('run')->findOrFail($attachment->attachable_id),
            default => null,
        };
    }

    private function item(Attachment $attachment): WorkItem
    {
        $id = $attachment->attachable_type === WorkItemComment::class
            ? WorkItemComment::query()->findOrFail($attachment->attachable_id)->work_item_id
            : $attachment->attachable_id;

        return WorkItem::query()->findOrFail($id);
    }
}
