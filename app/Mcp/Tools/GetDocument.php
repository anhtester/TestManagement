<?php

namespace App\Mcp\Tools;

use App\Ingest\Payload;
use App\Models\ProjectDocument;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('tm_get_document')]
#[Description('Read one document as Markdown. A long document comes in parts: when next_offset is not null, call again with that offset.')]
#[IsReadOnly]
class GetDocument extends TmTool
{
    protected const PERMISSIONS = ['requirement.view'];

    /** Số ký tự mỗi lần: nội dung đi qua ngữ cảnh của model */
    private const PART = 40_000;

    public function schema(JsonSchema $schema): array
    {
        return [
            'path' => $schema->string()->description('Path from tm_search_documents, for example docs/user-guides/login/user_guide_login.md.')->required(),
            'offset' => $schema->integer()->min(0)->description('Where to start, in characters. Default 0.'),
        ];
    }

    protected function run(Request $request): array
    {
        $data = $request->validate(['path' => ['required', 'string', 'max:255'], 'offset' => ['nullable', 'integer', 'min:0']]);
        $document = ProjectDocument::query()->where('project_id', $this->project()->id)->where('path', $data['path'])->with('module')->firstOrFail();
        $offset = (int) ($data['offset'] ?? 0);
        $text = (string) $document->content;

        return [
            ...Payload::document($document),
            'content' => mb_substr($text, $offset, self::PART),
            'next_offset' => mb_strlen($text) > $offset + self::PART ? $offset + self::PART : null,
        ];
    }
}
