<?php

namespace App\WorkItems;

use App\Enums\WorkItemType;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkItem;

/**
 * Ai làm được gì với ticket (docs/PLAN.md mục 9.1). Mỗi quyền chỉ hỏi cơ sở dữ liệu một lần, vì Kanban phải hỏi cho
 * hàng trăm thẻ. "Của mình" là ticket mình tạo hoặc được giao.
 */
final class WorkItemAccess
{
    /** @var array<string, bool> */
    private array $known = [];

    private ?bool $member = null;

    public function __construct(public readonly User $user, public readonly Project $project) {}

    public function has(string $permission): bool
    {
        return $this->known[$permission] ??= $this->user->canInProject($this->project, $permission);
    }

    /** Tạo Bug ở luôn cột nhóm Xong cũng là đóng bug, cần thêm quyền đóng */
    public function create(WorkItemType $type, ?string $status = null): bool
    {
        return $this->has($type->createPermission()) && ! $this->closesBug($type, $status);
    }

    /** Đưa Bug vào cột nhóm Xong mà không có quyền đóng bug */
    public function closesBug(WorkItemType $type, ?string $status): bool
    {
        if ($type !== WorkItemType::Bug || $status === null || $this->has('bug.close')) {
            return false;
        }

        $statuses = Statuses::for($this->project);

        return $statuses->isClosed($statuses->resolve($status) ?? $status);
    }

    /** @return list<string> khoá loại */
    public function creatable(): array
    {
        $own = array_values(array_map(fn (WorkItemType $t) => $t->value, array_filter(WorkItemType::cases(), fn (WorkItemType $t) => $this->create($t))));

        // loại dự án tự thêm chạy như Task
        return $this->create(WorkItemType::Task) ? [...$own, ...TicketTypes::for($this->project)->keys()] : $own;
    }

    /** Sửa nội dung, giao lại, gắn nhãn, liên kết */
    public function edit(WorkItem $item): bool
    {
        return match ($item->type) {
            WorkItemType::Epic, WorkItemType::Story => $this->has('epic_story.edit'),
            WorkItemType::Bug => $this->has('bug.edit'),
            default => $this->has('task.edit_any') || ($this->owns($item) && $this->has('task.create')),
        };
    }

    /** Đổi trạng thái, kéo Kanban. Đưa Bug vào cột nhóm Xong là đóng bug, cần quyền riêng. */
    public function transition(WorkItem $item, ?string $to = null): bool
    {
        // bug đã đóng thì chuyển giữa hai cột nhóm Xong không phải là đóng bug
        if (! $item->isClosed() && $this->closesBug($item->type, $to)) {
            return false;
        }

        return $this->owns($item) || $this->has('work_item.transition_any') || $this->edit($item);
    }

    public function delete(WorkItem $item): bool
    {
        return match ($item->type) {
            WorkItemType::Epic, WorkItemType::Story => $this->has('epic_story.delete') || ($this->owns($item) && $this->has('epic_story.edit')),
            WorkItemType::Bug => $this->has('bug.delete') && ($this->owns($item) || $this->has('task.delete_any')),
            default => $this->has('task.delete_any') || ($this->owns($item) && $this->has('task.create')),
        };
    }

    public function comment(): bool
    {
        return $this->has('comment.create');
    }

    public function owns(WorkItem $item): bool
    {
        return ($item->created_by === $this->user->id || $item->assignee_id === $this->user->id) && $this->participates();
    }

    /** Thành viên dự án. Người chỉ xem mọi dự án thì không: không theo dõi ticket, ticket từng được giao cũng chỉ xem */
    public function participates(): bool
    {
        return $this->member ??= $this->user->is_admin || $this->user->isMemberOf($this->project);
    }
}
