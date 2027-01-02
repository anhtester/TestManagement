<?php

namespace App\Mcp\Tools;

use App\Ingest\Payload;
use App\Models\Requirement;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('tm_get_requirement')]
#[Description('Get the full text of up to 20 requirements: description, acceptance criteria, User Story, version, and the test cases that cover each one.')]
#[IsReadOnly]
class GetRequirement extends TmTool
{
    public function schema(JsonSchema $schema): array
    {
        return ['req_ids' => $schema->array()->items($schema->string())->min(1)->max(20)->description('For example ["REQ-LOGIN-01"].')->required()];
    }

    protected function run(Request $request): array
    {
        $ids = $request->validate(['req_ids' => ['required', 'array', 'min:1', 'max:20'], 'req_ids.*' => ['string', 'max:60']])['req_ids'];
        $found = Requirement::query()->where('project_id', $this->project()->id)->whereIn('req_id', $ids)->with(['module', 'story', 'testCases' => fn ($q) => $q->where('is_deprecated', false)])->orderBy('req_id')->get();
        $showCases = $this->user()->canInProject($this->project(), 'test_case.view');

        return [
            'items' => $found->map(fn (Requirement $r) => [
                ...Payload::requirement($r), ...($showCases ? ['test_cases' => $r->testCases->pluck('tc_id')->sort()->values()->all()] : []),
            ])->all(),
            'not_found' => array_values(array_diff($ids, $found->pluck('req_id')->all())),
        ];
    }
}
