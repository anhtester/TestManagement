<?php

namespace App\Mcp\Tools;

use App\Runners\JobGateway;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('tm_get_job')]
#[Description('Status of one runner job: queued, running, done, failed, or cancelled, with the test cases still left. Results are in the test run (tm_get_run). A test case takes minutes: wait at least a minute between checks. If next is set, the AI account ran out of quota and that job continues the rest: follow it instead.')]
#[IsReadOnly]
class GetJob extends TmTool
{
    protected const PERMISSIONS = ['test_case.view'];

    public function schema(JsonSchema $schema): array
    {
        return ['job' => $schema->string()->description('Job key such as CRM-J5.')->required()];
    }

    protected function run(Request $request): array
    {
        return JobGateway::present(app(JobGateway::class)->find($this->project(), $request->validate(['job' => ['required', 'string', 'max:40']])['job']));
    }
}
