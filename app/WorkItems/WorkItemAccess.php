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

    public function __construct(public readonly User $user, public readonly Project $project) {}

    public function has(string $permission): bool
    {
        return $this->known[$permission] ??= $this->user->canInProject($this->project, $permission);
    }

    public function create(WorkItemType $type): bool
    {
        return $this->has($type->createPermission());
    }

    /** @return list<string> */
    public function creatable(): array
    {
        return array_values(array_map(fn (WorkItemType $t) => $t->value, array_filter(WorkItemType::cases(), $this->create(...))));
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
        if ($item->type === WorkItemType::Bug && $to !== null && $item->statuses()->isClosed($item->statuses()->resolve($to) ?? $to) && ! $this->has('bug.close')) {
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
        return $item->created_by === $this->user->id || $item->assignee_id === $this->user->id;
    }
}
