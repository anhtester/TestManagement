<?php

namespace App\Http\Controllers\Projects;

use App\Models\ChangeRequest;
use App\Models\Milestone;
use App\Models\Module;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\TestRun;
use App\Queries\ResultScopes;
use App\Reports\BugSummary;
use App\Reports\DefectTrends;
use App\Reports\ReleaseRisk;
use App\Reports\RunComparison;
use App\Reports\TestSelection;
use App\Reports\Traceability;
use App\Support\Csv;
use App\Support\Search;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Truy vết và báo cáo (docs/PLAN.md mục 4, hạng mục 10): RTM, rủi ro release, xu hướng lỗi. Go / no-go nằm ở từng mốc release.
 *
 * @phpstan-import-type Row from Traceability
 */
class ReportController extends PlanController
{
    /** Ma trận truy vết: tổng hợp mọi module, hoặc chi tiết một module theo Story */
    public function traceability(Request $request, Project $project): Response
    {
        $this->authorizeReports($project);
        $filters = $this->filters($request);
        $rows = Traceability::requirements($project, null, $this->milestone($project, $filters), $filters['environment'] ?: null);
        $modules = $project->modules()->withCount(['testCases'])->get();
        $byModule = collect($rows)->groupBy('module_id');
        $module = $modules->firstWhere('prefix', $filters['module']);

        return Inertia::render('projects/reports/traceability', [
            ...$this->shared($request, $project), 'filters' => $filters,
            // lọc theo mốc release, môi trường (đợt 5, theo Xray): "đã chạy", "đạt" chỉ tính lần chạy thuộc mốc / môi trường đó
            'scopes' => fn () => ResultScopes::for($project),
            'overall' => Traceability::summary($rows),
            'summary' => $modules->map(fn (Module $m) => [
                'prefix' => $m->prefix, 'name' => $m->name, 'requirements' => $byModule->get($m->id, collect())->count(), 'cases' => (int) $m->getAttribute('test_cases_count'),
                ...Traceability::summary(array_values($byModule->get($m->id, collect())->all())),
            ]),
            // chưa chọn module mà đã lọc (bấm một con số của cả dự án) thì liệt kê requirement của mọi module
            'matrix' => $module === null && $filters['coverage'].$filters['q'] === '' ? null
                : array_values(array_filter($rows, fn (array $r) => ($module === null || $r['module_id'] === $module->id) && $this->matches($r, $filters))),
        ]);
    }

