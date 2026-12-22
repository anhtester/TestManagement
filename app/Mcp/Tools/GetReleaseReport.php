<?php

namespace App\Mcp\Tools;

use App\Ingest\Message;
use App\Models\Milestone;
use App\Reports\ReleaseReport;
use App\Reports\ReleaseRisk;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('tm_get_release_report')]
#[Description('Go / no-go figures of a release milestone: exit criteria with actual values, results per module and platform, untested areas, open bugs, coverage, automation, checklists, and risk scores. Each test case counts with its latest result in the milestone; the pass rate is pass / (pass + fail + blocked), untested ones are counted apart. Without milestone: the list of milestones. This is a recommendation; a person decides.')]
#[IsReadOnly]
class GetReleaseReport extends TmTool
{
    protected const PERMISSIONS = ['test_case.view'];

    public function schema(JsonSchema $schema): array
    {
        return ['milestone' => $schema->string()->description('Milestone code, for example release_2.0.')];
    }

    protected function run(Request $request): array
    {
        $data = $request->validate(['milestone' => ['nullable', 'string', 'max:60']]);
        $project = $this->project();
        abort_unless($this->user()->canInProject($project, 'requirement.view'), 403, Message::get('denied', ['permission' => __('perm.requirement.view')]));
        $props = fn (Milestone $m): array => [
            ...$m->only(['slug', 'name', 'version', 'status', 'decision', 'decision_note']), 'starts_on' => $m->starts_on?->format('Y-m-d'), 'due_on' => $m->due_on?->format('Y-m-d'),
        ];

        if (($data['milestone'] ?? '') === '') {
            return ['milestones' => Milestone::query()->where('project_id', $project->id)->orderByDesc('id')->get()->map($props)->all()];
        }

        $milestone = Milestone::query()->where('project_id', $project->id)->where('slug', $data['milestone'])->firstOrFail();

        return ['milestone' => $props($milestone), 'report' => ReleaseReport::build($project, $milestone), 'risk' => ReleaseRisk::build($project, $milestone)];
    }
}
