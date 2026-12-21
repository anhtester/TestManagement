<?php

namespace App\WorkItems;

use App\Enums\WorkItemStatus;
use App\Enums\WorkItemType;
use App\Models\Label;
use App\Models\Project;
use App\Models\TestCase;
use App\Models\User;
use App\Models\WorkItem;
use App\Models\WorkItemComment;
use App\Models\WorkItemLink;
use App\Notifications\WorkItemNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Tạo, sửa, di chuyển, comment ticket: một chỗ cho cả web, REST API và MCP, để luật phân cấp, thông báo và audit log
 * luôn giống nhau. Quyền kiểm ở nơi gọi, bằng WorkItemAccess.
 */
class WorkItemService
{
    /** Trường sửa được; labels là danh sách id nhãn */
    public const FIELDS = ['title', 'description', 'status', 'priority', 'parent_id', 'module_id', 'assignee_id', 'due_date', 'labels'];

    /**
     * Cấp số ticket, có khoá dòng: hai người tạo cùng lúc không trùng số. Số chỉ tăng, không cấp lại.
     * Phải gọi trong transaction.
     */
    public static function nextNumber(int $projectId): int
    {
        $number = (int) DB::table('projects')->where('id', $projectId)->lockForUpdate()->value('next_work_item_number');
        DB::table('projects')->where('id', $projectId)->update(['next_work_item_number' => $number + 1]);

        return $number;
    }

    /**
     * @param  array<string, mixed>  $data  type và các trường trong FIELDS
     * @param  list<int>  $mentions  người chọn trong ô gợi ý
     * @param  array<string, mixed>  $origin  source, ingest_batch_id
     */
    public function create(Project $project, User $user, array $data, array $mentions = [], array $origin = ['source' => 'web']): WorkItem
    {
        return DB::transaction(function () use ($project, $user, $data, $mentions, $origin): WorkItem {
            $type = WorkItemType::from($data['type']);
            $parent = $this->checkParent($project, $type, $data['parent_id'] ?? null);
            $this->checkReferences($project, $data);

            $number = self::nextNumber($project->id);
            $status = WorkItemStatus::from($data['status'] ?? 'todo');
            $item = new WorkItem([
                ...array_intersect_key($data, array_flip(['title', 'description', 'priority', 'assignee_id', 'due_date'])),
                ...$origin,
                'project_id' => $project->id, 'number' => $number, 'type' => $type, 'status' => $status,
                'parent_id' => $parent?->id, 'module_id' => $data['module_id'] ?? $parent?->module_id,
                'reporter_id' => $user->id, 'sort_order' => $number * WorkItem::SORT_STEP,
            ]);
            $item->forceFill(['created_by' => $user->id, 'resolved_at' => $status === WorkItemStatus::Done ? now() : null])->save();
            $item->setRelation('project', $project);

            if (($data['labels'] ?? []) !== []) {
                $item->labels()->sync($data['labels']);
            }

            $this->watch($item, [$user->id, $item->assignee_id]);
            $this->notify($item, $user, [
                'mentioned' => Mentions::find($project, $item->description, $mentions),
                'assigned' => [$item->assignee_id],
            ]);

            return $item;
        });
    }

    /**
     * @param  array<string, mixed>  $data  chỉ các trường cần sửa
     * @param  list<int>  $mentions
     * @return list<string> các trường thật sự đổi
     */
    public function update(WorkItem $item, User $user, array $data, array $mentions = []): array
    {
        return DB::transaction(function () use ($item, $user, $data, $mentions): array {
            $data = array_intersect_key($data, array_flip(self::FIELDS));
            $before = $this->snapshot($item);
            $mentionedBefore = Mentions::find($item->project, $item->description);

            if (array_key_exists('parent_id', $data)) {
                $data['parent_id'] = $this->checkParent($item->project, $item->type, $data['parent_id'], $item)?->id;
            }

            $this->checkReferences($item->project, $data);
            $item->fill(array_diff_key($data, ['labels' => true]));

            if ($item->isDirty('status')) {
                $item->resolved_at = $item->status === WorkItemStatus::Done ? now() : null;
            }

            if ($item->isDirty()) {
                $item->updated_by = $user->id;
                $item->save();
            }

            if (array_key_exists('labels', $data)) {
                $this->setLabels($item, $user, $data['labels'] ?? []);
            }

            $changed = array_values(array_filter(self::FIELDS, fn (string $field) => $this->snapshot($item)[$field] !== $before[$field]));

            if (in_array('assignee_id', $changed, true)) {
                $this->watch($item, [$item->assignee_id]);
            }

            $this->notify($item, $user, [
                'mentioned' => in_array('description', $changed, true)
                    ? array_diff(Mentions::find($item->project, $item->description, $mentions), $mentionedBefore) : [],
                'assigned' => in_array('assignee_id', $changed, true) ? [$item->assignee_id] : [],
                'status' => in_array('status', $changed, true) ? $this->watcherIds($item) : [],
            ]);

            return $changed;
        });
    }