    /** Xuất ma trận đang lọc ra CSV */
    public function export(Request $request, Project $project): StreamedResponse
    {
        $this->authorizeReports($project);
        $filters = $this->filters($request);
        $modules = $project->modules()->pluck('prefix', 'id');
        $rows = array_filter(Traceability::requirements($project, null, $this->milestone($project, $filters), $filters['environment'] ?: null), fn (array $r) => ($filters['module'] === '' || ($modules[$r['module_id']] ?? '') === $filters['module']) && $this->matches($r, $filters));
        $column = fn (string $key): string => __($key);

        return Csv::download("traceability_{$project->code}".($filters['module'] === '' ? '' : '_'.strtolower($filters['module'])).'_'.now((string) config('app.local_timezone'))->format('Ymd').'.csv', [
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

    /**
     * So sánh hai lần chạy (đợt 5): a, b là mã lần chạy (CRM-R4) hoặc số. Mặc định chỉ hiện test case đổi kết quả.
     * Thiếu a thì lấy lần chạy cùng nền tảng ngay trước b.
     */
    public function compare(Request $request, Project $project): Response
    {
        $this->authorizeReports($project);
        $data = $request->validate(['a' => ['nullable', 'string', 'max:40'], 'b' => ['nullable', 'string', 'max:40'], 'show' => ['nullable', Rule::in(['all'])]]);
        $find = fn (?string $key): ?TestRun => $key === null || $key === '' ? null
            : TestRun::query()->where('project_id', $project->id)->where('number', (int) preg_replace('/^.*-R/i', '', $key))->first();
        $b = $find($data['b'] ?? null);
        $a = $find($data['a'] ?? null)
            // thiếu A: lần chạy trước gần nhất có chung test case với B (cùng nền tảng nhưng khác bộ test thì so cũng vô ích)
            ?? ($b === null ? null : TestRun::query()->where('project_id', $project->id)->where('number', '<', $b->number)
                ->whereHas('results', fn ($q) => $q->whereIn('test_case_id', $b->results()->select('test_case_id')))->orderByDesc('number')->first());
        $result = $a !== null && $b !== null ? RunComparison::build($a, $b) : null;
        $run = fn (?TestRun $r) => $r === null ? null : ['key' => $r->setRelation('project', $project)->key(), 'name' => $r->name, 'platform' => $r->platform->value, 'environment' => $r->environment];

        return Inertia::render('projects/reports/compare', [
            ...$this->shared($request, $project),
            'a' => $run($a), 'b' => $run($b), 'show' => $data['show'] ?? '',
            'counts' => $result['counts'] ?? null,
            'rows' => $result === null ? [] : array_values(array_filter($result['rows'], fn (array $r) => ($data['show'] ?? '') === 'all' || $r['change'] !== 'same')),
            'runs' => fn () => TestRun::query()->where('project_id', $project->id)->orderByDesc('number')->limit(300)->get(['id', 'number', 'name', 'platform', 'environment', 'project_id'])
                ->map(fn (TestRun $r) => ['value' => $r->setRelation('project', $project)->key(),
                    // tên tạo theo cấu hình đã có môi trường thì không ghi lặp
                    'label' => $r->key().' · '.$r->name.($r->environment && ! str_contains((string) $r->name, $r->environment) ? " · {$r->environment}" : '')])->all(),
        ]);
    }

    /** Tổng hợp bug (đợt 5): theo module, mức độ, trạng thái, người phụ trách, test case hoặc requirement */
    public function bugs(Request $request, Project $project): Response
    {
        $this->authorizeReports($project);
        $data = $request->validate(['by' => ['nullable', Rule::in(BugSummary::BY)], 'state' => ['nullable', Rule::in(['all'])]]);
        $by = $data['by'] ?? 'module';
        $state = $data['state'] ?? '';

        return Inertia::render('projects/reports/bugs', [
            ...$this->shared($request, $project), 'by' => $by, 'state' => $state, 'listed' => BugSummary::LISTED,
            ...BugSummary::build($project, $by, $state !== 'all'),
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
            'modules' => fn () => $project->modules()->has('testCases')->get(['prefix', 'name'])->map(fn (Module $m) => ['prefix' => $m->prefix, 'name' => $m->name])->all(),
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

    /** @return array{module: string, coverage: string, q: string, milestone: string, environment: string} */
    private function filters(Request $request): array
    {
        $data = $request->validate([
            'module' => ['nullable', 'string', 'max:30'], 'coverage' => ['nullable', Rule::in([...Traceability::COVERAGE, 'covered', 'failing', 'bugs', 'platform_gap', ...Traceability::METRICS, ...array_map(fn ($m) => "not_{$m}", Traceability::METRICS)])],
            'q' => ['nullable', 'string', 'max:100'], 'milestone' => ['nullable', 'string', 'max:120'], 'environment' => ['nullable', 'string', 'max:500'],
        ]);

        $value = fn (string $key): string => (string) ($data[$key] ?? '');

        return ['module' => $value('module'), 'coverage' => $value('coverage'), 'q' => $value('q'), 'milestone' => $value('milestone'), 'environment' => $value('environment')];
    }

    /**
     * Mốc release đang lọc; slug không có thì bỏ lọc
     *
     * @param  array<string, string>  $filters
     */
    private function milestone(Project $project, array $filters): ?Milestone
    {
        return $filters['milestone'] === '' ? null : Milestone::query()->where('project_id', $project->id)->where('slug', $filters['milestone'])->first();
    }

    /**
     * @param  Row  $row
     * @param  array<string, string>  $filters
     */
    private function matches(array $row, array $filters): bool
    {
        $fits = match ($filters['coverage']) {
            '' => true,
            'failing' => in_array('fail', array_column($row['test_cases'], 'result'), true),
            'bugs' => $row['open_bugs'] !== [],
            'covered' => in_array($row['coverage'], ['manual', 'partial', 'automated'], true),
            'platform_gap' => Traceability::missesPlatform($row),
            'tested', 'reviewed', 'executed', 'passed' => $row['coverage'] !== 'excluded' && $row['metrics'][$filters['coverage']],
            // chưa đạt một trong bốn chỉ số (loại trừ có căn cứ thì không tính)
            'not_tested', 'not_reviewed', 'not_executed', 'not_passed' => $row['coverage'] !== 'excluded' && ! $row['metrics'][substr($filters['coverage'], 4)],
            default => $row['coverage'] === $filters['coverage'],
        };

        return $fits && Search::matches(Search::words($filters['q']), $row['key'], $row['title'], $row['story']['title'] ?? null, $row['story']['code'] ?? null, implode(' ', array_column($row['test_cases'], 'key')));
    }
}
