<?php

namespace App\Mcp\Tools;

use App\Enums\Platform;
use App\Enums\RequirementStatus;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('tm_push_requirements')]
#[Description('Create or update requirements, with their User Stories. The module comes from the ID, there is no module field. An existing REQ ID is updated and gets a new version; fields you leave out keep their value, null clears them. IDs never change and are never reused: continue from the highest number in the module. Rows are independent, one bad row does not stop the others. Never send real passwords or tokens.')]
#[IsIdempotent]
#[IsDestructive(false)]
class PushRequirements extends TmWriteTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'requirements' => $schema->array()->items($schema->object([
                'req_id' => $schema->string()->description('REQ-<MODULE>-<number>, for example REQ-LOGIN-01.')->required(),
                'title' => $schema->string()->description('Required for a new requirement.'),
                'description' => $schema->string()->nullable(),
                'acceptance_criteria' => $schema->string()->nullable()->description('Markdown. One criterion per line.'),
                'status' => $schema->string()->enum(RequirementStatus::class),
                'status_note' => $schema->string()->nullable(),
                'extra' => $schema->object()->description('Columns of the skills repo document that have no field here, as column name -> text, at most 20. Replaces the current set; leave it out to keep it.'),
                'source' => $schema->string()->nullable()->description('Where this requirement comes from: document, ticket, UI.'),
                'platforms' => $schema->array()->items($schema->string()->enum(Platform::class)),
                'story' => $schema->string()->nullable()->description('STORY-<MODULE>-<number> it belongs to.'),
            ])->withoutAdditionalProperties()),
            'stories' => $schema->array()->items($schema->object([
                'code' => $schema->string()->description('STORY-<MODULE>-<number>.')->required(),
                'title' => $schema->string()->required(),
            ])->withoutAdditionalProperties()),
            'modules' => $this->modules($schema),
            ...$this->common($schema),
        ];
    }

    protected function run(Request $request): array
    {
        return $this->push($request, ['requirements', 'stories', 'modules']);
    }
}
