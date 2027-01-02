<?php

namespace App\Mcp\Tools;

use App\Models\TestCase;
use App\Models\TestSuite;
use App\Queries\LatestResults;
use App\Queries\ProgressQuery;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('tm_get_suite')]
#[Description('Saved test suites (regression, smoke…). Without name: every suite with the latest result counts of its test cases. With name: its test cases and the latest result of each. Run a suite with tm_create_run suite.')]
#[IsReadOnly]
class GetSuite extends TmTool
{
    protected const PERMISSIONS = ['test_case.view'];

    public function schema(JsonSchema $schema): array
    {
        return ['name' => $schema->string()->description('Suite name.')];
    }

    protected function run(Request $request): array
    {
        $data = $request->validate(['name' => ['nullable', 'string', 'max:255']]);
        $project = $this->project();
        $suites = TestSuite::query()->where('project_id', $project->id)->when(($data['name'] ?? '') !== '', fn ($q) => $q->where('name', $data['name']))
            ->with(['creator', 'testCases' => fn ($q) => $q->orderByRaw('length(tc_id)')->orderBy('tc_id')])->orderBy('name')->get();
        $latest = $suites->isEmpty() ? collect() : LatestResults::for($project, array_values($suites->flatMap->testCases->pluck('id')->map(fn ($id): int => (int) $id)->unique()->all()));
        $props = function (TestSuite $s) use ($latest): array {
            $stats = ProgressQuery::EMPTY;

            foreach ($s->testCases->where('is_deprecated', false)->where('platform', $s->platform) as $case) {
                $stats[$latest->get($case->id)->result ?? 'untested']++;
                $stats['total']++;
            }

            return [
                ...$s->only(['name', 'description']), 'platform' => $s->platform->value, 'creator' => $s->creator?->name,
                'updated_at' => $s->updated_at?->toIso8601String(), 'stats' => $stats,
            ];
        };

        if (($data['name'] ?? '') === '') {
            return ['suites' => $suites->map($props)->all()];
        }

        $suite = $suites->first() ?? abort(404, __('mcp.not_found'));

        return [
            'suite' => $props($suite),
            'test_cases' => $suite->testCases->map(fn (TestCase $c) => [
                'tc_id' => $c->tc_id, 'scenario' => $c->scenario, 'priority' => $c->priority?->value, 'deprecated' => $c->is_deprecated,
                'last' => $latest->get($c->id)?->result, 'last_run' => $latest->get($c->id)?->run_number === null ? null : $project->code.'-R'.$latest->get($c->id)->run_number,
            ])->all(),
        ];
    }
}
