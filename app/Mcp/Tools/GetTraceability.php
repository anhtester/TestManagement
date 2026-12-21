<?php

namespace App\Mcp\Tools;

use App\Enums\Automation;
use App\Enums\RequirementStatus;
use App\Ingest\Message;
use App\Models\Requirement;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Collection;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('tm_get_traceability')]
#[Description('Coverage from requirement to test case to automation. Without module: one summary row per module. With module: every requirement in use, with its test cases and how many of them are marked for automation.')]
#[IsReadOnly]
class GetTraceability extends TmTool
{
    /** Cần xem được cả requirement lẫn test case: phần còn lại kiểm trong run() */
    protected const PERMISSIONS = ['test_case.view'];

    public function schema(JsonSchema $schema): array
    {
        return [
            'module' => $schema->string()->description('Module prefix, for example LOGIN.'),
            'only_gaps' => $schema->boolean()->description('true: only requirements without a test case in use.'),
        ];
    }

    protected function run(Request $request): array
    {
        $data = $request->validate(['module' => ['nullable', 'string', 'max:30'], 'only_gaps' => ['nullable', 'boolean']]);
        $project = $this->project();
        abort_unless($this->user()->canInProject($project, 'requirement.view'), 403, Message::get('denied', ['permission' => __('perm.requirement.view')]));

        $requirements = Requirement::query()->where('project_id', $project->id)->where('status', '!=', RequirementStatus::Deprecated)
            ->when($data['module'] ?? null, fn ($q, $module) => $q->whereIn('module_id', $project->modules()->reorder()->where('prefix', $module)->select('id')))
            ->with(['module', 'testCases' => fn ($q) => $q->where('is_deprecated', false)->select(['test_cases.id', 'tc_id', 'automation'])])
            ->orderByRaw('length(req_id)')->orderBy('req_id')->get(['id', 'module_id', 'req_id', 'title', 'status']);

        if (! isset($data['module'])) {
            return ['total' => $this->summary($requirements), 'modules' => $requirements->groupBy(fn (Requirement $r) => $r->module->prefix)->map(fn (Collection $rows) => $this->summary($rows))->all()];
        }

        $shown = ($data['only_gaps'] ?? false) ? $requirements->filter(fn (Requirement $r) => $r->testCases->isEmpty())->values() : $requirements;

        return [
            'module' => $data['module'],
            'total' => $this->summary($requirements),
            'requirements' => $shown->map(fn (Requirement $r) => [
                'req_id' => $r->req_id, 'title' => $r->title, 'status' => $r->status->value,
                'test_cases' => $r->testCases->pluck('tc_id')->sort()->values()->all(),
                'marked_for_automation' => $r->testCases->where('automation', Automation::Yes)->count(),
            ])->all(),
        ];
    }

    /**
     * @param  Collection<int, Requirement>  $rows
     * @return array{requirements: int, covered: int, with_automation: int}
     */
    private function summary(Collection $rows): array
    {
        return [
            'requirements' => $rows->count(),
            'covered' => $rows->filter(fn (Requirement $r) => $r->testCases->isNotEmpty())->count(),
            'with_automation' => $rows->filter(fn (Requirement $r) => $r->testCases->contains('automation', Automation::Yes))->count(),
        ];
    }
}
