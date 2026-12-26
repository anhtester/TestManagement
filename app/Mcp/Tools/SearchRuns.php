<?php

namespace App\Mcp\Tools;

use App\Enums\Platform;
use App\Ingest\Payload;
use App\Models\TestRun;
use App\Queries\TestRunQuery;
use App\TestRuns\TestRunService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('tm_search_runs')]
#[Description('List test runs, newest first, with how many test cases passed, failed, were blocked or skipped, and are still untested. Search here for an open run before you create a new one.')]
#[IsReadOnly]
class SearchRuns extends TmTool
{
    protected const PERMISSIONS = ['test_case.view'];

    public function schema(JsonSchema $schema): array
    {
        return [
            'q' => $schema->string()->description('Words to find in the name, key, environment, or build.'),
            'platform' => $schema->string()->enum(Platform::class),
            'status' => $schema->string()->enum(['open', 'done']),
            'module' => $schema->string()->description('Module prefix, for example LOGIN.'),
            'result' => $schema->string()->enum(['fail', 'blocked', 'untested'])->description('Only runs that contain at least one such result.'),
            'page' => $schema->integer()->min(1),
        ];
    }

    protected function run(Request $request): array
    {
        $project = $this->project();
        $page = TestRunQuery::filtered($project, $this->filters($request, TestRunQuery::rules()))->with('module')->latest('id')
            ->paginate(self::PER_PAGE, page: max(1, (int) $request->get('page', 1)));
        $stats = TestRunService::stats(array_values(array_map(fn (TestRun $r) => $r->id, $page->items())));

        return $this->list($page, fn (TestRun $r) => [...Payload::run($r, $project), 'stats' => $stats[$r->id]]);
    }
}