    /**
     * Kéo thả: đổi trạng thái (nếu có) và đặt ticket vào giữa hai ticket đang thấy trên màn hình.
     */
    public function move(WorkItem $item, User $user, WorkItemStatus $status, ?int $aboveId, ?int $belowId): void
    {
        DB::transaction(function () use ($item, $user, $status, $aboveId, $belowId): void {
            // hai người kéo cùng lúc: lần lượt từng người
            DB::table('projects')->where('id', $item->project_id)->lockForUpdate()->value('id');

            if ($aboveId !== null || $belowId !== null) {
                $order = $this->orderBetween($item, $aboveId, $belowId);

                if ($order === null) {
                    $this->renumber($item->project_id);
                    $order = $this->orderBetween($item, $aboveId, $belowId) ?? $item->sort_order;
                }

                // đổi thứ tự không phải là sửa nội dung: không vào audit log, không đổi "Cập nhật lúc"
                DB::table('work_items')->where('id', $item->id)->update(['sort_order' => $order]);
                $item->setRawAttributes([...$item->getAttributes(), 'sort_order' => $order], true);
            }

            $this->update($item, $user, ['status' => $status]);
        });
    }

    /** @param  list<int>  $mentions */
    public function comment(WorkItem $item, User $user, ?string $body, array $mentions = [], string $source = 'web', ?string $agent = null, ?int $batchId = null): WorkItemComment
    {
        return DB::transaction(function () use ($item, $user, $body, $mentions, $source, $agent, $batchId): WorkItemComment {
            $comment = WorkItemComment::create([
                'work_item_id' => $item->id, 'user_id' => $user->id, 'body' => $body,
                'source' => $source, 'agent' => $agent, 'ingest_batch_id' => $batchId,
            ]);
            $mentioned = Mentions::find($item->project, $body, $mentions);
            $others = $this->watcherIds($item);

            $this->log($item, $user, 'comment_added', ['comment' => $body]);
            $this->watch($item, [$user->id, ...$mentioned]);
            $this->notify($item, $user, ['mentioned' => $mentioned, 'commented' => $others], $comment->id);

            return $comment;
        });
    }

    /** @param  list<int>  $mentions */
    public function editComment(WorkItemComment $comment, User $user, string $body, array $mentions = []): void
    {
        if ($comment->body === $body) {
            return;
        }

        DB::transaction(function () use ($comment, $user, $body, $mentions): void {
            $item = $comment->workItem;
            $old = $comment->body;
            $comment->update(['body' => $body, 'edited_at' => now()]);
            $mentioned = array_values(array_diff(Mentions::find($item->project, $body, $mentions), Mentions::find($item->project, $old)));

            $this->log($item, $user, 'comment_updated', ['comment' => $body], ['comment' => $old]);
            $this->watch($item, $mentioned);
            $this->notify($item, $user, ['mentioned' => $mentioned], $comment->id);
        });
    }

    public function deleteComment(WorkItemComment $comment, User $user): void
    {
        DB::transaction(function () use ($comment, $user): void {
            $this->log($comment->workItem, $user, 'comment_deleted', [], ['comment' => $comment->body]);
            $comment->update(['deleted_by' => $user->id]);
            $comment->delete();
        });
    }

