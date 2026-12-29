<?php

namespace App\Mcp\Tools;

use App\Models\AgentJob;
use App\Runners\JobGateway;
use App\Runners\JobService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('tm_start_job')]
#[Description('Have the AI agent on a runner machine execute test cases of a run: it opens the browser or app, follows every step, and records the results in that run. Use it when you cannot run the tests yourself or want them to run in the background; it uses the AI account of the machine owner. Create the run first with tm_create_run. To run failures again, use cases=failed (works on a closed run too). Follow the job with tm_get_job.')]
class StartJob extends TmTool
{
    protected const ABILITY = 'write';

    protected const PERMISSIONS = ['runner.manage'];

    public function schema(JsonSchema $schema): array
    {
        return [
            'run' => $schema->string()->description('Run key such as CRM-R12, or a run_… code.')->required(),
            'cases' => $schema->string()->enum(JobService::SCOPES)->description('untested (default): test cases without a result. failed: Fail and Blocked. all: the whole run again.'),
            'tc_ids' => $schema->array()->items($schema->string())->description('Exactly these test cases of the run, even if they already have a result. Replaces cases.'),
            'runner_id' => $schema->integer()->description('From tm_list_runners. Leave out to use your own online machine.'),
            'agent' => $schema->string()->enum(array_keys((array) config('runner.agents')))->description('Leave out to use the first agent on that machine.'),
            'model' => $schema->string()->description('For claude-code: haiku, sonnet, or opus. Leave out for the default of that machine.'),
            'timeout_minutes' => $schema->integer()->enum((array) config('runner.timeouts')),
            'on_limit' => $schema->string()->enum(AgentJob::ON_LIMIT)->description('When the AI account runs out of quota. next (default): the rest continues on another agent or an API key machine you may use, as a new job (next in tm_get_job). stop: the job fails.'),
            'options' => $schema->object([
                'shared_environment' => $schema->string()->enum(['yes', 'no'])->description('yes (default): other people use this environment, so destructive test cases are skipped.'),
                'video' => $schema->string()->enum(['fail_only', 'yes', 'no']),
                'open_bugs' => $schema->string()->enum(['yes', 'no'])->description('yes (default): open a bug for each real failure that has none.'),
            ]),
        ];
    }

    protected function run(Request $request): array
    {
        abort_unless($this->user()->can('runJobs', $this->project()), 403);

        return JobGateway::present(app(JobGateway::class)->start($this->project(), $this->user(), array_filter($request->all(), fn ($value) => $value !== null)));
    }
}
