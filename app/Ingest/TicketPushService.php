<?php

namespace App\Ingest;

use App\Enums\Platform;
use App\Enums\Priority;
use App\Enums\Resolution;
use App\Enums\RetestResult;
use App\Enums\Severity;
use App\Enums\WorkItemType;
use App\Models\ApiToken;
use App\Models\IngestBatch;
use App\Models\IngestBatchItem;
use App\Models\Label;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\TestCase;
use App\Models\TestRun;
use App\Models\User;
use App\Models\WorkItem;
use App\Models\WorkItemComment;
use App\WorkItems\Mentions;
use App\WorkItems\Statuses;
use App\WorkItems\TicketTypes;
use App\WorkItems\WorkItemAccess;
use App\WorkItems\WorkItemService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Cổng máy gọi (REST, MCP) cho ticket và comment (docs/PLAN.md mục 6.2): mỗi lần gọi là một lô, ghi thẳng, hoàn tác được.
 * Cùng quyền với người sở hữu token khi làm trên web; một dòng sai chỉ chặn dòng đó.
 */
class TicketPushService extends BatchWriter
{
    public const MAX_ITEMS = 50;

    /** Trường bên gọi được gửi: tên và mã thay cho số nội bộ */
    public const FIELDS = ['title', 'description', 'status', 'priority', 'parent', 'module', 'assignee', 'due_date', 'milestone', 'labels'];

    /** Trường thêm của ticket Bug; tc_id và run nối bug tới test case và kết quả chạy */
    public const BUG_FIELDS = ['severity', 'resolution', 'platform', 'environment', 'build', 'steps', 'expected', 'actual', 'found_on', 'tc_id', 'run'];

    public function __construct(private WorkItemService $tickets) {}

    /**
     * @param  list<mixed>  $rows  type và các trường trong FIELDS
     * @return array{batch: IngestBatch|null, replayed: bool}
     */
    public function create(Project $project, ApiToken $token, User $owner, array $rows, string $source, ?string $model = null, ?string $key = null): array
    {
        $access = new WorkItemAccess($owner, $project);

        return $this->batch($project, $token, $owner, 'work_items', ['create' => $rows], $source, $model, $key, fn (IngestBatch $batch): array => array_map(
            fn (mixed $row): array => $this->row('work_item', is_array($row) && is_string($row['title'] ?? null) ? mb_substr($row['title'], 0, 120) : '', 'create', function () use ($row, $project, $access, $owner, $batch): array {
                $project->unsetRelation('ticketTypes');   // dòng trước có thể vừa thêm loại rồi bị huỷ
                $types = TicketTypes::for($project);
                $isBug = is_array($row) && is_string($row['type'] ?? null) && $types->resolve($row['type']) === WorkItemType::Bug->value;
                $data = $this->read($row, $project, ['type' => ['required', 'string', 'max:60'], 'title' => ['required', 'string', 'max:500']], $isBug);
                $this->clean([$data['type']]);
                $asked = $data['type'];
                // loại lạ chỉ thêm khi người gọi tạo được Task
                $type = $types->base($types->resolve($asked)) ?? WorkItemType::Task;
                $this->allow($access->create($type), $type->createPermission());
                $this->allow(! $access->closesBug($type, $data['status'] ?? null), 'bug.close');
                ['key' => $data['type'], 'added' => $added, 'missed' => $missed] = $types->ensure($asked, $owner);
                $item = $this->tickets->create($project, $owner, $data, origin: ['source' => 'ai', 'ingest_batch_id' => $batch->id]);
                $note = $added ? __('tickets.type_added', ['name' => $asked]) : ($missed === null ? null : __("tickets.type_missed.{$missed}", ['name' => $asked, 'max' => TicketTypes::MAX]));

                return ['key' => $item->key(), 'result' => 'created', 'id' => $item->id, 'message' => $note, 'before' => ['old' => null, 'new' => $this->tickets->snapshot($item)]];
            }),
            $rows,
        ));
    }

