<?php

namespace App\WorkItems;

use App\Enums\WorkItemStatus;
use App\Models\Project;
use App\Models\TicketStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Bộ trạng thái ticket của một dự án, theo thứ tự cột Kanban.
 * Nhóm của trạng thái quyết định nghiệp vụ: "done" là đã xong (đóng bug, có resolved_at), còn lại là đang mở.
 */
final class Statuses
{
    /** @param  Collection<int, TicketStatus>  $all */
    private function __construct(public readonly Project $project, public readonly Collection $all) {}

    public static function for(Project $project): self
    {
        if (! $project->relationLoaded('ticketStatuses')) {
            $project->load('ticketStatuses');
        }

        // dự án tạo trước khi có bảng này hoặc chèn thẳng vào database
        if ($project->ticketStatuses->isEmpty()) {
            self::seed($project);
            $project->load('ticketStatuses');
        }

        return new self($project, $project->ticketStatuses);
    }

    /** Bộ mặc định cho dự án mới */
    public static function seed(Project $project): void
    {
        DB::transaction(function () use ($project): void {
            foreach (WorkItemStatus::cases() as $s) {
                TicketStatus::query()->firstOrCreate(
                    ['project_id' => $project->id, 'key' => $s->value],
                    ['color' => $s->color(), 'category' => $s->category(), 'position' => $s->position()],
                );
            }
        });
    }

    /** @return list<string> */
    public function keys(): array
    {
        return array_values(array_map(fn (TicketStatus $s): string => $s->key, $this->all->all()));
    }

    /** @return list<string> */
    public function closedKeys(): array
    {
        return array_values(array_map(fn (TicketStatus $s): string => $s->key, $this->all->where('category', 'done')->all()));
    }

    public function get(string $key): ?TicketStatus
    {
        return $this->all->firstWhere('key', $key);
    }

    /**
     * Tên, màu, nhóm để hiện ở màn không nạp cả bộ trạng thái (Tổng quan, thông báo).
     *
     * @return array{name: string, color: string, category: string}|null
     */
    public function info(string $key): ?array
    {
        $s = $this->get($key);

        return $s === null ? null : ['name' => $s->label(), 'color' => $s->color, 'category' => $s->category];
    }

    public function isClosed(string $key): bool
    {
        return $this->get($key)?->category === 'done';
    }

    public function category(string $key): ?string
    {
        return $this->get($key)?->category;
    }

    /** Trạng thái ticket mới: cột đầu tiên của nhóm Chưa làm */
    public function initial(): string
    {
        return $this->first('todo');
    }

    /** Trạng thái khi đóng ticket (retest đạt, bug sửa xong): cột đầu tiên của nhóm Xong */
    public function closed(): string
    {
        return $this->first('done');
    }

    /**
     * Khoá trạng thái từ API, MCP, file nhập: khoá của dự án; khoá mặc định đã bị xoá thì về cột đầu tiên
     * cùng nhóm; tên trạng thái (không phân biệt hoa thường) cũng nhận. Không nhận ra thì null.
     */
    public function resolve(string $value): ?string
    {
        $value = trim($value);

        if ($this->get($value) !== null) {
            return $value;
        }

        $byName = $this->all->first(fn (TicketStatus $s) => mb_strtolower($s->label()) === mb_strtolower($value));

        if ($byName !== null) {
            return $byName->key;
        }

        $default = WorkItemStatus::tryFrom($value);

        return $default ? $this->first($default->category()) : null;
    }

    private function first(string $category): string
    {
        $status = $this->all->firstWhere('category', $category)
            // luôn còn ít nhất một cột Chưa làm và một cột Xong (TicketStatusController), phòng dữ liệu hỏng
            ?? $this->all->first();

        return $status->key ?? WorkItemStatus::Todo->value;
    }

    /**
     * Ticket đã xong / còn mở, theo bộ trạng thái của chính dự án chứa ticket (dùng được khi truy vấn nhiều dự án).
     *
     * @template T of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<T>|QueryBuilder  $query
     */
    public static function whereClosed(Builder|QueryBuilder $query, bool $closed = true, string $table = 'work_items'): void
    {
        $method = $closed ? 'whereExists' : 'whereNotExists';
        $query->{$method}(fn (QueryBuilder $q) => $q->selectRaw('1')->from('ticket_statuses')
            ->whereColumn('ticket_statuses.project_id', "{$table}.project_id")
            ->whereColumn('ticket_statuses.key', "{$table}.status")
            ->where('ticket_statuses.category', 'done'));
    }
}
