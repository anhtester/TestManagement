<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\WorkItem;
use App\Models\WorkItemComment;
use App\Support\Undo;
use App\WorkItems\AttachmentService;
use App\WorkItems\InlineImages;
use App\WorkItems\TicketText;
use App\WorkItems\WorkItemAccess;
use App\WorkItems\WorkItemService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Comment của ticket: sửa, xoá của mình; Project Manager xoá được của người khác (quyền comment.moderate). */
class TicketCommentController extends Controller
{
    public function __construct(private WorkItemService $tickets, private AttachmentService $attachments) {}

    public function store(Request $request, Project $project, int $number): RedirectResponse
    {
        $this->authorize('view', $project);
        abort_unless((new WorkItemAccess($request->user(), $project))->comment(), 403);
        $item = WorkItem::query()->where('project_id', $project->id)->where('number', $number)->firstOrFail();
        $data = $request->validate([
            'body' => ['nullable', 'required_without:files', 'string', 'max:20000'],
            'mentions' => ['array', 'max:50'],
            'mentions.*' => ['integer'],
            ...AttachmentService::rules(),
        ]);
        TicketText::check($request, ['body' => $data['body'] ?? null]);

        DB::transaction(function () use ($request, $item, $data): void {
            $comment = $this->tickets->comment($item, $request->user(), $data['body'] ?? null, $this->mentions($data));
            $stored = $this->attachments->store($item, $request->user(), $request->file('files') ?? [], $comment);

            // ảnh dán vào nội dung: trỏ tới file vừa lưu
            if (str_contains((string) $comment->body, '](attachment-file:')) {
                $comment->forceFill(['body' => InlineImages::link((string) $comment->body, $stored)])->saveQuietly();
            }
        });

        return back();
    }

    public function update(Request $request, Project $project, WorkItemComment $comment): RedirectResponse
    {
        $this->own($request, $project, $comment);
        $access = new WorkItemAccess($request->user(), $project);
        abort_unless($comment->user_id === $request->user()->id && $access->comment(), 403);
        $request->merge(['body' => InlineImages::normalize((string) $request->input('body'), $project->code)]);
        $data = $request->validate([
            'body' => ['required', 'string', 'max:20000'],
            'mentions' => ['array', 'max:50'],
            'mentions.*' => ['integer'],
        ]);
        TicketText::check($request, ['body' => $data['body']]);
        $this->tickets->editComment($comment, $request->user(), $data['body'], $this->mentions($data));

        return back();
    }

    public function destroy(Request $request, Project $project, WorkItemComment $comment): RedirectResponse
    {
        $this->own($request, $project, $comment);
        $access = new WorkItemAccess($request->user(), $project);
        abort_unless(($comment->user_id === $request->user()->id && $access->comment()) || $access->has('comment.moderate'), 403);
        $this->tickets->deleteComment($comment, $request->user());
        Undo::flash(__('trash.deleted_comment'), $project, 'comment', $comment->id);

        return back();
    }

    /** Comment phải thuộc một ticket đang dùng của project trên địa chỉ */
    private function own(Request $request, Project $project, WorkItemComment $comment): void
    {
        $this->authorize('view', $project);
        abort_unless(WorkItem::query()->whereKey($comment->work_item_id)->where('project_id', $project->id)->exists(), 404);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<int>
     */
    private function mentions(array $data): array
    {
        return array_values(array_map(intval(...), $data['mentions'] ?? []));
    }
}
