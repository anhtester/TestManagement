<?php

namespace App\Mcp\Tools;

use App\Ingest\TicketPushService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('tm_add_comment')]
#[Description('Add a comment to a ticket, in Markdown. People watching the ticket are notified; write @ and a member name to notify that person too. The comment shows which agent wrote it.')]
class AddComment extends TmTicketTool
{
    protected const PERMISSIONS = ['comment.create'];

    public function schema(JsonSchema $schema): array
    {
        return [
            'key' => $schema->string()->description('Ticket key such as CRM-12, or STORY code.')->required(),
            'body' => $schema->string()->required(),
            ...$this->common($schema),
        ];
    }

    protected function run(Request $request): array
    {
        $item = $this->item($request);
        $this->ensureJobBug($item->key());
        $body = $request->validate(['body' => ['required', 'string', 'max:20000']])['body'];

        return $this->write($request, fn (TicketPushService $push, ?string $model, ?string $key) => $push->comment($this->project(), $this->token(), $this->user(), $item, $body, 'mcp', $model, $key));
    }
}
