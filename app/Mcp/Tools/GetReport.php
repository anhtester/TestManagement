<?php

namespace App\Mcp\Tools;

use App\Ingest\Message;
use App\Models\ChangeRequest;
use App\Models\TestRun;
use App\Reports\BugSummary;
use App\Reports\DefectTrends;
use App\Reports\RunComparison;
use App\Reports\TestSelection;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('tm_get_report')]
#[Description('Project reports, computed on current data with the scales of the skills repo. kind=defect_trends: bugs per month and module, clusters, test cases with many bugs. kind=bug_summary: bugs grouped by module, severity, status, assignee, test case or requirement. kind=compare_runs: what changed between run a and run b (regressed, fixed). kind=select_tests: regression tests picked for changed requirements, change requests, or modules within a time budget. For release go / no-go use tm_get_release_report.')]
#[IsReadOnly]
class GetReport extends TmTool
{
    protected const PERMISSIONS = ['test_case.view'];

    private const KINDS = ['defect_trends', 'bug_summary', 'compare_runs', 'select_tests'];

    public function schema(JsonSchema $schema): array
    {
        return [
            'kind' => $schema->string()->enum(self::KINDS)->required(),
            'by' => $schema->string()->enum(BugSummary::BY)->description('bug_summary: how to group. Default module.'),
            'open_only' => $schema->boolean()->description('bug_summary: only open bugs. Default true.'),
            'a' => $schema->string()->description('compare_runs: the earlier run key, for example CRM-R4. Left out: the previous run with test cases in common with b.'),
            'b' => $schema->string()->description('compare_runs: the later run key.'),
            'all' => $schema->boolean()->description('compare_runs: also list test cases whose result did not change.'),
            'change_requests' => $schema->array()->items($schema->string())->description('select_tests: change request codes.'),
            'req_ids' => $schema->array()->items($schema->string())->description('select_tests: changed requirements not in a change request.'),
            'modules' => $schema->array()->items($schema->string())->description('select_tests: module prefixes to include; with changes, they count as dependent modules.'),
            'platform' => $schema->string()->enum(['web', 'mobile', 'api'])->description('select_tests: one platform only.'),
            'budget' => $schema->number()->description('select_tests: time budget in minutes.'),
        ];
    }

    protected function run(Request $request): array
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(self::KINDS)], 'by' => ['nullable', Rule::in(BugSummary::BY)], 'open_only' => ['nullable', 'boolean'],
            'a' => ['nullable', 'string', 'max:120'], 'b' => ['nullable', 'string', 'max:120'], 'all' => ['nullable', 'boolean'],
            'change_requests' => ['nullable', 'array', 'max:20'], 'change_requests.*' => ['string', 'max:100'],
            'req_ids' => ['nullable', 'array', 'max:100'], 'req_ids.*' => ['string', 'max:60'],
            'modules' => ['nullable', 'array', 'max:50'], 'modules.*' => ['string', 'max:30'],
            'platform' => ['nullable', 'in:web,mobile,api'], 'budget' => ['nullable', 'numeric', 'min:1', 'max:100000'],
        ]);
        $project = $this->project();
        // như trên web: báo cáo đọc cả requirement lẫn kết quả chạy
        abort_unless($this->user()->canInProject($project, 'requirement.view'), 403, Message::get('denied', ['permission' => __('perm.requirement.view')]));

        return match ($data['kind']) {
            'defect_trends' => DefectTrends::build($project),
            'bug_summary' => BugSummary::build($project, $data['by'] ?? 'module', (bool) ($data['open_only'] ?? true)),
            'compare_runs' => $this->compare($data),
            default => $this->select($data),
        };
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function compare(array $data): array
    {
        $project = $this->project();
        abort_if(($data['b'] ?? '') === '', 422, __('validation.required', ['attribute' => 'b']));
        $b = TestRun::query()->forKey($project, $data['b'])->firstOrFail();
        $a = ($data['a'] ?? '') !== '' ? TestRun::query()->forKey($project, $data['a'])->firstOrFail()
            : TestRun::query()->where('project_id', $project->id)->where('number', '<', $b->number)
                ->whereHas('results', fn ($q) => $q->whereIn('test_case_id', $b->results()->select('test_case_id')))->orderByDesc('number')->first();
        abort_if($a === null, 404, __('mcp.not_found'));
        $result = RunComparison::build($a, $b);
        $key = fn (TestRun $r): string => $r->setRelation('project', $project)->key();

        return [
            'a' => $key($a), 'b' => $key($b), 'counts' => $result['counts'],
            'rows' => array_values(array_filter($result['rows'], fn (array $r) => ($data['all'] ?? false) || $r['change'] !== 'same')),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function select(array $data): array
    {
        $project = $this->project();
        $codes = array_values($data['change_requests'] ?? []);
        $changes = ChangeRequest::query()->where('project_id', $project->id)->whereIn('code', $codes)->get(['id', 'code']);
        $missing = array_diff($codes, $changes->pluck('code')->all());
        abort_if($missing !== [], 404, __('mcp.not_found').' '.implode(', ', $missing));
        abort_if($codes === [] && ($data['req_ids'] ?? []) === [] && ($data['modules'] ?? []) === [], 422, __('validation.required', ['attribute' => 'change_requests, req_ids, modules']));

        return TestSelection::build($project, array_values($changes->pluck('id')->map(fn ($id): int => (int) $id)->all()), array_values($data['req_ids'] ?? []),
            array_values($data['modules'] ?? []), $data['platform'] ?? null, isset($data['budget']) ? (float) $data['budget'] : null);
    }
}
