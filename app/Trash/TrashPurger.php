<?php

namespace App\Trash;

use App\Models\Attachment;
use App\Models\AutomationRun;
use App\Models\ChangeRequest;
use App\Models\Checklist;
use App\Models\Label;
use App\Models\Milestone;
use App\Models\ModuleNote;
use App\Models\Project;
use App\Models\ProjectDocument;
use App\Models\Requirement;
use App\Models\TestCase;
use App\Models\TestRun;
use App\Models\TestSuite;
use App\Models\User;
use App\Models\WorkItem;
use App\Models\WorkItemComment;
use App\Support\SecureUpload;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Xoá vĩnh viễn (docs/PLAN.md mục 9.3): bỏ nội dung và lịch sử phiên bản, chỉ giữ ID để không cấp lại; comment, file, nhãn không
 * có mã nên xoá hẳn. Lệnh trash:purge dùng cho mục quá 30 ngày, trang Thùng rác dùng khi người bấm xoá trước hạn.
 */
class TrashPurger
{
    /** Loại có mã: còn lại một dòng chỉ có ID */
    public const MODELS = [
        'requirement' => Requirement::class, 'test_case' => TestCase::class, 'module_note' => ModuleNote::class, 'project_document' => ProjectDocument::class,
        'test_run' => TestRun::class, 'automation_run' => AutomationRun::class, 'work_item' => WorkItem::class, 'milestone' => Milestone::class,
        'test_suite' => TestSuite::class, 'checklist' => Checklist::class, 'change_request' => ChangeRequest::class,
    ];

    public const EXTRA = ['comment', 'attachment', 'label'];

    /** Mục xoá trước thời điểm này; ghi nhật ký từng mục có mã */
    public function olderThan(CarbonInterface $before): int
    {
        return $this->sweep(fn (Builder $q) => $q->where('deleted_at', '<=', $before), null, null);
    }

    /** Dọn sạch thùng rác của một dự án */
    public function project(Project $project, User $by): int
    {
        return $this->sweep(fn (Builder $q) => $q, $project, $by);
    }

    /** Một mục trong thùng rác của dự án; false khi mục không còn ở đó (vừa phục hồi, vừa xoá) */
    public function one(Project $project, string $type, int $id, User $by): bool
    {
        return $this->sweep(fn (Builder $q) => $q->whereKey($id), $project, $by, $type) > 0;
    }

    /**
     * @param  callable(Builder<*>): mixed  $filter
     */
    private function sweep(callable $filter, ?Project $project, ?User $by, ?string $only = null): int
    {
        $total = 0;

        foreach (self::MODELS as $type => $model) {
            if ($only !== null && $only !== $type) {
                continue;
            }

            $query = $model::query()->inTrash()->when($project, fn ($q) => $q->where('project_id', $project->id));
            $filter($query);
            $query->chunkById(200, function ($items) use (&$total, $by): void {
                foreach ($items as $item) {
                    $total += $this->purge($item, $by);
                }
            });
        }

        foreach (self::EXTRA as $type) {
            if ($only !== null && $only !== $type) {
                continue;
            }

            $query = $this->extra($type, $project);
            $filter($query);
            $query->chunkById(200, function ($items) use (&$total, $type, $project, $by): void {
                foreach ($items as $item) {
                    $this->deleteExtra($item);
                    $total++;

                    // lệnh dọn hằng ngày không ghi từng comment, file; người bấm xoá thì phải biết ai đã xoá
                    if ($by !== null && $project !== null) {
                        activity('trash')->causedBy($by)->performedOn($project)->event('purged')->withProperties(['type' => $type, 'id' => $item->getKey()])->log('purged');
                    }
                }
            });
        }

        return $total;
    }

    /** Trả về số mục đã xoá: ticket kèm cả Subtask đã vào thùng rác cùng nó */
    private function purge(Requirement|TestCase|WorkItem|ModuleNote|ProjectDocument|TestRun|AutomationRun|Milestone|TestSuite|Checklist|ChangeRequest $item, ?User $by): int
    {
        // đọc lại: người khác vừa phục hồi, hoặc Subtask vừa đi theo ticket cha
        $item = $item::query()->inTrash()->find($item->id);

        if ($item === null) {
            return 0;
        }

        $count = 1;

        if ($item instanceof WorkItem) {
            foreach (WorkItem::query()->inTrash()->where('deleted_with_id', $item->id)->get() as $subtask) {
                $count += $this->purge($subtask, $by);
            }
        }

        $id = match (true) {
            $item instanceof TestCase => $item->tc_id,
            $item instanceof Requirement => $item->req_id,
            $item instanceof ModuleNote => $item->code,
            $item instanceof ProjectDocument => $item->path,
            default => $item->key(),
        };
        $item->purge();
        activity('trash')->causedBy($by)->performedOn($item)->event('purged')->withProperties(['id' => $id])->log('purged');

        return $count;
    }

    /** @return Builder<WorkItemComment>|Builder<Attachment>|Builder<Label> */
    private function extra(string $type, ?Project $project): Builder
    {
        return match ($type) {
            'comment' => WorkItemComment::onlyTrashed()->when($project, fn ($q) => $q->whereHas('workItem', fn ($w) => $w->withTrashed()->where('project_id', $project->id))),
            'attachment' => Attachment::onlyTrashed()->when($project, fn ($q) => $q->where('project_id', $project->id)),
            default => Label::onlyTrashed()->when($project, fn ($q) => $q->where('project_id', $project->id)),
        };
    }

    /** Xoá hẳn, cả file trên đĩa. Đính kèm của comment đi theo comment. */
    private function deleteExtra(WorkItemComment|Attachment|Label $item): void
    {
        $files = match (true) {
            $item instanceof Attachment => [$item],
            $item instanceof WorkItemComment => Attachment::withTrashed()->where('attachable_type', $item->getMorphClass())->where('attachable_id', $item->id)->get(),
            default => [],
        };

        foreach ($files as $file) {
            SecureUpload::delete($file->path);
            $file->forceDelete();
        }

        if (! $item instanceof Attachment) {
            $item->forceDelete();
        }
    }
}
