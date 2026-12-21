<?php

namespace App\Mcp\Tools;

use App\Ingest\Payload;
use App\Models\IngestBatch;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('tm_get_batch')]
#[Description('Get the status of a batch this token wrote, with the result of every row. Use it to check whether a pending batch was approved or rejected.')]
#[IsReadOnly]
class GetBatch extends TmTool
{
    protected const PERMISSIONS = [];

    public function schema(JsonSchema $schema): array
    {
        return ['batch' => $schema->string()->description('The batch code returned by a push or trash tool.')->required()];
    }

    protected function run(Request $request): array
    {
        $code = $request->validate(['batch' => ['required', 'string', 'max:40']])['batch'];

        return Payload::batch(IngestBatch::query()->where('project_id', $this->project()->id)->where('token_id', $this->token()->id)->where('code', $code)->firstOrFail());
    }
}
