<?php

namespace App\Mcp\Tools;

use App\Models\WorkItem;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('tm_list_stories')]
#[Description('List the User Stories of this project (STORY-… codes) with how many requirements each one has.')]
#[IsReadOnly]
class ListStories extends TmTool
{
    public function schema(JsonSchema $schema): array
    {
        return ['module' => $schema->string()->description('Module prefix, for example LOGIN.')];
    }

    protected function run(Request $request): array
    {
        $module = $this->filters($request, ['module' => ['nullable', 'string', 'max:30']])['module'] ?? '';
        $project = $this->project();

        return ['stories' => WorkItem::query()->where('project_id', $project->id)->where('type', 'story')
            ->when($module !== '', fn ($q) => $q->whereIn('module_id', $project->modules()->reorder()->where('prefix', $module)->select('id')))
            ->withCount('requirements')->orderBy('number')->get()->map(fn (WorkItem $s) => [
                'code' => $s->external_code, 'ticket' => "{$project->code}-{$s->number}", 'title' => $s->title, 'status' => $s->status->value, 'requirements' => $s->requirements_count,
            ])->all()];
    }
}
