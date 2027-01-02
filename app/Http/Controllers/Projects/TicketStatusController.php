<?php

namespace App\Http\Controllers\Projects;

use App\Enums\WorkItemStatus;
use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\SavedFilter;
use App\Models\TicketStatus;
use App\WorkItems\Statuses;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Cột Kanban / trạng thái ticket của dự án (người dùng yêu cầu 22-12-2026): thêm, đổi tên, màu, nhóm, thứ tự, xoá.
 * Người có quyền quản lý module (như nhãn). Luôn còn ít nhất một cột nhóm Chưa làm và một cột nhóm Xong.
 */
class TicketStatusController extends Controller
{
    private const MAX = 20;

    public function store(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('manageModules', $project);
        $statuses = Statuses::for($project);
        abort_if($statuses->all->count() >= self::MAX, 422, __('tickets.status_error.max', ['max' => self::MAX]));
        $data = $this->validated($request, $statuses);

        $status = TicketStatus::create([
            ...$data, 'project_id' => $project->id, 'key' => $this->newKey($statuses, $data['name']),
            'position' => (int) $statuses->all->max('position') + 1,
        ]);
        $this->log($request, $project, 'status_created', ['status' => $status->label()]);

        return back();
    }

    public function update(Request $request, Project $project, TicketStatus $status): RedirectResponse
    {
        $this->authorize('manageModules', $project);
        abort_unless($status->project_id === $project->id, 404);
        $statuses = Statuses::for($project);
        $data = $this->validated($request, $statuses, $status);
        $old = $status->label();

        if ($data['category'] !== $status->category) {
            $this->keepRequired($statuses, $status, $data['category']);
        }

        DB::transaction(function () use ($project, $status, $data): void {
            $wasClosed = $status->category === 'done';
            // tên trùng tên mặc định theo ngôn ngữ thì để trống, đổi ngôn ngữ vẫn đúng
            $default = WorkItemStatus::tryFrom($status->key) && $data['name'] === __("tickets.status.{$status->key}");
            $status->update([...$data, 'name' => $default ? null : $data['name']]);
            $ids = DB::table('work_items')->where('project_id', $project->id)->where('status', $status->key)->pluck('id')->all();
            $this->settle($project, $ids, $wasClosed, $status->category === 'done');
        });
        $this->log($request, $project, 'status_updated', ['status' => $status->label()], ['status' => $old]);

        return back();
    }

    /** Kéo đổi thứ tự cột: gửi đủ id theo thứ tự mới */
    public function order(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('manageModules', $project);
        $ids = Statuses::for($project)->all->pluck('id')->map(fn ($id): int => (int) $id)->sort()->values()->all();
        $order = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer']])['ids'];
        $sorted = array_map('intval', $order);
        sort($sorted);
        abort_unless($sorted === $ids, 422);

        DB::transaction(function () use ($order): void {
            foreach (array_values($order) as $position => $id) {
                TicketStatus::query()->whereKey($id)->update(['position' => $position]);
            }
        });

        return back();
    }

    /** Xoá cột. Còn ticket (kể cả trong thùng rác) thì phải chọn cột nhận chúng. */
    public function destroy(Request $request, Project $project, TicketStatus $status): RedirectResponse
    {
        $this->authorize('manageModules', $project);
        abort_unless($status->project_id === $project->id, 404);
        $statuses = Statuses::for($project);
        $this->keepRequired($statuses, $status, null);
        $count = DB::table('work_items')->where('project_id', $project->id)->where('status', $status->key)->count();
        $target = null;

        if ($count > 0) {
            $key = $request->validate([
                'move_to' => ['required', 'string', Rule::in(array_values(array_diff($statuses->keys(), [$status->key])))],
            ], [], ['move_to' => __('tickets.status_move_to')])['move_to'];
            $target = $statuses->get($key);
        }

        DB::transaction(function () use ($project, $status, $target): void {
            if ($target !== null) {
                $moving = DB::table('work_items')->where('project_id', $project->id)->where('status', $status->key)->pluck('id')->all();
                DB::table('work_items')->where('project_id', $project->id)->where('status', $status->key)->update(['status' => $target->key]);
                $this->settle($project, $moving, $status->category === 'done', $target->category === 'done');
            }

            // bộ lọc đã lưu theo cột này: theo ticket sang cột mới, không có ticket nào thì bỏ điều kiện
            SavedFilter::query()->where('project_id', $project->id)->get()->filter(fn (SavedFilter $f) => ($f->filters['status'] ?? null) === $status->key)
                ->each(function (SavedFilter $f) use ($target): void {
                    $left = [...array_diff_key($f->filters, ['status' => 1]), ...($target === null ? [] : ['status' => $target->key])];
                    $left === [] ? $f->delete() : $f->update(['filters' => $left]);
                });
            $status->delete();
        });
        $this->log($request, $project, 'status_deleted', ['status' => $target?->label(), 'tickets' => $count], ['status' => $status->label()]);

        return back();
    }

