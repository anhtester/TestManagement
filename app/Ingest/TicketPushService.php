<?php

namespace App\Ingest;

use App\Enums\Priority;
use App\Enums\WorkItemStatus;
use App\Enums\WorkItemType;
use App\Models\ApiToken;
use App\Models\IngestBatch;
use App\Models\IngestBatchItem;
use App\Models\Label;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkItem;
use App\Models\WorkItemComment;
use App\WorkItems\Mentions;
use App\WorkItems\TicketText;
use App\WorkItems\WorkItemAccess;
use App\WorkItems\WorkItemService;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Cổng máy gọi (REST, MCP) cho ticket và comment (docs/PLAN.md mục 6.2): mỗi lần gọi là một lô, ghi thẳng, hoàn tác được.
 * Cùng quyền với người sở hữu token khi làm trên web; một dòng sai chỉ chặn dòng đó.
 *
 * @phpstan-type Row array{type: string, key: string, result: string, message: string|null, id: int|null, before: array<string, mixed>|null, action: string}
 */
class TicketPushService
{
    public const MAX_ITEMS = 50;

    /** Trường bên gọi được gửi: tên và mã thay cho số nội bộ */
    public const FIELDS = ['title', 'description', 'status', 'priority', 'parent', 'module', 'assignee', 'due_date', 'labels'];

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
                $data = $this->read($row, $project, ['type' => ['required', Rule::enum(WorkItemType::class)], 'title' => ['required', 'string', 'max:500']]);
                $type = WorkItemType::from($data['type']);
                $this->allow($access->create($type), $type->createPermission());
                $item = $this->tickets->create($project, $owner, $data, origin: ['source' => 'ai', 'ingest_batch_id' => $batch->id]);

                return ['key' => $item->key(), 'result' => 'created', 'id' => $item->id, 'before' => ['old' => null, 'new' => $this->tickets->snapshot($item)]];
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
                $data = $this->read($fields, $project, ['title' => ['string', 'max:500', 'filled']]);
                $status = isset($data['status']) ? WorkItemStatus::from($data['status']) : null;
                $this->allow(array_diff(array_keys($data), ['status']) === [] || $access->edit($item), match ($item->type) {
                    WorkItemType::Epic, WorkItemType::Story => 'epic_story.edit', WorkItemType::Bug => 'bug.edit', default => 'task.edit_any',
                });
                $this->allow($status === null || $access->transition($item, $status), $item->type === WorkItemType::Bug && $status === WorkItemStatus::Done ? 'bug.close' : 'work_item.transition_any');

                $old = $this->tickets->snapshot($item);
                $changed = array_flip($this->tickets->update($item, $owner, $data));
                $new = $this->tickets->snapshot($item);

                return $changed === [] ? ['result' => 'unchanged', 'id' => $item->id]
                    : ['result' => 'updated', 'id' => $item->id, 'before' => ['old' => array_intersect_key($old, $changed), 'new' => array_intersect_key($new, $changed)]];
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

