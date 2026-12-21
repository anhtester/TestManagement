<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Project;
use App\Models\WorkItem;
use App\Models\WorkItemComment;
use App\WorkItems\AttachmentService;
use App\WorkItems\WorkItemAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** File đính kèm của ticket, comment. Mở file cần cả URL ký còn hạn lẫn quyền xem project. */
class AttachmentController extends Controller
{
    public function __construct(private AttachmentService $attachments) {}

    public function store(Request $request, Project $project, int $number): RedirectResponse
    {
        $this->authorize('view', $project);
        abort_unless((new WorkItemAccess($request->user(), $project))->comment(), 403);
        $item = WorkItem::query()->where('project_id', $project->id)->where('number', $number)->firstOrFail();
        $request->validate([...AttachmentService::rules(), 'files' => ['required', 'array', 'max:'.config('uploads.attachments_per_request')]]);
        $this->attachments->store($item, $request->user(), $request->file('files'));

        return back();
    }

    public function show(Request $request, Project $project, Attachment $attachment): StreamedResponse
    {
        $this->authorize('view', $project);
        abort_unless($attachment->project_id === $project->id, 404);
        $this->item($attachment); // comment đã xoá, ticket trong thùng rác: file cũng không mở được
        $inline = in_array($attachment->mime, Attachment::INLINE, true) && ! $request->boolean('download');

        return Storage::disk(config('uploads.disk'))->response($attachment->path, $attachment->original_name, [
            'Content-Type' => $inline ? $attachment->mime : 'application/octet-stream',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox",
            'Cache-Control' => 'private, max-age=86400',
        ], $inline ? 'inline' : 'attachment');
    }

    public function destroy(Request $request, Project $project, Attachment $attachment): RedirectResponse
    {
        $this->authorize('view', $project);
        abort_unless($attachment->project_id === $project->id, 404);
        $item = $this->item($attachment);
        $access = new WorkItemAccess($request->user(), $project);
        abort_unless($attachment->uploaded_by === $request->user()->id || $access->edit($item), 403);
        $this->attachments->delete($attachment, $item, $request->user());

        return back();
    }

    private function item(Attachment $attachment): WorkItem
    {
        $id = $attachment->attachable_type === WorkItemComment::class
            ? WorkItemComment::query()->findOrFail($attachment->attachable_id)->work_item_id
            : $attachment->attachable_id;

        return WorkItem::query()->findOrFail($id);
    }
}
