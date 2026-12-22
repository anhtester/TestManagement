<?php

namespace App\Mcp\Tools;

use App\Ingest\PushService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('tm_trash_items')]
#[Description('Move requirements, test cases, AMB, RISK items, or tickets to the trash, where people can restore them for 30 days. Only for items created by mistake: to retire a test case use tm_deprecate_testcases. Waits for a Project Manager unless the token is trusted. Their IDs are never reused.')]
#[IsIdempotent]
#[IsDestructive]
class TrashItems extends TmWriteTool
{
    protected const PERMISSIONS = ['requirement.delete', 'test_case.delete', 'epic_story.delete', 'bug.delete', 'task.create'];

    public function schema(JsonSchema $schema): array
    {
        return ['ids' => $schema->array()->items($schema->string())->min(1)->description('REQ, TC, AMB, or RISK IDs, document paths, or ticket keys like CRM-12. A ticket takes its subtasks with it.')->required(), ...$this->common($schema)];
    }

    protected function run(Request $request): array
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:'.config('ingest.api.max_rows')], 'ids.*' => ['string', 'max:255'], 'model' => ['nullable', 'string', 'max:100']]);
        $key = $this->key($request);
        $this->throttle();

        return $this->result(app(PushService::class)->trash($this->project(), $this->token(), $this->user(), array_values($data['ids']), 'mcp', $data['model'] ?? null, $key));
    }
}