    /**
     * @param  array<string, mixed>  $fields  chỉ trường cần sửa; null là xoá trống
     * @return array{batch: IngestBatch|null, replayed: bool} batch null khi không có gì thay đổi
     */
    public function update(Project $project, ApiToken $token, User $owner, WorkItem $item, array $fields, string $source, ?string $model = null, ?string $key = null): array
    {
        $access = new WorkItemAccess($owner, $project);

        return $this->batch($project, $token, $owner, 'work_items', ['update' => $item->number, 'fields' => $fields], $source, $model, $key, fn (): array => [
            $this->row('work_item', $item->key(), 'update', function () use ($fields, $project, $access, $owner, $item): array {
                $data = $this->read($fields, $project, ['type' => ['string', 'max:60', 'filled'], 'title' => ['string', 'max:500', 'filled']], $item->type === WorkItemType::Bug, $item);

                if (isset($data['type'])) {
                    $types = TicketTypes::for($project);
                    $key = $types->resolve($data['type']);

                    // Task và loại tự thêm đổi qua lại được; các loại khác giữ nguyên từ lúc tạo
                    if ($types->base($key) !== $item->type) {
                        $this->fail('tickets.error.type_change', ['type' => $types->label($item->typeKey())]);
                    }

                    if ($item->type === WorkItemType::Task) {
                        $data['custom_type'] = $types->get($key)?->key;
                    }

                    unset($data['type']);
                }

                $status = $data['status'] ?? null;
                $this->allow(array_diff(array_keys($data), ['status', 'resolution']) === [] || $access->edit($item), match ($item->type) {
                    WorkItemType::Epic, WorkItemType::Story => 'epic_story.edit', WorkItemType::Bug => 'bug.edit', default => 'task.edit_any',
                });
                $this->allow(($status === null && ! array_key_exists('resolution', $data)) || $access->transition($item, $status), $item->type === WorkItemType::Bug && $status !== null && $item->statuses()->isClosed($status) ? 'bug.close' : 'work_item.transition_any');

                [$old, $resolved] = [$this->tickets->snapshot($item), $item->resolved_at?->toIso8601String()];
                $changed = array_flip($this->tickets->update($item, $owner, $data));
                $new = $this->tickets->snapshot($item);

                return $changed === [] ? ['result' => 'unchanged', 'id' => $item->id]
                    : ['result' => 'updated', 'id' => $item->id, 'before' => ['old' => array_intersect_key($old, $changed), 'new' => array_intersect_key($new, $changed), 'resolved_at' => $resolved]];
            }),
        ]);
    }

    /** @return array{batch: IngestBatch|null, replayed: bool} */
    public function comment(Project $project, ApiToken $token, User $owner, WorkItem $item, string $body, string $source, ?string $model = null, ?string $key = null): array
    {
        $access = new WorkItemAccess($owner, $project);

        return $this->batch($project, $token, $owner, 'comments', ['comment' => $item->number, 'body' => $body], $source, $model, $key, fn (IngestBatch $batch): array => [
            $this->row('comment', $item->key(), 'create', function () use ($body, $access, $item, $owner, $batch): array {
                $this->allow($access->comment(), 'comment.create');
                $this->clean([$body]);
                $comment = $this->tickets->comment($item, $owner, $body, source: 'ai', agent: $batch->agent, batchId: $batch->id);

                return ['result' => 'created', 'id' => $comment->id];
            }),
        ]);
    }

    /**
     * Ghi kết quả retest của bug: đã sửa thì đóng, còn lỗi thì mở lại.
     *
     * @param  array<string, mixed>  $fields  result, build, note, run
     * @return array{batch: IngestBatch|null, replayed: bool}
     */
    public function retest(Project $project, ApiToken $token, User $owner, WorkItem $item, array $fields, string $source, ?string $model = null, ?string $key = null): array
    {
        $access = new WorkItemAccess($owner, $project);

        return $this->batch($project, $token, $owner, 'work_items', ['retest' => $item->number, 'fields' => $fields], $source, $model, $key, fn (IngestBatch $batch): array => [
            $this->row('work_item', $item->key(), 'retest', function () use ($fields, $project, $access, $owner, $item, $batch): array {
                if ($item->type !== WorkItemType::Bug) {
                    $this->fail('tickets.error.not_bug');
                }

                $this->allow($access->has('bug.close'), 'bug.close');
                $data = Validator::make($this->object($fields, ['result', 'build', 'note', 'run']), [
                    'result' => ['required', Rule::enum(RetestResult::class)], 'build' => ['nullable', 'string', 'max:255'],
                    'note' => ['nullable', 'string', 'max:20000'], 'run' => ['nullable', 'string', 'max:120'],
                ])->validate();
                $this->clean([$data['note'] ?? null, $data['build'] ?? null]);

                if (isset($data['run'])) {
                    $data['test_result_id'] = $this->resultId($project, $data['run'], $item->bug?->test_case_id);
                }

                [$old, $resolved] = [$this->tickets->snapshot($item), $item->resolved_at?->toIso8601String()];
                $this->tickets->retest($item, $owner, $data, ['agent' => $batch->agent, 'ingest_batch_id' => $batch->id]);
                $new = $this->tickets->snapshot($item);
                $changed = array_flip(array_filter(array_keys($new), fn (string $f) => $new[$f] !== $old[$f]));

                return ['result' => 'updated', 'id' => $item->id, 'before' => ['old' => array_intersect_key($old, $changed), 'new' => array_intersect_key($new, $changed), 'resolved_at' => $resolved]];
            }),
        ]);
    }

