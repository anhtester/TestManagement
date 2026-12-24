<?php

namespace App\Mcp\Tools;

use App\Enums\Priority;
use App\Ingest\Payload;
use App\Models\WorkItem;
use App\Queries\WorkItemQuery;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('tm_search_work_items')]
#[Description('Find tickets (epics, stories, tasks, subtasks, bugs) by words in the key, title, or description, and by type, status, priority, assignee, epic, or module. Use assignee me for the tickets of the token owner. Before opening a bug for a failed test, search with type bug, tc_id, and state open: if the same defect is already there, comment or record a retest instead.')]
#[IsReadOnly]
class SearchWorkItems extends TmTool
{
    protected const PERMISSIONS = ['project.view'];

    public function schema(JsonSchema $schema): array
    {
        return [
            'q' => $schema->string()->description('Words to find in the key, title, and description.'),
            'type' => $schema->string()->description('epic, story, task, subtask, bug, or a type the project added (key or name). task means plain tasks only.'),
            'status' => $schema->string()->description('Status key of the project, for example todo, in_progress, done; tm_list_modules returns the list. The default keys still work if the project removed that column.'),
            'priority' => $schema->string()->enum(Priority::class),
            'assignee' => $schema->string()->enum(['me', 'none']),
            'epic' => $schema->string()->description('The number in the epic key: 12 for CRM-12. Use none for tickets outside any epic.'),
            'module' => $schema->string()->description('Module prefix, for example LOGIN.'),
            'tc_id' => $schema->string()->description('Bugs found by this test case, for example CRM_LOGIN_TC_001.'),
            'req_id' => $schema->string()->description('Bugs of test cases linked to this requirement, for example REQ-LOGIN-01.'),
            'severity' => $schema->string()->enum(['critical', 'major', 'minor', 'trivial', 'none']),
            'state' => $schema->string()->enum(['open', 'closed']),
            'due' => $schema->string()->enum(['overdue'])->description('Only tickets past their due date and not done.'),
            'milestone' => $schema->string()->description('Release milestone slug, or none.'),
            'page' => $schema->integer()->min(1),
        ];
    }

    protected function run(Request $request): array
    {
        $project = $this->project();
        $page = WorkItemQuery::filtered($project, $this->user(), $this->filters($request, WorkItemQuery::rules($project)))
            ->with(Payload::TICKET_RELATIONS)->orderBy('number')->paginate(self::PER_PAGE, page: max(1, (int) $request->get('page', 1)));

        return $this->list($page, fn (WorkItem $item) => Payload::ticket($item, $project));
    }
}
