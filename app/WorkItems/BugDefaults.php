<?php

namespace App\WorkItems;

use App\Enums\Priority;
use App\Enums\WorkItemType;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkItem;

/**
 * Người nhận và priority của bug mới khi người mở (người, AI, đồng bộ issue) không ghi rõ. Project Manager đặt ở trang
 * Tổng quan của dự án: mỗi module một người nhận; module chưa đặt thì để trống hoặc hệ thống tự chọn.
 */
final class BugDefaults
{
    /** Tự chọn: chỉ tính bug mở trong chừng này ngày, để người đã chuyển việc không nhận mãi */
    public const AUTO_DAYS = 180;

    /** @var array<int, int>|null id module => id người nhận */
    private ?array $assignees = null;

    public function __construct(private readonly Project $project) {}

    /** Module này giao cho ai; người đã rời dự án hay bị khoá thì coi như chưa đặt */
    public function assignee(?int $moduleId): ?int
    {
        return $moduleId === null ? null : ($this->assignees()[$moduleId] ?? null);
    }

    /** Priority dự án đặt sẵn, không thì theo test case tìm ra bug */
    public function priority(?Priority $case = null): ?string
    {
        return $this->project->bug_priority ?? $case?->value;
    }

    /** @return array<int, int> */
    public function assignees(): array
    {
        if ($this->assignees !== null) {
            return $this->assignees;
        }

        $members = Mentions::members($this->project)->map(fn (User $u): int => $u->id)->flip();
        $chosen = $this->project->modules()->reorder()->whereNotNull('bug_assignee_id')->pluck('bug_assignee_id', 'id')
            ->map(fn ($id): int => (int) $id)->filter(fn (int $id) => $members->has($id))->all();

        return $this->assignees = $chosen + ($this->project->bug_auto_assign ? $this->busiest($members->keys()->all()) : []);
    }

    /**
     * Người được giao nhiều bug của module nhất; bằng nhau thì người nhận bug gần đây hơn.
     *
     * @param  array<int, int>  $members
     * @return array<int, int>
     */
    public function busiest(array $members): array
    {
        return WorkItem::query()->toBase()->where('project_id', $this->project->id)->where('type', WorkItemType::Bug->value)->whereNull('deleted_at')
            ->whereNotNull('module_id')->whereIn('assignee_id', $members)->where('created_at', '>=', now()->subDays(self::AUTO_DAYS))
            ->selectRaw('module_id, assignee_id, count(*) as bugs, max(number) as latest')->groupBy('module_id', 'assignee_id')
            ->orderByDesc('bugs')->orderByDesc('latest')->get()
            ->unique('module_id')->mapWithKeys(fn (object $row) => [(int) $row->module_id => (int) $row->assignee_id])->all();
    }
}
