<?php

namespace App\Mcp\Tools;

use App\Enums\Platform;
use App\Ingest\PlanPushService;
use App\Models\Milestone;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('tm_save_milestone')]
#[Description('Create a release milestone, or change the milestone with that code. Fields you leave out keep their value. Exit criteria keep the default thresholds or what a person set on the web. Only a person decides go / no-go. Link runs to it with tm_create_run milestone.')]
#[IsIdempotent]
class SaveMilestone extends TmPlanTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'milestone' => $schema->string()->description('Milestone code: lowercase letters, digits, and . _ - only, for example release_2.0. Never change it.')->required(),
            'name' => $schema->string()->description('Needed to create, for example "Release 2.0".'),
            'version' => $schema->string(),
            'status' => $schema->string()->enum(Milestone::STATUSES)->description('planned when new.'),
            'starts_on' => $schema->string()->description('yyyy-mm-dd'),
            'due_on' => $schema->string()->description('yyyy-mm-dd, not before starts_on.'),
            'description' => $schema->string()->description('Markdown.'),
            'objectives' => $schema->string()->description('Markdown: what this release must prove.'),
            'out_of_scope' => $schema->string()->description('Markdown: what is not tested, and why.'),
            'scope' => $schema->array()->items($schema->object([
                'module' => $schema->string()->description('Module prefix.')->required(),
                'platform' => $schema->string()->enum(Platform::class)->required(),
            ]))->description('Modules and platforms the release covers; replaces the current scope. Empty: the whole project.'),
            ...$this->common($schema),
        ];
    }

    protected function run(Request $request): array
    {
        return $this->write($request, fn (PlanPushService $push, array $fields, ?string $model, ?string $key) => $push->milestone($this->project(), $this->token(), $this->user(), $fields, 'mcp', $model, $key));
    }
}
