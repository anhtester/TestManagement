<?php

namespace App\Mcp\Tools;

use App\Enums\Resolution;
use App\Enums\Severity;
use App\Ingest\TicketPushService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('tm_update_work_item')]
#[Description('Change one ticket. Send only the fields to change; send null to clear one. Changing status moves the ticket on the board. What the token owner may not change on the web is blocked here too.')]
#[IsIdempotent]
class UpdateWorkItem extends TmTicketTool
{
    protected const PERMISSIONS = ['project.view'];

    public function schema(JsonSchema $schema): array
    {
        return [
            'key' => $schema->string()->description('Ticket key such as CRM-12, or STORY code.')->required(),
            'title' => $schema->string(),
            ...array_map(fn ($type) => $type->nullable(), Arr::except($this->fields($schema), ['status'])),
            'status' => $this->fields($schema)['status'],
            // chỉ ticket loại Bug
            'severity' => $schema->string()->enum(Severity::class)->nullable()->description('Bugs only.'),
            'resolution' => $schema->string()->enum(Resolution::class)->nullable()->description('Bugs only: how it was settled.'),
            ...array_map(fn (string $text) => $schema->string()->nullable()->description($text), [
                'steps' => 'Bugs only. Markdown.', 'expected' => 'Bugs only.', 'actual' => 'Bugs only.', 'environment' => 'Bugs only.', 'build' => 'Bugs only.',
                'tc_id' => 'Bugs only: the test case that failed.', 'run' => 'Bugs only: the run where it failed.',
            ]),
            ...$this->common($schema),
        ];
    }

    protected function run(Request $request): array
    {
        $item = $this->item($request);
        $fields = Arr::except($request->all(), ['key', 'model', 'idempotency_key']);
        abort_if($fields === [], 422, __('tickets.error.no_fields'));

        return $this->write($request, fn (TicketPushService $push, ?string $model, ?string $key) => $push->update($this->project(), $this->token(), $this->user(), $item, $fields, 'mcp', $model, $key));
    }
}
