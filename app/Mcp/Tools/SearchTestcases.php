<?php

namespace App\Mcp\Tools;

use App\Enums\Automation;
use App\Enums\Platform;
use App\Enums\Priority;
use App\Models\TestCase;
use App\Queries\TestCaseQuery;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('tm_search_testcases')]
#[Description('Search test cases by ID, scenario, group, tag, or REQ ID (accents are ignored). Returns short rows; use tm_get_testcase for steps and expected results. Deprecated test cases are left out unless state is set.')]
#[IsReadOnly]
class SearchTestcases extends TmTool
{
    protected const PERMISSIONS = ['test_case.view'];

    public function schema(JsonSchema $schema): array
    {
        return [
            'q' => $schema->string()->description('Words to find, for example REQ-LOGIN-01 or a phrase from the scenario.'),
            'module' => $schema->string()->description('Module prefix, for example LOGIN.'),
            'platform' => $schema->string()->enum(Platform::class),
            'priority' => $schema->string()->enum(Priority::class),
            'automation' => $schema->string()->enum(Automation::class),
            'tag' => $schema->string()->description('Exact tag, for example @Smoke.'),
            'round' => $schema->string()->enum(['V1', 'V2', 'V3', 'V4']),
            'state' => $schema->string()->enum(['active', 'deprecated', 'all'])->description('Default: active.'),
            'review' => $schema->string()->enum(['draft', 'in_review', 'approved'])->description('Review status.'),
            'flag' => $schema->string()->enum(['review'])->description('review: only test cases an open change request asks to update.'),
            'risk' => $schema->string()->enum(['critical', 'high', 'medium', 'low', 'serious'])->description('serious: High or Critical.'),
            'result' => $schema->string()->enum(TestCaseQuery::RESULTS)->description('Latest manual result; untested means never run.'),
            'milestone' => $schema->string()->description('With result: only count runs of this release milestone (slug).'),
            'script' => $schema->string()->enum(['yes', 'no'])->description('yes: an automation script has reported this test case.'),
            'linked' => $schema->string()->enum(['yes', 'no'])->description('yes: linked to at least one requirement.'),
            'req_id' => $schema->string()->description('Test cases linked to exactly this requirement, for example REQ-LOGIN-01.'),
            'req_module' => $schema->string()->description('Test cases linked to a requirement of this module prefix, even when the test case itself belongs to another module.'),
            'page' => $schema->integer()->min(1),
        ];
    }

    protected function run(Request $request): array
    {
        $filters = $this->filters($request, [...TestCaseQuery::rules(), 'state' => ['nullable', 'in:active,deprecated,all']]) + ['state' => 'active'];
        $filters['state'] = $filters['state'] === 'all' ? '' : $filters['state'];
        $page = TestCaseQuery::page($this->pageRequest($request), $this->project(), $filters, self::PER_PAGE);
        $rows = TestCase::query()->whereIn('id', $page->items())->with('module')->get()->keyBy('id');

        return $this->list($page, fn (int $id) => [
            'tc_id' => $rows[$id]->tc_id, 'module' => $rows[$id]->module->prefix, 'platform' => $rows[$id]->platform->value, 'scenario' => $rows[$id]->scenario,
            'priority' => $rows[$id]->priority?->value, 'automation' => $rows[$id]->automation?->value, 'req_ids' => $rows[$id]->req_ids ?? [], 'tags' => $rows[$id]->tags ?? [],
        ]);
    }
}
