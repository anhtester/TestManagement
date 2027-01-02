<?php

namespace App\Mcp\Tools;

use App\Enums\Platform;
use App\Enums\RequirementStatus;
use App\Models\Requirement;
use App\Queries\RequirementQuery;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('tm_search_requirements')]
#[Description('Search requirements by ID or title (accents are ignored). Returns short rows; use tm_get_requirement for the full text.')]
#[IsReadOnly]
class SearchRequirements extends TmTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'q' => $schema->string()->description('Words to find in the REQ ID and title.'),
            'module' => $schema->string()->description('Module prefix, for example LOGIN.'),
            'status' => $schema->string()->enum(RequirementStatus::class),
            'platform' => $schema->string()->enum(Platform::class),
            'covered' => $schema->string()->enum(['yes', 'no'])->description('no: requirements without any test case in use. Deprecated and unverified ones are left out unless you also filter by status.'),
            'page' => $schema->integer()->min(1),
        ];
    }

    protected function run(Request $request): array
    {
        $page = RequirementQuery::page($this->pageRequest($request), $this->project(), $this->filters($request, RequirementQuery::rules()), self::PER_PAGE);
        $rows = Requirement::query()->whereIn('id', $page->items())->with(['module', 'story'])->withCount(['testCases' => RequirementQuery::inUse(...)])->get()->keyBy('id');

        return $this->list($page, fn (int $id) => [
            'req_id' => $rows[$id]->req_id, 'module' => $rows[$id]->module->prefix, 'title' => $rows[$id]->title, 'status' => $rows[$id]->status->value,
            'platforms' => $rows[$id]->platforms ?? [], 'story' => $rows[$id]->story?->external_code, 'test_cases' => $rows[$id]->test_cases_count,
        ]);
    }
}
