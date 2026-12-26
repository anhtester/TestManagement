<?php

namespace App\Mcp\Tools;

use App\Runners\JobGateway;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('tm_list_runners')]
#[Description('Machines that can run test cases with an AI agent, with their state, agents, and mobile devices. state must be online for a job to start right away; a job given to an offline runner waits.')]
#[IsReadOnly]
class ListRunners extends TmTool
{
    protected const PERMISSIONS = ['runner.manage'];

    protected function run(Request $request): array
    {
        abort_unless($this->user()->can('runJobs', $this->project()), 403);

        return ['runners' => app(JobGateway::class)->runners($this->project(), $this->user())];
    }
}
