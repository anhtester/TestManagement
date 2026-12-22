<?php

namespace App\Mcp\Tools;

use App\Enums\Priority;
use App\Ingest\Payload;
use App\Ingest\TicketPushService;
use App\Models\IngestBatch;
use App\Models\WorkItem;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;

/** Phần chung của các công cụ ghi ticket, comment: cùng giới hạn tần suất và cùng dạng kết quả với TmWriteTool. */
abstract class TmTicketTool extends TmWriteTool
{
    /** @return array<string, Type> */
    protected function fields(JsonSchema $schema): array
    {
        return [
            'description' => $schema->string()->description('Markdown. Write @ and a member name to notify that person.'),
            'status' => $schema->string()->description('Status key of the project, for example todo, in_progress, done; tm_list_modules returns the list. The default keys still work if the project removed that column.'),
            'priority' => $schema->string()->enum(Priority::class),
            'parent' => $schema->string()->description('Key of the epic, or for a subtask the story, task, or bug it belongs to.'),
            'module' => $schema->string()->description('Module prefix, for example LOGIN.'),
            'assignee' => $schema->string()->description('Full name or email of a project member. tm_list_modules returns the names.'),
            'due_date' => $schema->string()->description('yyyy-mm-dd'),
            'milestone' => $schema->string()->description('Release milestone slug, for example release-1-0.'),
            'labels' => $schema->array()->items($schema->string())->description('Names of labels that already exist. Replaces the current labels.'),
        ];
    }

    protected function item(Request $request): WorkItem
    {
        $key = $request->validate(['key' => ['required', 'string', 'max:120']])['key'];

        return WorkItem::query()->forKey($this->project(), $key)->firstOrFail()->setRelation('project', $this->project());
    }

    /**
     * @param  callable(TicketPushService, string|null, string|null): array{batch: IngestBatch|null, replayed: bool}  $write
     * @return array<string, mixed>
     */
    protected function write(Request $request, callable $write): array
    {
        $key = $this->key($request);
        $this->throttle();
        $result = $write(app(TicketPushService::class), $request->get('model'), $key);

        return $result['batch'] === null ? ['status' => 'unchanged']
            : array_filter([...Payload::batch($result['batch']), 'replayed' => $result['replayed'] ?: null], fn ($value) => $value !== null);
    }
}
