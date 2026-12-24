<?php

namespace App\Mcp\Tools;

use App\Ingest\IdAllocator;
use App\Ingest\ReviewLimits;
use App\Models\Label;
use App\Models\Module;
use App\Models\TicketStatus;
use App\WorkItems\BugDefaults;
use App\WorkItems\Mentions;
use App\WorkItems\Statuses;
use App\WorkItems\TicketTypes;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('tm_list_modules')]
#[Description('List the modules of this project with their prefix, name, and counts. Start here: every requirement and test case ID contains a module prefix. Each module carries next_ids: the next free REQ, TC, AMB, RISK IDs, counting deleted ones; when you mint new IDs take the larger of these and the README.md catalog. Also returns the project code, the members, ticket types (including ones the project added), ticket statuses (Kanban columns; group done means closed) and labels to use in tickets, who receives new bugs of each module (bug_assignee) and their default priority (bug_priority; null means the priority of the test case), what this token may do, and the batch limits.')]
#[IsReadOnly]
class ListModules extends TmTool
{
    protected const PERMISSIONS = [];

    protected function run(Request $request): array
    {
        $project = $this->project();
        $token = $this->token();
        $members = Mentions::members($project);
        $assignees = (new BugDefaults($project))->assignees();

        return [
            'project' => ['code' => $project->code, 'name' => $project->name, 'namespace' => $project->namespace],
            'token' => ['can_write' => $token->can('write'), 'trusted' => $token->is_trusted, 'max_rows_per_batch' => config('ingest.api.max_rows'), 'approval_limits' => ReviewLimits::for($project)],
            // để giao việc và gắn nhãn cho ticket
            'members' => $members->pluck('name')->all(),
            'ticket_types' => TicketTypes::for($project)->options(),
            'ticket_statuses' => Statuses::for($project)->all->map(fn (TicketStatus $s) => ['key' => $s->key, 'name' => $s->label(), 'group' => $s->category])->values()->all(),
            'labels' => Label::query()->where('project_id', $project->id)->orderBy('name')->pluck('name')->all(),
            'bug_priority' => $project->bug_priority,
            'modules' => $project->modules()->withCount(['requirements', 'testCases'])->get()->map(fn (Module $m) => [
                'prefix' => $m->prefix, 'name' => $m->name, 'folder' => $m->folder, 'requirements' => $m->requirements_count, 'test_cases' => $m->test_cases_count,
                // bug mở không ghi assignee thì tự giao cho người này
                'bug_assignee' => $members->firstWhere('id', $assignees[$m->id] ?? null)?->name,
                'next_ids' => IdAllocator::all($m->setRelation('project', $project)),
            ])->all(),
        ];
    }
}
