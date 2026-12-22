<?php

namespace App\Http\Controllers\Projects;

use App\Models\ChangeRequest;
use App\Models\Milestone;
use App\Models\Module;
use App\Models\Project;
use App\Models\Requirement;
use App\Reports\DefectTrends;
use App\Reports\ReleaseRisk;
use App\Reports\TestSelection;
use App\Reports\Traceability;
use App\Support\Csv;
use App\Support\Search;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Truy vết và báo cáo (docs/PLAN.md mục 4, hạng mục 10): RTM, rủi ro release, xu hướng lỗi. Go / no-go nằm ở từng mốc release. */
class ReportController extends PlanController
{
    /** Ma trận truy vết: tổng hợp mọi module, hoặc chi tiết một module theo Story */
    public function traceability(Request $request, Project $project): Response
    {
        $this->authorizeReports($project);
        $filters = $this->filters($request);
        $rows = Traceability::requirements($project);
        $modules = $project->modules()->withCount(['testCases'])->get();
        $byModule = collect($rows)->groupBy('module_id');
        $module = $modules->firstWhere('prefix', $filters['module']);

        return Inertia::render('projects/reports/traceability', [
            ...$this->shared($request, $project), 'filters' => $filters,
            'overall' => Traceability::summary($rows),
            'summary' => $modules->map(fn (Module $m) => [
                'prefix' => $m->prefix, 'name' => $m->name, 'requirements' => $byModule->get($m->id, collect())->count(), 'cases' => (int) $m->getAttribute('test_cases_count'),
                ...Traceability::summary(array_values($byModule->get($m->id, collect())->all())),
            ]),
            'matrix' => $module === null ? null : array_values(array_filter($rows, fn (array $r) => $r['module_id'] === $module->id && $this->matches($r, $filters))),
        ]);
    }

    /** Xuất ma trận đang lọc ra CSV */
    public function export(Request $request, Project $project): StreamedResponse
    {
        $this->authorizeReports($project);
        $filters = $this->filters($request);
        $modules = $project->modules()->pluck('prefix', 'id');
        $rows = array_filter(Traceability::requirements($project), fn (array $r) => ($filters['module'] === '' || ($modules[$r['module_id']] ?? '') === $filters['module']) && $this->matches($r, $filters));
        $column = fn (string $key): string => __($key);

        return Csv::download("traceability_{$project->code}".($filters['module'] === '' ? '' : '_'.strtolower($filters['module'])).'_'.now()->format('Ymd').'.csv', [
            $column('assets.module'), 'Epic', 'Story', 'REQ ID', $column('audit.field.title'), $column('reports.coverage'), 'TC ID', $column('runs.last_result'), 'Bug',
        ], (function () use ($rows, $modules) {
            foreach ($rows as $r) {
                yield [
                    (string) ($modules[$r['module_id']] ?? ''), $r['epic'] === null ? '' : "{$r['epic']['key']} {$r['epic']['title']}", $r['story'] === null ? '' : ($r['story']['code'] ?? $r['story']['key']),
                    $r['key'], (string) $r['title'], __('reports.level.'.$r['coverage']), implode(', ', array_column($r['test_cases'], 'key')),
                    implode(', ', array_map(fn (array $c) => $c['key'].': '.__('runs.outcome.'.($c['result'] ?? 'untested')), $r['test_cases'])), implode(', ', array_column($r['open_bugs'], 'key')),
                ];
            }
        })());
    }

    public function risk(Request $request, Project $project): Response
    {
        $this->authorizeReports($project);
        $slug = (string) ($request->validate(['milestone' => ['nullable', 'string', 'max:60']])['milestone'] ?? '');
        $milestones = Milestone::query()->where('project_id', $project->id)->orderByDesc('id')->get();
        // mặc định xem theo mốc đang chạy; "all" là cả dự án
        $milestone = $slug === 'all' ? null : ($milestones->firstWhere('slug', $slug) ?? $milestones->firstWhere('status', 'active'));

        return Inertia::render('projects/reports/risk', [
            ...$this->shared($request, $project), 'units' => ReleaseRisk::build($project, $milestone), 'days' => ReleaseRisk::RECENT_DAYS,
            'milestone' => $milestone?->slug, 'milestones' => $milestones->map(fn (Milestone $m) => ['id' => $m->id, 'slug' => $m->slug, 'name' => $m->name]),
        ]);
    }

