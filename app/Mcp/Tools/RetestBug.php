<?php

namespace App\Mcp\Tools;

use App\Enums\RetestResult;
use App\Ingest\TicketPushService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('tm_retest_bug')]
#[Description('Record a retest of a bug. fixed closes it; not_fixed and partial send it back to To Do; cannot_verify changes nothing. Use fixed only after running the original steps and seeing the expected result.')]
class RetestBug extends TmTicketTool
{
    protected const PERMISSIONS = ['bug.close'];

    public function schema(JsonSchema $schema): array
    {
        return [
            'key' => $schema->string()->description('Bug key such as CRM-12, or a BUG_… code.')->required(),
            'result' => $schema->string()->enum(RetestResult::class)->required(),
            'build' => $schema->string()->description('Build or version you retested.'),
            'note' => $schema->string()->description('Markdown. What you saw.'),
            'run' => $schema->string()->description('Run where you retested it: CRM-R12 or a run_… code.'),
            ...$this->common($schema),
        ];
    }

    protected function run(Request $request): array
    {
        $item = $this->item($request);
        $this->ensureJobBug($item->key());
        $fields = array_filter(Arr::except($request->all(), ['key', 'model', 'idempotency_key']), fn ($value) => $value !== null);

        return $this->write($request, fn (TicketPushService $push, ?string $model, ?string $key) => $push->retest($this->project(), $this->token(), $this->user(), $item, $fields, 'mcp', $model, $key));
    }
}
