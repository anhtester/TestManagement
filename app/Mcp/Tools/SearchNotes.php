<?php

namespace App\Mcp\Tools;

use App\Enums\NoteLevel;
use App\Enums\NoteStatus;
use App\Ingest\Payload;
use App\Models\ModuleNote;
use App\Queries\NoteQuery;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('tm_search_notes')]
#[Description('List open questions (AMB) or risks (RISK) of the project in full. Use kind ambiguity with status open to see what still needs an answer from the PO or BA.')]
#[IsReadOnly]
class SearchNotes extends TmTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'kind' => $schema->string()->enum(ModuleNote::KINDS)->required(),
            'q' => $schema->string()->description('Words to find in the ID and the question or risk name.'),
            'module' => $schema->string()->description('Module prefix, for example LOGIN.'),
            'status' => $schema->string()->enum(NoteStatus::class)->description('Ambiguities only.'),
            'level' => $schema->string()->enum(NoteLevel::class)->description('Ambiguities only.'),
            'page' => $schema->integer()->min(1),
        ];
    }

    protected function run(Request $request): array
    {
        $kind = $request->validate(['kind' => ['required', 'in:'.implode(',', ModuleNote::KINDS)]])['kind'];
        $page = NoteQuery::page($this->pageRequest($request), $this->project(), $kind, $this->filters($request, NoteQuery::rules()), self::PER_PAGE);
        $rows = ModuleNote::query()->whereIn('id', $page->items())->with('module')->get()->keyBy('id');

        return $this->list($page, fn (int $id) => Payload::note($rows[$id]));
    }
}
