<?php

namespace App\Mcp\Tools;

use App\Enums\Automation;
use App\Enums\Platform;
use App\Enums\Priority;
use App\Enums\RiskLevel;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('tm_push_testcases')]
#[Description('Create or update test cases. The module comes from the ID, there is no module field. An existing TC ID is updated and gets a new version; fields you leave out keep their value, null clears them. IDs never change and are never reused: continue from the highest number in the module. Android and iOS are platform mobile with tag @Android or @iOS. Never send real passwords or tokens.')]
#[IsIdempotent]
#[IsDestructive(false)]
class PushTestcases extends TmWriteTool
{
    protected const PERMISSIONS = ['test_case.import'];

    public function schema(JsonSchema $schema): array
    {
        return [
            'test_cases' => $schema->array()->items($schema->object([
                'tc_id' => $schema->string()->description('<PROJECT>_<MODULE>_TC_<number>, for example CRM_LOGIN_TC_001.')->required(),
                'platform' => $schema->string()->enum(Platform::class)->description('Required for a new test case.'),
                'scenario' => $schema->string()->description('Required for a new test case.'),
                'req_ids' => $schema->array()->items($schema->string())->description('Requirements this test case covers.'),
                'pre_condition' => $schema->string()->nullable(),
                'steps' => $schema->string()->nullable()->description('Markdown. One numbered step per line.'),
                'test_data' => $schema->string()->nullable(),
                'expected_result' => $schema->string()->nullable(),
                'risk_level' => $schema->string()->enum(RiskLevel::class),
                'priority' => $schema->string()->enum(Priority::class),
                'automation' => $schema->string()->enum(Automation::class),
                'auto_type' => $schema->string()->max(10)->nullable()->description('UI, API, or N/A.'),
                'tags' => $schema->array()->items($schema->string())->description('Full list of tags, each starting with @. Replaces the current list.'),
                'group_code' => $schema->string()->max(10)->nullable()->description('Short group letter, for example A.'),
                'group_name' => $schema->string()->max(255)->nullable()->description('Name of the group, for example Input validation.'),
                'round' => $schema->string()->enum(['V1', 'V2', 'V3', 'V4']),
                'extra' => $schema->object()->description('Columns of the skills repo document that have no field here, as column name -> text, at most 20. Replaces the current set; leave it out to keep it.'),
            ])->withoutAdditionalProperties())->required(),
            'modules' => $this->modules($schema),
            ...$this->common($schema),
        ];
    }

    protected function run(Request $request): array
    {
        return $this->push($request, ['test_cases', 'modules']);
    }
}