        if ($row->result === 'created') {
            if ($item->children()->exists() || $item->comments()->exists() || $item->requirements()->exists()) {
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

        return null;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  callable(IngestBatch): list<Row>  $write
     * @return array{batch: IngestBatch|null, replayed: bool}
     */
    private function batch(Project $project, ApiToken $token, User $owner, string $kind, array $payload, string $source, ?string $model, ?string $key, callable $write): array
    {
        $hash = hash('sha256', (string) json_encode($payload));

        if ($key !== null && $old = PushService::replay($token, $key, $hash)) {
            return ['batch' => $old['batch'], 'replayed' => true];
        }

        $origin = new Origin($source, $token, PushService::label($token->agent, 50), PushService::label($model, 100), $key, $hash);

        try {
            $batch = DB::transaction(function () use ($project, $owner, $kind, $origin, $write): ?IngestBatch {
                $batch = IngestBatch::create([...$origin->batchAttributes(), 'project_id' => $project->id, 'user_id' => $owner->id, 'kind' => $kind, 'status' => 'applied']);
                $rows = $write($batch);
                $stats = [...['created' => 0, 'updated' => 0, 'unchanged' => 0, 'blocked' => 0], ...array_count_values(array_column($rows, 'result'))];

                if ($stats['unchanged'] === count($rows) && ! $origin->keepsEmptyBatch()) {
                    $batch->delete();

                    return null;
                }

                foreach ($rows as $i => $row) {
                    $batch->items()->create([
                        'row_no' => $i + 1, 'entity_type' => $row['type'], 'entity_key' => $row['key'], 'entity_id' => $row['id'],
                        'action' => $row['action'], 'result' => $row['result'], 'before' => $row['before'], 'message' => $row['message'],
                    ]);
                }

                $batch->update(['row_count' => count($rows), 'stats' => $stats, 'status' => $stats['blocked'] === count($rows) ? 'blocked' : 'applied']);
                activity('ingest')->causedBy($owner)->performedOn($batch)->event('batch_applied')
                    ->withProperties([...array_filter(['agent' => $batch->agent, 'model' => $batch->model]), ...$stats])->log('batch_applied');

                return $batch;
            });
        } catch (UniqueConstraintViolationException $e) {
            $old = $key !== null ? PushService::replay($token, $key, $hash) : null;

            return $old !== null ? ['batch' => $old['batch'], 'replayed' => true] : throw $e;
        }

        return ['batch' => $batch, 'replayed' => false];
    }

    /**
     * Ghi một dòng trong điểm lưu riêng: dòng hỏng thì chỉ dòng đó quay lại.
     *
     * @param  Closure(): array<string, mixed>  $write
     * @return Row
     */
    private function row(string $type, string $key, string $action, Closure $write): array
    {
        $row = ['type' => $type, 'key' => $key, 'action' => $action, 'result' => 'blocked', 'message' => null, 'id' => null, 'before' => null];

        try {
            /** @var Row */
            return [...$row, ...DB::transaction($write)];
        } catch (ValidationException $e) {
            return [...$row, 'message' => mb_substr((string) collect($e->errors())->flatten()->first(), 0, 255)];
        }
    }

    /**
     * Kiểm một dòng và đổi tên, mã sang số nội bộ.
     *
     * @param  array<string, list<mixed>>  $rules
     * @return array<string, mixed>
     */
    private function read(mixed $row, Project $project, array $rules): array
    {
        $rules += [
            'description' => ['nullable', 'string', 'max:50000'],
            'status' => ['string', Rule::enum(WorkItemStatus::class)],
            'priority' => ['nullable', Rule::enum(Priority::class)],
            'parent' => ['nullable', 'string', 'max:120'],
            'module' => ['nullable', 'string', 'max:30'],
            'assignee' => ['nullable', 'string', 'max:255'],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'labels' => ['nullable', 'array', 'max:20'],
            'labels.*' => ['string', 'max:50'],
        ];

        if (! is_array($row) || ($row !== [] && array_is_list($row))) {
            throw ValidationException::withMessages(['row' => Message::get('not_object')]);
        }

        $unknown = array_diff(array_map(strval(...), array_keys($row)), ['type', ...self::FIELDS]);

        if ($unknown !== []) {
            throw ValidationException::withMessages(['row' => Message::get('unknown_field', ['fields' => mb_substr(implode(', ', $unknown), 0, 100)])]);
        }

        $names = array_combine(array_keys($rules), array_keys($rules));
        $data = Validator::make($row, $rules, [], $names)->validate();
        $this->clean([$data['title'] ?? null, $data['description'] ?? null]);
        $out = array_diff_key($data, array_flip(['parent', 'module', 'assignee', 'labels']));

        if (array_key_exists('parent', $data)) {
            $out['parent_id'] = $data['parent'] === null ? null : $this->parentId($project, $data['parent']);
        }

        if (array_key_exists('module', $data)) {
            $out['module_id'] = $data['module'] === null ? null : ($project->modules()->where('prefix', $data['module'])->value('id') ?? $this->fail('tickets.error.module'));
        }

        if (array_key_exists('assignee', $data)) {
            $out['assignee_id'] = $data['assignee'] === null ? null : $this->memberId($project, $data['assignee']);
        }

        if (array_key_exists('labels', $data)) {
            $out['labels'] = $this->labelIds($project, $data['labels'] ?? []);
        }

        return $out;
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
                ?? $this->fail('tickets.error.label_unknown', ['name' => $name, 'names' => $labels->take(15)->implode(', ') ?: '—']));
        }

        return $ids;
    }

    /** @param  list<string|null>  $texts */
    private function clean(array $texts): void
    {
        if ($problem = TicketText::problem($texts)) {
            throw ValidationException::withMessages(['text' => $problem]);
        }
    }

    private function allow(bool $allowed, string $permission): void
    {
        if (! $allowed) {
            throw ValidationException::withMessages(['permission' => Message::get('denied', ['permission' => __('perm.'.$permission)])]);
        }
    }

    /** @param  array<string, string>  $with */
    private function fail(string $key, array $with = []): never
    {
        throw ValidationException::withMessages(['row' => __($key, $with)]);
    }
}
