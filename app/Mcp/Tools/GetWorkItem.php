<?php

namespace App\Mcp\Tools;

use App\Models\Requirement;
use App\Models\WorkItem;
use App\Queries\RequirementQuery;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('tm_get_work_item')]
#[Description('Get one User Story by its STORY code or ticket key (for example CRM-12), with its requirements and how many test cases in use cover each one.')]
#[IsReadOnly]
class GetWorkItem extends TmTool
{
    public function schema(JsonSchema $schema): array
    {
        return ['key' => $schema->string()->description('STORY-LOGIN-01 or CRM-12.')->required()];
    }

    protected function run(Request $request): array
    {
        $key = $request->validate(['key' => ['required', 'string', 'max:120']])['key'];
        $project = $this->project();
        $number = str_starts_with($key, $project->code.'-') ? substr($key, strlen($project->code) + 1) : '';

        $item = WorkItem::query()->where('project_id', $project->id)->where('type', 'story')
            ->where(fn ($q) => $q->where('external_code', $key)->when(ctype_digit($number), fn ($w) => $w->orWhere('number', (int) $number)))
            ->firstOrFail();

        return [
            'code' => $item->external_code, 'ticket' => "{$project->code}-{$item->number}", 'type' => $item->type, 'title' => $item->title,
            'description' => $item->description, 'status' => $item->status,
            'requirements' => $item->requirements()->withCount(['testCases' => RequirementQuery::inUse(...)])->orderBy('req_id')->get()->map(fn (Requirement $r) => [
                'req_id' => $r->req_id, 'title' => $r->title, 'status' => $r->status->value, 'test_cases' => $r->test_cases_count,
            ])->all(),
        ];
    }
}
