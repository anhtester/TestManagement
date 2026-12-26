<?php

namespace App\Mcp\Tools;

use App\Ingest\Payload;
use App\Models\TestRun;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('tm_get_run')]
#[Description('Get one test run with the result of every test case in it. Use only untested to see what is left (only job: what the current runner job still has to run), then tm_get_testcase for the steps.')]
#[IsReadOnly]
class GetRun extends TmTool
{
    protected const PERMISSIONS = ['test_case.view'];

    public function schema(JsonSchema $schema): array
    {
        return [
            'run' => $schema->string()->description('Run key such as CRM-R12, or a run_… code.')->required(),
            'only' => $schema->string()->enum(['untested', 'pass', 'fail', 'blocked', 'skipped', 'job']),
        ];
    }

    protected function run(Request $request): array
    {
        $data = $request->validate(['run' => ['required', 'string', 'max:120'], 'only' => ['nullable', 'in:untested,pass,fail,blocked,skipped,job']]);

        $only = $data['only'] ?? null;
        $job = $this->token()->kind === 'job' ? $this->token()->job : null;
        abort_if($only === 'job' && $job === null, 422, __('mcp.not_in_job'));

        return Payload::runDetail(TestRun::query()->forKey($this->project(), $data['run'])->firstOrFail(), $this->project(), $only, $only === 'job' ? $job->pendingResultIds() : null);
    }
}
