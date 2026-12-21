<?php

namespace App\Mcp\Tools;

use App\Models\TestCase;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('tm_deprecate_testcases')]
#[Description('Mark test cases as no longer used by adding the @Deprecated tag. Their content and history stay. This is the normal way to retire a test case. Large batches wait for a Project Manager.')]
#[IsIdempotent]
#[IsDestructive]
class DeprecateTestcases extends TmWriteTool
{
    protected const PERMISSIONS = ['test_case.import'];

    public function schema(JsonSchema $schema): array
    {
        return ['tc_ids' => $schema->array()->items($schema->string())->min(1)->required(), ...$this->common($schema)];
    }

    protected function run(Request $request): array
    {
        $data = $request->validate(['tc_ids' => ['required', 'array', 'min:1', 'max:'.config('ingest.api.max_rows')], 'tc_ids.*' => ['string', 'max:60'], 'model' => ['nullable', 'string', 'max:100']]);
        $found = TestCase::query()->where('project_id', $this->project()->id)->whereIn('tc_id', $data['tc_ids'])->orderBy('tc_id')->get();
        $missing = array_values(array_diff($data['tc_ids'], $found->pluck('tc_id')->all()));
        abort_if($found->isEmpty(), 404, __('mcp.not_found'));

        $result = $this->pushPayload([
            ...(isset($data['model']) ? ['model' => $data['model']] : []),
            'test_cases' => $found->map(fn (TestCase $t) => ['tc_id' => $t->tc_id, 'tags' => array_values(array_unique([...($t->tags ?? []), '@Deprecated']))])->values()->all(),
        ], $this->key($request));

        return $missing === [] ? $result : [...$result, 'not_found' => $missing];
    }
}