    /** Hoàn tác một dòng của lô; trả về lý do nếu không làm được. Ticket đã có người sửa tiếp thì giữ nguyên. */
    public function revert(IngestBatchItem $row, User $user): ?string
    {
        if ($row->entity_type === 'comment') {
            $comment = WorkItemComment::query()->find($row->entity_id);

            if ($comment === null || $comment->edited_at !== null) {
                return Message::get($comment === null ? 'revert.deleted' : 'revert.changed');
            }

            $this->tickets->deleteComment($comment, $user);

            return null;
        }

        $item = WorkItem::query()->find($row->entity_id);

        if ($item === null) {
            return Message::get('revert.deleted');
        }

        $new = (array) ($row->before['new'] ?? []);

        // MySQL sắp lại khoá trong cột JSON: so theo từng trường
        foreach ($this->tickets->snapshot($item) as $field => $value) {
            if (array_key_exists($field, $new) && $value !== $new[$field]) {
                return Message::get('revert.changed');
            }
        }

        $retests = $item->retests()->reorder();

        if ($row->result === 'created') {
            // người khác đã đính kèm file hay xác nhận bug thì giữ lại. Cùng người sở hữu token thì không biết là người hay agent gửi file
            if ($item->bug?->confirmed_at !== null || $item->attachments()->where(fn ($q) => $q->whereNull('uploaded_by')->orWhere('uploaded_by', '!=', $item->created_by))->exists()
                || $item->children()->exists() || $item->comments()->exists() || $item->requirements()->exists()
                || (clone $retests)->where(fn ($q) => $q->whereNull('ingest_batch_id')->orWhere('ingest_batch_id', '!=', $row->ingest_batch_id))->exists()) {
                return Message::get('revert.changed');
            }

            $item->moveToTrash($user);

            return null;
        }

        try {
            $this->tickets->update($item, $user, (array) $row->before['old']);
        } catch (ValidationException $e) {
            return mb_substr($e->getMessage(), 0, 255); // Epic hay người phụ trách cũ không còn
        }

        // trả về cột Xong thì ngày xong cũng là ngày cũ, không phải lúc bấm hoàn tác
        if (isset($row->before['old']['status'], $row->before['resolved_at']) && $item->isClosed()) {
            $item->forceFill(['resolved_at' => Carbon::parse($row->before['resolved_at'])->utc()])->save();
        }

        $retests->where('ingest_batch_id', $row->ingest_batch_id)->delete();

        return null;
    }

