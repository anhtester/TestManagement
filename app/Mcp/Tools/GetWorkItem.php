<?php

namespace App\Mcp\Tools;

use App\Ingest\Payload;
use App\Models\WorkItem;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('tm_get_work_item')]
#[Description('Get one ticket by its key (for example CRM-12) or STORY code: description, child tickets, links, comments, and for a story its requirements with how many test cases in use cover each one.')]
#[IsReadOnly]
class GetWorkItem extends TmTool
{
    protected const PERMISSIONS = ['project.view'];

    public function schema(JsonSchema $schema): array
    {
        return ['key' => $schema->string()->description('CRM-12 or STORY-LOGIN-01.')->required()];
    }

    protected function run(Request $request): array
    {
        $key = $request->validate(['key' => ['required', 'string', 'max:120']])['key'];
        $project = $this->project();

        return Payload::ticketDetail(WorkItem::query()->forKey($project, $key)->firstOrFail(), $project, $this->user());
    }
}
