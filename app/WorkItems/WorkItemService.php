<?php

namespace App\WorkItems;

use App\Enums\Resolution;
use App\Enums\RetestResult;
use App\Enums\WorkItemStatus;
use App\Enums\WorkItemType;
use App\Models\BugDetail;
use App\Models\BugRetest;
use App\Models\IssueLink;
use App\Models\Label;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\TestCase;
use App\Models\TestResult;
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
    public const FIELDS = ['custom_type', 'title', 'description', 'status', 'priority', 'parent_id', 'module_id', 'milestone_id', 'assignee_id', 'due_date', 'labels'];

    /** Trường thêm của ticket Bug, lưu ở bug_details. test_run_id suy ra từ test_result_id nên không gửi riêng. */
    public const BUG_FIELDS = ['severity', 'resolution', 'test_case_id', 'test_result_id', 'platform', 'environment', 'build', 'steps', 'expected', 'actual', 'found_on'];

    /** Trường dài: nhật ký chỉ ghi là đã đổi */
    private const BUG_LONG = ['steps', 'expected', 'actual'];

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
     * @param  array<string, mixed>  $data  type và các trường trong FIELDS, BUG_FIELDS
     * @param  list<int>  $mentions  người chọn trong ô gợi ý
     * @param  array<string, mixed>  $origin  source, ingest_batch_id
     */
    public function create(Project $project, User $user, array $data, array $mentions = [], array $origin = ['source' => 'web']): WorkItem
    {
        return DB::transaction(function () use ($project, $user, $data, $mentions, $origin): WorkItem {
            $types = TicketTypes::for($project);
            $type = $types->base($data['type']) ?? throw ValidationException::withMessages(['type' => __('tickets.error.type')]);
            $parent = $this->checkParent($project, $type, $data['parent_id'] ?? null);
            $this->checkReferences($project, $data);
            $bug = $type === WorkItemType::Bug ? $this->bugData($project, $data) : null;
            $case = isset($bug['test_case_id']) ? TestCase::query()->whereKey($bug['test_case_id'])->first(['module_id', 'priority']) : null;
            $moduleId = $data['module_id'] ?? $parent->module_id ?? $case?->module_id;

            // bug tìm thấy trong lần chạy của một mốc release thì thuộc luôn mốc đó
            if (isset($bug['test_result_id']) && ! array_key_exists('milestone_id', $data)) {
                $data['milestone_id'] = TestResult::query()->with('run')->whereKey($bug['test_result_id'])->first()?->run->milestone_id;
            }

            $number = self::nextNumber($project->id);
            $statuses = Statuses::for($project);
            $status = isset($data['status']) ? $this->status($statuses, (string) $data['status']) : $statuses->initial();

            // người mở không ghi (AI, tạo nhanh, đồng bộ issue) thì theo mặc định của dự án; ghi rõ là để trống thì giữ trống
            if ($bug !== null) {
                $defaults = new BugDefaults($project);
                $data += ['priority' => $defaults->priority($case?->priority)];
                $data += $statuses->isClosed($status) ? [] : ['assignee_id' => $defaults->assignee($moduleId)];
            }

            $item = new WorkItem([
                ...array_intersect_key($data, array_flip(['title', 'description', 'priority', 'assignee_id', 'due_date', 'milestone_id'])),
                ...$origin,
                'project_id' => $project->id, 'number' => $number, 'type' => $type, 'custom_type' => $types->get($data['type'])?->key, 'status' => $status,
                'parent_id' => $parent?->id, 'module_id' => $moduleId,
                'reporter_id' => $user->id, 'sort_order' => $number * WorkItem::SORT_STEP,
            ]);
            $item->forceFill(['created_by' => $user->id, 'resolved_at' => $statuses->isClosed($status) ? now() : null])->save();
            $item->setRelation('project', $project);

            if ($bug !== null) {
                $item->setRelation('bug', BugDetail::create([...$bug, 'work_item_id' => $item->id]));
            }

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
    public function update(WorkItem $item, User $user, array $data, array $mentions = [], ?string $via = null): array
    {
        return DB::transaction(function () use ($item, $user, $data, $mentions, $via): array {
            $isBug = $item->type === WorkItemType::Bug;
            $bug = $isBug ? $this->bugData($item->project, $data) : [];

            // nối bug sang test case khác: lần chạy và evidence cũ là của test case trước
            if (array_key_exists('test_case_id', $bug) && ! array_key_exists('test_result_id', $bug) && $item->bug?->test_result_id !== null
                && (int) $bug['test_case_id'] !== (int) $item->bug->testResult?->test_case_id) {
                $bug += ['test_result_id' => null, 'test_run_id' => null];
            }

            $data = array_intersect_key($data, array_flip(self::FIELDS));
            $before = $this->snapshot($item);
            $mentionedBefore = Mentions::find($item->project, $item->description);

            if (array_key_exists('parent_id', $data)) {
                $data['parent_id'] = $this->checkParent($item->project, $item->type, $data['parent_id'], $item)?->id;
            }

            $this->checkReferences($item->project, $data);

            // chỉ Task và các loại tự thêm đổi qua lại được; loại đã bị xoá (hoàn tác lô cũ) thì về Task
            if (array_key_exists('custom_type', $data)) {
                $data['custom_type'] = $item->type === WorkItemType::Task ? TicketTypes::for($item->project)->get($data['custom_type'])?->key : null;
            }

            if (isset($data['status'])) {
                $data['status'] = $this->status($item->statuses(), (string) $data['status']);
            }

            $item->fill(array_diff_key($data, ['labels' => true]));

            if ($item->isDirty('status')) {
                $statuses = $item->statuses();
                $wasClosed = $statuses->isClosed((string) $item->getOriginal('status'));
                $closed = $statuses->isClosed($item->status);

                // mở lại bug: kết luận cũ không còn đúng
                if ($isBug && $wasClosed && ! $closed) {
                    $bug += ['resolution' => null];
                }

                // chuyển giữa hai cột cùng nhóm Xong: vẫn là ngày xong cũ
                if ($wasClosed !== $closed) {
                    $item->resolved_at = $closed ? now() : null;
                }
            }

            if ($item->isDirty()) {
                $item->updated_by = $user->id;
                $item->save();
            }

            if ($bug !== []) {
                $this->saveBug($item, $user, $bug);
            }

            if (array_key_exists('labels', $data)) {
                $this->setLabels($item, $user, $data['labels'] ?? []);
            }

            $after = $this->snapshot($item);
            $changed = array_values(array_filter(array_keys($after), fn (string $field) => $after[$field] !== $before[$field]));

            if (in_array('assignee_id', $changed, true)) {
                $this->watch($item, [$item->assignee_id]);
            }

            $this->notify($item, $user, [
                'mentioned' => in_array('description', $changed, true)
                    ? self::newlyMentioned(Mentions::find($item->project, $item->description, $mentions), $mentionedBefore, $mentions) : [],
                'assigned' => in_array('assignee_id', $changed, true) ? [$item->assignee_id] : [],
                'status' => in_array('status', $changed, true) ? $this->watcherIds($item) : [],
            ], via: $via);

            return $changed;
        });
    }

    /**
     * Kéo thả: đổi trạng thái (nếu có) và đặt ticket vào giữa hai ticket đang thấy trên màn hình.
     */
    /** @param  string|null  $status  null là chỉ đổi thứ tự */
    public function move(WorkItem $item, User $user, ?string $status, ?int $aboveId, ?int $belowId): void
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

            if ($status !== null) {
                $this->update($item, $user, ['status' => $status]);
            }
        });
    }

    /** Khoá trạng thái hợp lệ của dự án; khoá mặc định đã bị xoá thì quy về cột cùng nhóm */
    private function status(Statuses $statuses, string $value): string
    {
        return $statuses->resolve($value) ?? throw ValidationException::withMessages(['status' => __('tickets.error.status', ['status' => $value])]);
    }

    /**
     * Ticket đang chờ làm hoặc đang sửa: retest chưa đạt thì không cần mở lại. Cột đang sửa là In Progress; dự án đã bỏ cột đó thì là
     * cột đầu của nhóm đang làm. Issue bên kia đã đóng là Dev báo sửa xong, dù dự án không có cột chờ test riêng.
     */
    public static function stillWorking(WorkItem $item): bool
    {
        $statuses = $item->statuses();
        $waiting = [WorkItemStatus::InReview->value, WorkItemStatus::Testing->value, WorkItemStatus::Blocked->value];
        $fixing = $statuses->get(WorkItemStatus::InProgress->value) ?? $statuses->all->where('category', 'doing')->whereNotIn('key', $waiting)->first();

        return $statuses->category($item->status) === 'todo'
            || ($item->status === $fixing?->key && ! IssueLink::query()->where('work_item_id', $item->id)->where('remote_group', 'done')->exists());
    }

    /** @param  list<int>  $mentions */
    public function comment(WorkItem $item, User $user, ?string $body, array $mentions = [], string $source = 'web', ?string $agent = null, ?int $batchId = null, ?WorkItemComment $parent = null): WorkItemComment
    {
        return DB::transaction(function () use ($item, $user, $body, $mentions, $source, $agent, $batchId, $parent): WorkItemComment {
            $comment = WorkItemComment::create([
                'work_item_id' => $item->id, 'parent_id' => $parent?->id, 'user_id' => $user->id, 'body' => $body,
                'source' => $source, 'agent' => $agent, 'ingest_batch_id' => $batchId,
            ]);
            $mentioned = Mentions::find($item->project, $body, $mentions);
            // trả lời: người viết comment cha cũng nhận thông báo dù không theo dõi ticket
            $others = array_values(array_unique([...$this->watcherIds($item), ...($parent?->user_id !== null ? [$parent->user_id] : [])]));

            $this->log($item, $user, 'comment_added', ['comment' => $body]);
            $this->watch($item, [$user->id, ...$mentioned]);
            // agent nhắc tên chính người sở hữu token: nó đang cần người đó, phải báo
            $this->notify($item, $user, ['mentioned' => $mentioned, 'commented' => $others], $comment->id, toActor: $source === 'ai' ? ['mentioned'] : []);

            return $comment;
        });
    }

    /**
     * Người mới được nhắc khi sửa chữ. Hai người trùng tên: chữ không phân biệt được, nên ai vừa chọn trong ô gợi ý thì luôn tính.
     *
     * @param  list<int>  $now
     * @param  list<int>  $before
     * @param  list<int>  $picked
     * @return list<int>
     */
    private static function newlyMentioned(array $now, array $before, array $picked): array
    {
        return array_values(array_unique([...array_diff($now, $before), ...array_intersect($now, $picked)]));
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
            $mentioned = self::newlyMentioned(Mentions::find($item->project, $body, $mentions), Mentions::find($item->project, $old), $mentions);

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
            'custom_type' => $item->custom_type, 'title' => $item->title, 'description' => $item->description,
            'status' => $item->status, 'priority' => $item->priority?->value,
            'parent_id' => $item->parent_id, 'module_id' => $item->module_id, 'milestone_id' => $item->milestone_id, 'assignee_id' => $item->assignee_id,
            'due_date' => $item->due_date?->format('Y-m-d'),
            'labels' => $item->labels()->pluck('labels.id')->map(fn ($id): int => (int) $id)->sort()->values()->all(),
            ...($item->type === WorkItemType::Bug ? self::bugValues($item->bug) : []),
        ];
    }

    /** @return array<string, mixed> */
    private static function bugValues(?BugDetail $bug): array
    {
        return [
            'severity' => $bug?->severity?->value, 'resolution' => $bug?->resolution?->value,
            'test_case_id' => $bug?->test_case_id, 'test_result_id' => $bug?->test_result_id,
            'platform' => $bug?->platform?->value, 'environment' => $bug?->environment, 'build' => $bug?->build,
            'steps' => $bug?->steps, 'expected' => $bug?->expected, 'actual' => $bug?->actual,
            'found_on' => $bug?->found_on?->format('Y-m-d'),
        ];
    }

    /** Người đã xem bug do AI mở và thấy đúng là lỗi (docs/PLAN.md mục 11.1, câu 14) */
    public function confirmBug(WorkItem $item, User $user): void
    {
        DB::transaction(function () use ($item, $user): void {
            BugDetail::query()->updateOrCreate(['work_item_id' => $item->id], ['confirmed_by' => $user->id, 'confirmed_at' => now()]);
            $this->log($item, $user, 'bug_confirmed', []);
        });
    }

    /** Người đã xem bug và thấy không phải lỗi: đóng với kết luận "Không phải lỗi", lý do ghi thành comment để AI và người mở đọc được */
    public function rejectBug(WorkItem $item, User $user, string $reason): void
    {
        DB::transaction(function () use ($item, $user, $reason): void {
            $this->comment($item, $user, $reason);
            $this->update($item, $user, ['status' => $item->isClosed() ? $item->status : $item->statuses()->closed(), 'resolution' => Resolution::NotABug->value]);
        });
    }

    /**
     * Ghi một lần retest. Đã sửa: đóng bug. Còn lỗi, sửa một phần: mở lại. Không kiểm được: giữ nguyên.
     *
     * @param  array<string, mixed>  $data  result, build, note, test_result_id, retested_on
     * @param  array<string, mixed>  $origin  agent, fingerprint, ingest_batch_id
     */
    public function retest(WorkItem $item, User $user, array $data, array $origin = []): BugRetest
    {
        return DB::transaction(function () use ($item, $user, $data, $origin): BugRetest {
            $result = RetestResult::from($data['result']);
            $this->bugData($item->project, array_intersect_key($data, ['test_result_id' => 1])); // kết quả phải thuộc project này
            $retest = BugRetest::create([
                ...array_intersect_key($data, array_flip(['build', 'note', 'test_result_id'])), ...$origin,
                'work_item_id' => $item->id, 'result' => $result, 'retested_on' => $data['retested_on'] ?? now((string) config('app.local_timezone'))->toDateString(), 'retested_by' => $user->id,
            ]);
            $this->log($item, $user, 'bug_retested', array_filter(['retest' => $result->value, 'build' => $retest->build, 'note' => $retest->note]));
            $changed = $this->update($item, $user, match ($result) {
                RetestResult::Fixed => ['status' => $item->isClosed() ? $item->status : $item->statuses()->closed(), 'resolution' => 'fixed'],
                // chưa sửa xong: đang chờ làm hoặc đang sửa thì để yên, còn lại (đang review, chờ test, đã đóng) mở lại
                RetestResult::NotFixed, RetestResult::Partial => self::stillWorking($item) ? [] : ['status' => $item->statuses()->initial()],
                RetestResult::CannotVerify => [],
            });

            if (! in_array('status', $changed, true)) {
                $this->notify($item, $user, ['retested' => $this->watcherIds($item)]);
            }

            return $retest;
        });
    }

    /**
     * Trường của bug trong $data, đã kiểm test case và kết quả chạy thuộc đúng project.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function bugData(Project $project, array $data): array
    {
        $bug = array_intersect_key($data, array_flip(self::BUG_FIELDS));

        if (array_key_exists('test_result_id', $bug)) {
            $result = $bug['test_result_id'] === null ? null : TestResult::query()
                ->whereHas('run', fn ($q) => $q->where('project_id', $project->id))->find((int) $bug['test_result_id']);

            if ($bug['test_result_id'] !== null && $result === null) {
                throw ValidationException::withMessages(['test_result_id' => __('tickets.error.test_result')]);
            }

            $bug['test_run_id'] = $result?->test_run_id;
            $bug += $result === null ? [] : ['test_case_id' => $result->test_case_id];
        }

        if (isset($bug['test_case_id']) && ! TestCase::withTrashed()->where('project_id', $project->id)->whereKey($bug['test_case_id'])->exists()) {
            throw ValidationException::withMessages(['test_case_id' => __('tickets.error.test_case')]);
        }

        return $bug;
    }

    /** @param  array<string, mixed>  $data  đã qua bugData() */
    private function saveBug(WorkItem $item, User $user, array $data): void
    {
        $bug = $item->bug ?? new BugDetail(['work_item_id' => $item->id]);
        $old = self::bugValues($bug);
        $bug->fill($data)->save();
        $item->setRelation('bug', $bug);
        $new = array_diff_assoc(self::bugValues($bug), $old);

        if ($new === []) {
            return;
        }

        $item->forceFill(['updated_by' => $user->id])->touch();
        $attributes = $before = [];

        foreach (array_keys($new) as $field) {
            if (in_array($field, self::BUG_LONG, true)) {
                $attributes["{$field}_changed"] = true;

                continue;
            }

            [$name, $read] = match ($field) {
                'test_case_id' => ['test_case', fn (?int $id) => $id === null ? null : TestCase::withTrashed()->whereKey($id)->value('tc_id')],
                'test_result_id' => ['test_run', fn (?int $id) => $id === null ? null : TestResult::query()->with('run.project')->find($id)?->run?->key()],
                default => [$field, fn (mixed $value) => $value],
            };
            [$attributes[$name], $before[$name]] = [$read($new[$field]), $read($old[$field])];
        }

        $this->log($item, $user, 'updated', $attributes, $before);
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
            return $fail('parent_type', ['child' => __('tickets.type.'.$type->value), 'parent' => TicketTypes::for($project)->label($parent->typeKey())]);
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

        if (($data['milestone_id'] ?? null) !== null && ! Milestone::query()->where('project_id', $project->id)->whereKey($data['milestone_id'])->exists()) {
            $errors['milestone_id'] = __('tickets.error.milestone');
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
        // nhãn đang ở thùng rác không hiện trên màn hình nên không có trong $ids: giữ lại, phục hồi nhãn là ticket có lại
        $result = $item->labels()->sync([...$ids, ...$item->labels()->onlyTrashed()->pluck('labels.id')->all()]);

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
     * @param  array<'assigned'|'mentioned'|'commented'|'status'|'retested', array<int, int|null>>  $recipients
     * @param  string|null  $via  thay đổi đến từ Jira, GitLab, GitHub: $actor chỉ là người đã nối, người đó cũng cần được báo
     * @param  list<string>  $toActor  loại vẫn báo cho chính $actor
     */
    private function notify(WorkItem $item, User $actor, array $recipients, ?int $commentId = null, ?string $via = null, array $toActor = []): void
    {
        $kinds = [];

        foreach ($recipients as $kind => $ids) {
            foreach (array_filter($ids) as $id) {
                $kinds[$id][] = $kind;
            }
        }

        if ($via === null && isset($kinds[$actor->id])) {
            $kinds[$actor->id] = array_values(array_intersect($kinds[$actor->id], $toActor));

            if ($kinds[$actor->id] === []) {
                unset($kinds[$actor->id]);
            }
        }

        foreach ($kinds === [] ? [] : User::query()->whereKey(array_keys($kinds))->whereNull('disabled_at')->get() as $user) {
            // tắt loại đứng trước thì còn loại sau: tắt "nhắc tên" vẫn được báo có comment mới
            $kind = array_find($kinds[$user->id], $user->wantsNotification(...));

            if ($kind !== null && ($user->is_admin || $user->isMemberOf($item->project_id))) {
                $user->notify(new WorkItemNotification($item, $actor, $kind, $commentId, $via));
            }
        }
    }
}