    /**
     * Kiểm một dòng và đổi tên, mã sang số nội bộ.
     *
     * @param  array<string, list<mixed>>  $rules
     * @return array<string, mixed>
     */
    private function read(mixed $row, Project $project, array $rules, bool $isBug, ?WorkItem $item = null): array
    {
        $rules += [
            'description' => ['nullable', 'string', 'max:50000'],
            'status' => ['string', 'max:60'],
            'priority' => ['nullable', Rule::enum(Priority::class)],
            'parent' => ['nullable', 'string', 'max:120'],
            'module' => ['nullable', 'string', 'max:30'],
            'assignee' => ['nullable', 'string', 'max:255'],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'milestone' => ['nullable', 'string', 'max:120'],
            'labels' => ['nullable', 'array', 'max:20'],
            'labels.*' => ['string', 'max:50'],
        ];

        if ($isBug) {
            $rules += [
                'severity' => ['nullable', Rule::enum(Severity::class)],
                'resolution' => ['nullable', Rule::enum(Resolution::class)],
                'platform' => ['nullable', Rule::enum(Platform::class)],
                'environment' => ['nullable', 'string', 'max:500'],
                'build' => ['nullable', 'string', 'max:255'],
                'steps' => ['nullable', 'string', 'max:20000'],
                'expected' => ['nullable', 'string', 'max:20000'],
                'actual' => ['nullable', 'string', 'max:20000'],
                'found_on' => ['nullable', 'date_format:Y-m-d'],
                'tc_id' => ['nullable', 'string', 'max:60'],
                'run' => ['nullable', 'string', 'max:120'],
            ];
        }

        $row = $this->object($row, ['type', ...self::FIELDS, ...($isBug ? self::BUG_FIELDS : [])]);
        $names = array_combine(array_keys($rules), array_keys($rules));
        $data = Validator::make($row, $rules, [], $names)->validate();
        $this->clean(array_intersect_key($data, array_flip(['title', 'description', 'environment', 'build', 'steps', 'expected', 'actual'])));
        $out = array_diff_key($data, array_flip(['parent', 'module', 'assignee', 'milestone', 'labels', 'tc_id', 'run']));

        // khoá trạng thái của dự án, tên cột, hoặc khoá mặc định (todo, done…) đã bị dự án xoá
        if (isset($data['status'])) {
            $out['status'] = Statuses::for($project)->resolve($data['status']) ?? $this->fail('tickets.error.status', ['status' => $data['status']]);
        }

        if (array_key_exists('parent', $data)) {
            $out['parent_id'] = $data['parent'] === null ? null : $this->parentId($project, $data['parent']);
        }

        if (array_key_exists('module', $data)) {
            $out['module_id'] = $data['module'] === null ? null : ($project->modules()->where('prefix', $data['module'])->value('id') ?? $this->fail('tickets.error.module'));
        }

        if (array_key_exists('assignee', $data)) {
            $out['assignee_id'] = $data['assignee'] === null ? null : $this->memberId($project, $data['assignee']);
        }

        if (array_key_exists('milestone', $data)) {
            $out['milestone_id'] = $data['milestone'] === null ? null
                : (Milestone::query()->where('project_id', $project->id)->where('slug', $data['milestone'])->value('id') ?? $this->fail('tickets.error.milestone'));
        }

        if (array_key_exists('labels', $data)) {
            $out['labels'] = $this->labelIds($project, $data['labels'] ?? []);
        }

        if (array_key_exists('tc_id', $data)) {
            $out['test_case_id'] = $data['tc_id'] === null ? null
                : (int) (TestCase::query()->where('project_id', $project->id)->where('tc_id', $data['tc_id'])->value('id') ?? $this->fail('ingest.tc_missing'));
        }

        if (array_key_exists('run', $data)) {
            $out['test_result_id'] = $data['run'] === null ? null : $this->resultId($project, $data['run'], $out['test_case_id'] ?? $item?->bug?->test_case_id);
        }

        return $out;
    }

    /** Kết quả của test case đó trong lần chạy (CRM-R12 hoặc run_…) */
    private function resultId(Project $project, string $run, ?int $caseId): int
    {
        if ($caseId === null) {
            $this->fail('runs.error.run_needs_case');
        }

        $id = TestRun::query()->forKey($project, $run)->first()?->results()->where('test_case_id', $caseId)->value('id');

        return (int) ($id ?? $this->fail('runs.error.not_in_run', ['run' => $run]));
    }

    private function parentId(Project $project, string $key): int
    {
        return WorkItem::query()->forKey($project, $key)->first()->id ?? $this->fail('tickets.error.parent_missing');
    }

    /** Theo email hoặc họ tên; tên trùng nhau thì phải dùng email */
    private function memberId(Project $project, string $who): int
    {
        $members = Mentions::members($project);
        $same = fn (string $a): bool => mb_strtolower($a) === mb_strtolower(trim($who));
        $found = $members->filter(fn (User $u) => $same($u->email));
        $found = $found->isNotEmpty() ? $found : $members->filter(fn (User $u) => $same($u->name));

        return match ($found->count()) {
            1 => $found->firstOrFail()->id,
            0 => $this->fail('tickets.error.assignee_unknown', ['names' => $members->pluck('name')->take(15)->implode(', ')]),
            default => $this->fail('tickets.error.assignee_ambiguous', ['name' => trim($who)]),
        };
    }

    /**
     * @param  array<int, string>  $names
     * @return list<int>
     */
    private function labelIds(Project $project, array $names): array
    {
        $labels = Label::query()->where('project_id', $project->id)->orderBy('name')->pluck('name', 'id');
        $byName = $labels->map(fn (string $name) => mb_strtolower($name))->flip();
        $ids = [];

        foreach (array_unique($names) as $name) {
            $ids[] = (int) ($byName[mb_strtolower(trim($name))]
                ?? $this->fail('tickets.error.label_unknown', ['name' => $name, 'names' => $labels->take(15)->implode(', ') ?: '-']));
        }

        return $ids;
    }
}