    /** Liên kết có chiều: "$item blocks $target". Đã có thì thôi; relates không phân biệt chiều. */
    public function link(WorkItem $item, WorkItem $target, string $type, User $user): void
    {
        if ($item->id === $target->id) {
            throw ValidationException::withMessages(['target' => __('tickets.error.link_self')]);
        }

        $exists = WorkItemLink::query()->where('type', $type)->where(fn ($q) => $q
            ->where(fn ($w) => $w->where('source_id', $item->id)->where('target_id', $target->id))
            // ngược chiều: A chặn B rồi thì B không chặn được A
            ->orWhere(fn ($w) => $w->where('source_id', $target->id)->where('target_id', $item->id)))->exists();

        if ($exists) {
            throw ValidationException::withMessages(['target' => __('tickets.error.link_exists', ['key' => $target->key()])]);
        }

        DB::transaction(function () use ($item, $target, $type, $user): void {
            WorkItemLink::create(['source_id' => $item->id, 'target_id' => $target->id, 'type' => $type, 'created_by' => $user->id, 'created_at' => now()]);
            $this->log($item, $user, 'link_added', [$type => $target->key()]);
            $this->log($target, $user, 'link_added', [self::inverse($type) => $item->key()]);
        });
    }

    public function unlink(WorkItemLink $link, User $user): void
    {
        DB::transaction(function () use ($link, $user): void {
            $source = WorkItem::withTrashed()->findOrFail($link->source_id);
            $target = WorkItem::withTrashed()->findOrFail($link->target_id);
            $link->delete();
            $this->log($source, $user, 'link_removed', [], [$link->type => $target->key()]);
            $this->log($target, $user, 'link_removed', [], [self::inverse($link->type) => $source->key()]);
        });
    }

    /** Tên của liên kết khi nhìn từ phía bên kia */
    public static function inverse(string $type): string
    {
        return ['blocks' => 'blocked_by', 'duplicates' => 'duplicated_by'][$type] ?? $type;
    }

    /** Gắn hoặc gỡ test case chưa có requirement */
    public function testCase(WorkItem $item, TestCase $case, bool $attach, User $user): void
    {
        $changes = $attach ? $item->testCases()->syncWithoutDetaching([$case->id])['attached'] : $item->testCases()->detach($case->id);

        if ($changes !== [] && $changes !== 0) {
            $values = ['tc_id' => $case->tc_id];
            $this->log($item, $user, $attach ? 'test_case_attached' : 'test_case_detached', $attach ? $values : [], $attach ? [] : $values);
        }
    }

    /**
     * Giá trị hiện tại của các trường sửa được, để so trước / sau và hoàn tác lô.
     *
     * @return array<string, mixed>
     */
    public function snapshot(WorkItem $item): array
    {
        return [
            'title' => $item->title, 'description' => $item->description,
            'status' => $item->status->value, 'priority' => $item->priority?->value,
            'parent_id' => $item->parent_id, 'module_id' => $item->module_id, 'assignee_id' => $item->assignee_id,
            'due_date' => $item->due_date?->format('Y-m-d'),
            'labels' => $item->labels()->pluck('labels.id')->map(fn ($id): int => (int) $id)->sort()->values()->all(),
        ];
    }

    /**
     * Ghi vào lịch sử của ticket những việc không phải sửa trường: comment, liên kết, đính kèm.
     *
     * @param  array<string, mixed>  $new
     * @param  array<string, mixed>  $old
     */
    public function log(WorkItem $item, User $user, string $event, array $new, array $old = []): void
    {
        activity('work_item')->causedBy($user)->performedOn($item)->event($event)
            ->withChanges(array_filter(['attributes' => $new + array_fill_keys(array_keys($old), null), 'old' => $old]))->log($event);
    }

    /** @param  array<int, int|null>  $userIds */
    public function watch(WorkItem $item, array $userIds): void
    {
        $item->watchers()->syncWithoutDetaching(array_unique(array_filter($userIds)));
    }

    private function checkParent(Project $project, WorkItemType $type, mixed $parentId, ?WorkItem $item = null): ?WorkItem
    {
        $fail = fn (string $key, array $with = []) => throw ValidationException::withMessages(['parent_id' => __("tickets.error.{$key}", $with)]);

        if ($parentId === null) {
            return $type === WorkItemType::Subtask ? $fail('subtask_parent') : null;
        }

        $parent = WorkItem::query()->where('project_id', $project->id)->find((int) $parentId);

        if ($parent === null) {
            return $fail('parent_missing');
        }

        if ($parent->id === $item?->id || ! in_array($parent->type, $type->parents(), true)) {
            return $fail('parent_type', ['child' => __('tickets.type.'.$type->value), 'parent' => __('tickets.type.'.$parent->type->value)]);
        }

        return $parent;
    }

