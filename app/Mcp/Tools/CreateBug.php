<?php

namespace App\Mcp\Tools;

use App\Enums\Platform;
use App\Enums\Severity;
use App\Ingest\TicketPushService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('tm_create_bug')]
#[Description('Open a bug linked to the test case and run where it failed. Search open bugs of that test case first: if the same bug is already open, use tm_retest_bug instead. Leave assignee and priority out unless you were told who or how urgent: the project then assigns the person in charge of the module and its default priority. The bug goes on the board and is marked as waiting for a person to confirm it.')]
class CreateBug extends TmTicketTool
{
    protected const PERMISSIONS = ['bug.create'];

    public function schema(JsonSchema $schema): array
    {
        return [
            'title' => $schema->string()->description('Module and wrong behavior in one line.')->required(),
            'severity' => $schema->string()->enum(Severity::class)->description('Technical impact.')->required(),
            'tc_id' => $schema->string()->description('Test case that failed.'),
            'run' => $schema->string()->description('Run where it failed: CRM-R12 or a run_… code. The evidence of that result shows on the bug. Needs tc_id.'),
            'platform' => $schema->string()->enum(Platform::class),
            'environment' => $schema->string()->description('URL, browser or device, operating system.'),
            'build' => $schema->string()->description('Build or version where it was found.'),
            'steps' => $schema->string()->description('Markdown. Shortest steps that reproduce it.')->required(),
            'expected' => $schema->string()->required(),
            'actual' => $schema->string()->required(),
            'found_on' => $schema->string()->description('yyyy-mm-dd'),
            ...Arr::only($this->fields($schema), ['description', 'priority', 'parent', 'module', 'assignee', 'labels']),
            ...$this->common($schema),
        ];
    }

    protected function run(Request $request): array
    {
        $bug = [...array_filter(Arr::except($request->all(), ['model', 'idempotency_key', 'type', 'status', 'resolution']), fn ($value) => $value !== null), 'type' => 'bug'];

        return $this->write($request, fn (TicketPushService $push, ?string $model, ?string $key) => $push->create($this->project(), $this->token(), $this->user(), [$bug], 'mcp', $model, $key));
    }
}
