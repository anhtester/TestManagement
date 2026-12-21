<?php

namespace App\Mcp\Tools;

use App\Http\Controllers\Api\AutomationController;
use App\Queries\AutomationQuery;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('tm_search_automation')]
#[Description('Automation status of test cases, computed from CI results: automated (a script reported this TC ID), planned (marked for automation, no script yet), or manual. Use flaky=yes for unstable scripts and last=fail for failing ones.')]
#[IsReadOnly]
class SearchAutomation extends TmTool
{
    protected const PERMISSIONS = ['test_case.view'];

    public function schema(JsonSchema $schema): array
    {
        return [
            'kind' => $schema->string()->enum(AutomationQuery::KINDS),
            'flaky' => $schema->string()->enum(['yes'])->description('Only unstable test cases.'),
            'last' => $schema->string()->enum(['pass', 'fail', 'skipped'])->description('Latest CI result.'),
            'module' => $schema->string()->description('Module prefix, for example LOGIN.'),
            'platform' => $schema->string()->enum(['web', 'mobile', 'api']),
            'q' => $schema->string()->description('Words to find in the TC ID or scenario.'),
            'page' => $schema->integer(),
        ];
    }

    protected function run(Request $request): array
    {
        $project = $this->project();
        $found = AutomationQuery::cases($project, $this->filters($request, AutomationQuery::caseRules()));
        $page = AutomationQuery::paginate($found['rows'], max(1, (int) $request->get('page', 1)), self::PER_PAGE, '/');

        return ['summary' => $found['summary'], ...$this->list($page, fn (array $row) => AutomationController::caseRow($project, $row))];
    }
}