    /** @param  array<string, mixed>  $data */
    private function checkReferences(Project $project, array $data): void
    {
        $errors = [];

        if (($data['assignee_id'] ?? null) !== null && ! Mentions::members($project)->contains('id', (int) $data['assignee_id'])) {
            $errors['assignee_id'] = __('tickets.error.assignee');
        }

        if (($data['module_id'] ?? null) !== null && ! $project->modules()->whereKey($data['module_id'])->exists()) {
            $errors['module_id'] = __('tickets.error.module');
        }

        $labels = array_unique($data['labels'] ?? []);

        if ($labels !== [] && Label::query()->where('project_id', $project->id)->whereKey($labels)->count() !== count($labels)) {
            $errors['labels'] = __('tickets.error.label');
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** @param  list<int>  $ids */
    private function setLabels(WorkItem $item, User $user, array $ids): void
    {
        $names = fn () => $item->labels()->pluck('labels.name')->all();
        $old = $names();
        $result = $item->labels()->sync($ids);

        if ($result['attached'] !== [] || $result['detached'] !== []) {
            $this->log($item, $user, 'updated', ['labels' => $names()], ['labels' => $old]);
        }
    }

    /** Số nằm giữa hai ticket; null khi hết chỗ. Chỉ biết một phía thì lấy ticket kề bên trong cả project. */
    private function orderBetween(WorkItem $item, ?int $aboveId, ?int $belowId): ?int
    {
        $orders = DB::table('work_items')->where('project_id', $item->project_id)->where('id', '!=', $item->id);
        $orderOf = fn (?int $id): ?int => $id === null ? null : (($o = (clone $orders)->where('id', $id)->value('sort_order')) === null ? null : (int) $o);
        $above = $orderOf($aboveId);
        $below = $orderOf($belowId);

        if ($above === null && $below === null) {
            return $item->sort_order; // ticket kề bên vừa bị xoá hẳn: giữ chỗ cũ
        }

        if ($below === null) {
            $next = (clone $orders)->where('sort_order', '>', $above)->min('sort_order');

            return $next === null ? $above + WorkItem::SORT_STEP : self::middle((int) $above, (int) $next);
        }

        return self::middle($above ?? (int) (clone $orders)->where('sort_order', '<', $below)->max('sort_order'), $below);
    }

    private static function middle(int $low, int $high): ?int
    {
        return $high - $low < 2 ? null : $low + intdiv($high - $low, 2);
    }

    private function renumber(int $projectId): void
    {
        $ids = DB::table('work_items')->where('project_id', $projectId)->orderBy('sort_order')->orderBy('number')->pluck('id');

        foreach ($ids as $i => $id) {
            DB::table('work_items')->where('id', $id)->update(['sort_order' => ($i + 1) * WorkItem::SORT_STEP]);
        }
    }

    /** @return list<int> */
    private function watcherIds(WorkItem $item): array
    {
        return array_values($item->watchers()->pluck('users.id')->map(fn ($id): int => (int) $id)->all());
    }

    /**
     * Mỗi người nhận nhiều nhất một thông báo cho một thao tác, loại đứng trước được ưu tiên. Không báo cho chính người làm,
     * cũng không báo cho người đã rời project.
     *
     * @param  array<'assigned'|'mentioned'|'commented'|'status', array<int, int|null>>  $recipients
     */
    private function notify(WorkItem $item, User $actor, array $recipients, ?int $commentId = null): void
    {
        $kinds = [];

        foreach ($recipients as $kind => $ids) {
            foreach (array_filter($ids) as $id) {
                $kinds[$id] ??= $kind;
            }
        }

        unset($kinds[$actor->id]);

        if ($kinds === []) {
            return;
        }

        foreach (User::query()->whereKey(array_keys($kinds))->whereNull('disabled_at')->get() as $user) {
            if ($user->is_admin || $user->isMemberOf($item->project_id)) {
                $user->notify(new WorkItemNotification($item, $actor, $kinds[$user->id], $commentId));
            }
        }
    }
}
