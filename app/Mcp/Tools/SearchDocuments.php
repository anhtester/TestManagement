<?php

namespace App\Mcp\Tools;

use App\Ingest\Payload;
use App\Models\ProjectDocument;
use App\Queries\DocumentQuery;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('tm_search_documents')]
#[Description('List documents of the project that are not data tables: test plans, user guides, discovery maps, analysis and review reports. Returns path and title only; read the text with tm_get_document.')]
#[IsReadOnly]
class SearchDocuments extends TmTool
{
    protected const PERMISSIONS = ['requirement.view'];

    public function schema(JsonSchema $schema): array
    {
        return [
            'q' => $schema->string()->description('Words to find in the title, path, or text.'),
            'module' => $schema->string()->description('Module prefix, for example LOGIN. Use - for documents of the whole project.'),
            'page' => $schema->integer()->min(1),
        ];
    }

    protected function run(Request $request): array
    {
        $page = DocumentQuery::page($this->pageRequest($request), $this->project(), $this->filters($request, DocumentQuery::rules()), self::PER_PAGE);
        $rows = ProjectDocument::query()->whereIn('id', $page->items())->with('module')->get(['id', 'path', 'title', 'module_id', 'version', 'updated_at'])->keyBy('id');

        return $this->list($page, fn (int $id) => Payload::document($rows[$id]));
    }
}
