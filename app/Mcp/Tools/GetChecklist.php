<?php

namespace App\Mcp\Tools;

use App\Models\Checklist;
use App\Models\ChecklistItem;
use App\Models\ChecklistRun;
use App\Planning\ChecklistService;
use App\Queries\ProgressQuery;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('tm_get_checklist')]
#[Description('Checklists CL-… (smoke, post-hotfix, regression, release). Without code: the latest checklists with counts of the current state of their items. With code: every item with its key CL-…-NN, its current state (from the latest check of this checklist, or else from its test cases), and the latest checks. To create a checklist or record a check, send the checklist_*.md or execution_report.md file with tm_push_files.')]
#[IsReadOnly]
class GetChecklist extends TmTool
{
    protected const PERMISSIONS = ['test_case.view'];

    public function schema(JsonSchema $schema): array
    {
        return [
            'code' => $schema->string()->description('Checklist code, for example CL-smoke_20261222.'),
            'platform' => $schema->string()->enum(['web', 'mobile', 'api'])->description('When the same code exists on several platforms.'),
            'module' => $schema->string()->description('Module prefix, to filter, or when the same code exists in several modules.'),
        ];
    }

    protected function run(Request $request): array
    {
        $data = $request->validate(['code' => ['nullable', 'string', 'max:120'], 'platform' => ['nullable', 'in:web,mobile,api'], 'module' => ['nullable', 'string', 'max:30']]);
        $project = $this->project();
        $service = app(ChecklistService::class);
        $checklists = Checklist::query()->where('project_id', $project->id)
            ->when(($data['code'] ?? '') !== '', fn ($q) => $q->where('code', $data['code']))
            ->when(($data['platform'] ?? '') !== '', fn ($q) => $q->where('platform', $data['platform']))
            ->when(($data['module'] ?? '') !== '', fn ($q) => $q->whereHas('module', fn ($m) => $m->where('prefix', $data['module'])))
            ->with(['items', 'module', 'creator'])->latest('id')->limit(100)->get();
        $states = $service->states($project, $checklists);
        $props = fn (Checklist $c): array => [
            ...$c->only(['code', 'title', 'type']), 'platform' => $c->platform->value, 'module' => $c->module?->prefix,
            'creator' => $c->creator?->name, 'created_at' => $c->created_at?->toIso8601String(),
            'stats' => $c->items->reduce(function (array $stats, ChecklistItem $item) use ($states): array {
                $stats[$states[$item->id]['result'] ?? 'untested']++;

                return $stats;
            }, [...ProgressQuery::EMPTY, 'total' => $c->items->count()]),
        ];

        if (($data['code'] ?? '') === '') {
            return ['checklists' => $checklists->map($props)->all()];
        }

        abort_if($checklists->isEmpty(), 404, __('mcp.not_found'));

        if ($checklists->count() > 1) {
            return ['note' => 'Several checklists have this code. Call again with platform or module.', 'checklists' => $checklists->map($props)->all()];
        }

        $c = $checklists->first();
        $runs = $c->runs()->with('results')->orderByDesc('started_at')->orderByDesc('id')->limit(10)->get();

        return [
            'checklist' => [...$props($c), 'scope' => $c->scope],
            'items' => $c->items->map(fn (ChecklistItem $i) => [
                'key' => sprintf('%s-%02d', $c->code, $i->no), ...$i->only(['group_name', 'title', 'expected', 'priority', 'req_ids', 'tc_ids']),
                'state' => $states[$i->id]['result'] ?? 'untested', 'state_from' => $states[$i->id]['from'] ?? null,
            ])->all(),
            'checks' => $runs->map(fn (ChecklistRun $r) => [
                ...$r->only(['external_code', 'environment', 'build', 'status']), 'started_at' => $r->started_at?->toIso8601String(),
                'counts' => $r->results->countBy(fn ($x) => $x->result->value)->all(), 'untested' => $c->items->count() - $r->results->count(),
            ])->all(),
        ];
    }
}
