<?php

namespace App\Mcp\Tools;

use App\Ingest\TicketPushService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('tm_create_work_item')]
#[Description('Create one or more tickets in one batch. Search first so you do not create a duplicate. The new keys come back in the results. To nest tickets, create the parent first, then its children in a second call.')]
class CreateWorkItem extends TmTicketTool
{
    protected const PERMISSIONS = ['epic_story.edit', 'task.create', 'bug.create'];

    public function schema(JsonSchema $schema): array
    {
        return [
            'items' => $schema->array()->items($schema->object([
                'type' => $schema->string()->description('epic, story, task, subtask, bug, or a type the project added (key or name; tm_list_modules returns the list as ticket_types). An unknown name is added to the project as a new type that works like task; if you may not add types the ticket becomes a task and the row says so.')->required(),
                'title' => $schema->string()->required(),
                ...$this->fields($schema),
            ]))->min(1)->max(TicketPushService::MAX_ITEMS)->required(),
            ...$this->common($schema),
        ];
    }

    protected function run(Request $request): array
    {
        $request->validate(['items' => ['required', 'array', 'list', 'max:'.TicketPushService::MAX_ITEMS]]);
        $items = array_values((array) $request->get('items'));

        return $this->write($request, fn (TicketPushService $push, ?string $model, ?string $key) => $push->create($this->project(), $this->token(), $this->user(), $items, 'mcp', $model, $key));
    }
}