    public function trends(Request $request, Project $project): Response
    {
        $this->authorizeReports($project);

        return Inertia::render('projects/reports/trends', [
            ...$this->shared($request, $project), 'report' => DefectTrends::build($project),
            'limits' => ['bugs' => DefectTrends::MIN_BUGS, 'months' => DefectTrends::MIN_MONTHS, 'old' => DefectTrends::OLD_DAYS],
        ]);
    }

    /** Chọn test theo thay đổi và quỹ thời gian (thang điểm của repo skills); kết quả tạo thẳng thành lần chạy được */
    public function select(Request $request, Project $project): Response
    {
        $this->authorizeReports($project);
        $data = $request->validate([
            'change' => ['nullable', 'array', 'max:20'], 'change.*' => ['integer'],
            'req' => ['nullable', 'array', 'max:100'], 'req.*' => ['string', 'max:60'],
            'module' => ['nullable', 'array', 'max:50'], 'module.*' => ['string', 'max:30'],
            'platform' => ['nullable', Rule::in(['web', 'mobile', 'api'])],
            'budget' => ['nullable', 'numeric', 'min:1', 'max:100000'],
        ], [], ['budget' => __('reports.select_budget')]);
        $input = [
            'change' => array_values(array_map(intval(...), $data['change'] ?? [])), 'req' => array_values($data['req'] ?? []),
            'module' => array_values($data['module'] ?? []), 'platform' => $data['platform'] ?? '', 'budget' => isset($data['budget']) ? (float) $data['budget'] : null,
        ];
        $asked = $input['change'] !== [] || $input['req'] !== [] || $input['module'] !== [];

        return Inertia::render('projects/reports/select', [
            ...$this->shared($request, $project), 'input' => $input,
            'result' => $asked ? TestSelection::build($project, $input['change'], $input['req'], $input['module'], $input['platform'] ?: null, $input['budget']) : null,
            'changes' => fn () => ChangeRequest::query()->where('project_id', $project->id)->orderByDesc('id')->limit(200)->get(['id', 'code', 'title'])
                ->map(fn (ChangeRequest $c) => ['id' => $c->id, 'code' => $c->code, 'title' => $c->title])->all(),
            'modules' => fn () => $project->modules()->get(['prefix', 'name'])->map(fn (Module $m) => ['prefix' => $m->prefix, 'name' => $m->name])->all(),
            'requirements' => fn () => Requirement::query()->where('project_id', $project->id)->orderByRaw('length(req_id)')->orderBy('req_id')->get(['req_id', 'title'])
                ->map(fn (Requirement $r) => ['key' => $r->req_id, 'title' => $r->title])->all(),
            'defaultMinutes' => TestSelection::DEFAULT_MINUTES,
        ]);
    }

    /** Báo cáo đọc cả requirement lẫn kết quả chạy */
    private function authorizeReports(Project $project): void
    {
        $this->authorize('viewReports', $project);
    }

    /** @return array{module: string, coverage: string, q: string} */
    private function filters(Request $request): array
    {
        $data = $request->validate([
            'module' => ['nullable', 'string', 'max:30'], 'coverage' => ['nullable', Rule::in([...Traceability::COVERAGE, 'failing', 'bugs'])], 'q' => ['nullable', 'string', 'max:100'],
        ]);

        return ['module' => (string) ($data['module'] ?? ''), 'coverage' => (string) ($data['coverage'] ?? ''), 'q' => (string) ($data['q'] ?? '')];
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array{module: string, coverage: string, q: string}  $filters
     */
    private function matches(array $row, array $filters): bool
    {
        $fits = match ($filters['coverage']) {
            '' => true,
            'failing' => in_array('fail', array_column($row['test_cases'], 'result'), true),
            'bugs' => $row['open_bugs'] !== [],
            default => $row['coverage'] === $filters['coverage'],
        };

        return $fits && Search::matches(Search::words($filters['q']), $row['key'], $row['title'], $row['story']['title'] ?? null, $row['story']['code'] ?? null, implode(' ', array_column($row['test_cases'], 'key')));
    }
}
