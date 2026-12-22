<?php

namespace App\Mcp\Tools;

use App\Enums\Platform;
use App\Ingest\PlanPushService;
use App\TestRuns\TestRunService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('tm_save_suite')]
#[Description('Create a saved test suite (regression, smoke…), or change the suite with that name. A suite covers one platform; tm_create_run with suite runs it. tc_ids replaces the whole list; add and remove change it one test case at a time. Deprecated test cases stay in the suite but are left out of runs.')]
#[IsIdempotent]
class SaveSuite extends TmPlanTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('Suite name, unique in the project, for example "Web regression".')->required(),
            'platform' => $schema->string()->enum(Platform::class)->description('Needed to create a suite. Cannot be changed later.'),
            'description' => $schema->string()->description('When to use this suite.'),
            'tc_ids' => $schema->array()->items($schema->string())->max(TestRunService::MAX_CASES)->description('The full list of test cases; replaces the current list.'),
            'add' => $schema->array()->items($schema->string())->description('Test cases to add.'),
            'remove' => $schema->array()->items($schema->string())->description('Test cases to take out.'),
            ...$this->common($schema),
        ];
    }

    protected function run(Request $request): array
    {
        return $this->write($request, fn (PlanPushService $push, array $fields, ?string $model, ?string $key) => $push->suite($this->project(), $this->token(), $this->user(), $fields, 'mcp', $model, $key));
    }
}
