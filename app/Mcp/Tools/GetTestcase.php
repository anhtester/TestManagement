<?php

namespace App\Mcp\Tools;

use App\Ingest\Payload;
use App\Models\TestCase;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('tm_get_testcase')]
#[Description('Get up to 20 test cases in full: pre-condition, steps, test data, expected result, tags, and version.')]
#[IsReadOnly]
class GetTestcase extends TmTool
{
    protected const PERMISSIONS = ['test_case.view'];

    public function schema(JsonSchema $schema): array
    {
        return ['tc_ids' => $schema->array()->items($schema->string())->min(1)->max(20)->description('For example ["CRM_LOGIN_TC_001"].')->required()];
    }

    protected function run(Request $request): array
    {
        $ids = $request->validate(['tc_ids' => ['required', 'array', 'min:1', 'max:20'], 'tc_ids.*' => ['string', 'max:60']])['tc_ids'];
        $found = TestCase::query()->where('project_id', $this->project()->id)->whereIn('tc_id', $ids)->with('module')->orderBy('tc_id')->get();

        return ['items' => $found->map(fn (TestCase $t) => Payload::testCase($t))->all(), 'not_found' => array_values(array_diff($ids, $found->pluck('tc_id')->all()))];
    }
}
