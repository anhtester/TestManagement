<?php

namespace App\Mcp\Tools;

use App\Enums\Platform;
use App\Ingest\RunPushService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('tm_create_run')]
#[Description('Create a test run for one platform. Choose the test cases with tc_ids, a saved suite, or filter, or leave them all out and add test cases by reporting results. Give milestone so the run counts in that release report. The key of the new run comes back in results. For several platforms or environments, create one run each. Then run the test cases yourself, or hand the run to a runner with tm_start_job.')]
class CreateRun extends TmRunTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('What is being run, for example "Login · Smoke".')->required(),
            'platform' => $schema->string()->enum(Platform::class)->required(),
            'module' => $schema->string()->description('Module prefix, when the run covers one module. A label only: it does not pick test cases (use filter.module for that).'),
            'milestone' => $schema->string()->description('Release milestone code, for example release_2.0. tm_get_release_report lists them.'),
            'environment' => $schema->string()->description('For example the URL under test.'),
            'build' => $schema->string()->description('Build or version under test.'),
            'device' => $schema->string()->description('Browser or device.'),
            'note' => $schema->string()->description('Markdown. Scope, accounts (never passwords), and anything the reader needs.'),
            'tc_ids' => $schema->array()->items($schema->string())->description('Exact list of test cases.'),
            'suite' => $schema->string()->description('Name of a saved test suite of the same platform; takes its test cases in use. tm_get_suite lists them. Ignored when tc_ids is given.'),
            'filter' => $schema->object([
                'module' => $schema->string(), 'priority' => $schema->string()->enum(['critical', 'high', 'medium', 'low']),
                'tag' => $schema->string()->description('For example @Smoke.'), 'round' => $schema->string()->enum(['V1', 'V2', 'V3', 'V4']),
                'automation' => $schema->string()->enum(['yes', 'partial', 'no']),
                'result' => $schema->string()->enum(['pass', 'fail', 'blocked', 'skipped', 'untested'])->description('Latest result of the test case: fail makes a run of everything that is failing now.'),
            ])->description('Take every test case in use that matches. Ignored when tc_ids or suite is given.'),
            ...$this->common($schema),
        ];
    }

    protected function run(Request $request): array
    {
        $fields = array_filter(Arr::except($request->all(), ['model', 'idempotency_key']), fn ($value) => $value !== null);

        return $this->write($request, fn (RunPushService $push, ?string $model, ?string $key) => $push->create($this->project(), $this->token(), $this->user(), $fields, 'mcp', $model, $key));
    }
}