    /** @return array{name: string, color: string, category: string} */
    private function validated(Request $request, Statuses $statuses, ?TicketStatus $status = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'color' => ['required', 'string', 'regex:/^('.implode('|', WorkItemStatus::COLORS).'|#[0-9A-Fa-f]{6})$/D'],
            'category' => ['required', Rule::in(WorkItemStatus::CATEGORIES)],
        ], [], ['name' => __('tickets.status_name'), 'color' => __('tickets.label_color'), 'category' => __('tickets.status_category')]);
        $data['name'] = trim((string) $data['name']);

        $taken = $statuses->all->first(fn (TicketStatus $s) => $s->id !== $status?->id && mb_strtolower($s->label()) === mb_strtolower($data['name']));

        if ($taken !== null) {
            throw ValidationException::withMessages(['name' => __('tickets.status_error.taken', ['name' => $taken->label()])]);
        }

        $color = (string) $data['color'];

        return ['name' => $data['name'], 'color' => str_starts_with($color, '#') ? strtoupper($color) : $color, 'category' => (string) $data['category']];
    }

    /** Không để dự án mất hết cột Chưa làm (ticket mới vào đâu) hay cột Xong (đóng ticket ở đâu) */
    private function keepRequired(Statuses $statuses, TicketStatus $status, ?string $newCategory): void
    {
        if ($status->category === 'doing' || $statuses->all->where('category', $status->category)->count() > 1) {
            return;
        }

        if ($newCategory === null || $newCategory !== $status->category) {
            throw ValidationException::withMessages([$newCategory === null ? 'status' : 'category' => __("tickets.status_error.last_{$status->category}")]);
        }
    }

    /**
     * Ticket chuyển sang / ra khỏi nhóm Xong cùng lúc (xoá cột, đổi nhóm): ngày xong theo nhóm mới; bug mở lại thì bỏ kết luận cũ,
     * như khi mở lại từng bug (WorkItemService::update).
     *
     * @param  array<int, mixed>  $ids
     */
    private function settle(Project $project, array $ids, bool $wasClosed, bool $closed): void
    {
        if ($wasClosed === $closed) {
            return;
        }

        foreach (array_chunk($ids, 1000) as $part) {
            DB::table('work_items')->where('project_id', $project->id)->whereIn('id', $part)
                ->when($closed, fn ($q) => $q->whereNull('resolved_at'))
                ->update(['resolved_at' => $closed ? now() : null]);
            $closed || DB::table('bug_details')->whereIn('work_item_id', $part)->update(['resolution' => null]);
        }
    }

    /** Khoá đọc được cho API: "Chờ deploy" → cho_deploy; trùng thì thêm số */
    private function newKey(Statuses $statuses, string $name): string
    {
        $base = Str::limit(Str::slug(Str::ascii($name), '_'), 16, '') ?: 'status';
        $key = $base;

        for ($n = 2; $statuses->get($key) !== null || DB::table('work_items')->where('project_id', $statuses->project->id)->where('status', $key)->exists(); $n++) {
            $key = "{$base}_{$n}";
        }

        return $key;
    }

    /**
     * @param  array<string, string|int|null>  $new
     * @param  array<string, string>  $old
     */
    private function log(Request $request, Project $project, string $event, array $new, array $old = []): void
    {
        activity('project')->causedBy($request->user())->performedOn($project)->event($event)
            ->withChanges(array_filter(['attributes' => $new, 'old' => $old]))->log($event);
    }
}
