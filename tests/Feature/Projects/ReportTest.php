<?php

namespace Tests\Feature\Projects;

use App\Automation\AutomationService;
use App\Automation\ReportFile;
use App\Enums\Platform;
use App\Models\ChangeRequest;
use App\Models\Checklist;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\TestCase as TestCaseModel;
use App\Models\User;
use App\Models\WorkItem;
use App\Reports\DefectTrends;
use App\Reports\ReleaseRisk;
use App\Reports\TestTrends;
use App\Reports\Traceability;
use App\TestRuns\TestRunService;
use App\WorkItems\Statuses;
use App\WorkItems\WorkItemService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Truy vết, rủi ro release, xu hướng lỗi: đúng thang và ngưỡng của repo skills. */
class ReportTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private Project $project;

    private User $qa;

    private int $moduleId;

    /** @var array<int, int> */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = $this->project();
        $this->qa = $this->member($this->project, ['qa']);
        $this->moduleId = $this->project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập'])->id;
        $base = ['project_id' => $this->project->id, 'module_id' => $this->moduleId];

        foreach ([1 => 'active', 2 => 'active', 3 => 'active', 4 => 'active', 5 => 'deprecated'] as $n => $status) {
            (new Requirement($base))->applyVersioned(['req_id' => "REQ-LOGIN-0{$n}", 'title' => "Yêu cầu {$n}", 'status' => $status, 'platforms' => ['web']], 'upload');
        }

        foreach ([1 => 1, 2 => 2, 3 => 2] as $n => $req) {
            $case = new TestCaseModel($base);
            $case->applyVersioned(['tc_id' => "CRM_LOGIN_TC_00{$n}", 'platform' => 'web', 'scenario' => "Kịch bản {$n}", 'req_ids' => ["REQ-LOGIN-0{$req}"], 'risk_level' => $n === 1 ? 'high' : 'low'], 'upload');
            $case->requirements()->sync([Requirement::where('req_id', "REQ-LOGIN-0{$req}")->sole()->id]);
            $this->ids[$n] = $case->id;
        }
    }

    /** @param  list<string>  $results  kết quả của một test case qua các lần chạy, cũ trước */
    private function results(int $n, array $results): void
    {
        $service = app(TestRunService::class);

        foreach ($results as $i => $result) {
            $run = $service->create($this->project, $this->qa, ['name' => 'R', 'platform' => Platform::Web], [$this->ids[$n]]);
            $service->record($run->results()->sole()->setRelation('run', $run), $this->qa, ['result' => $result], ['source' => 'web', 'executed_at' => now()->subDays(20 - $i)]);
        }
    }

    /** @param  array<string, mixed>  $data */
    private function bug(array $data): void
    {
        app(WorkItemService::class)->create($this->project, $this->qa, ['type' => 'bug', 'title' => 'Lỗi', 'platform' => 'web', ...$data]);
    }

    /** Đợt 5: bốn chỉ số requirement, cộng dồn, lọc theo môi trường và mốc release */
    public function test_four_metrics_and_scope_by_environment_and_milestone()
    {
        TestCaseModel::whereIn('id', [$this->ids[2], $this->ids[3]])->update(['review_status' => 'approved']);
        $service = app(TestRunService::class);
        $staging = $service->create($this->project, $this->qa, ['name' => 'Staging', 'platform' => Platform::Web, 'environment' => 'Staging'], [$this->ids[2], $this->ids[3]]);
        foreach ($staging->results as $result) {
            $service->record($result->setRelation('run', $staging), $this->qa, ['result' => 'pass']);
        }
        $this->results(1, ['fail']);

        $metrics = fn (string $query) => $this->actingAs($this->qa)->get("/projects/CRM/reports{$query}")->viewData('page')['props']['overall']['metrics'];
        // REQ-01: có TC chưa duyệt, đã chạy, fail · REQ-02: đủ cả bốn · REQ-03, 04: chưa có TC · REQ-05 loại trừ
        $this->assertSame(['tested' => 2, 'reviewed' => 1, 'executed' => 2, 'passed' => 1], $metrics(''));
        $this->assertSame(['tested' => 2, 'reviewed' => 1, 'executed' => 1, 'passed' => 1], $metrics('?environment=Staging'));
        $this->get('/projects/CRM/reports')->assertInertia(fn ($p) => $p->where('scopes.environments', ['Staging']));

        // mốc chưa có lần chạy nào: chưa chạy, chưa đạt
        Milestone::create(['project_id' => $this->project->id, 'slug' => 'r2', 'name' => 'R2', 'status' => 'active', 'starts_on' => now()->addDays(5)]);
        $this->assertSame(['tested' => 2, 'reviewed' => 1, 'executed' => 0, 'passed' => 0], $metrics('?milestone=r2'));

        // xem requirement chưa đạt, theo từng REQ
        $this->get('/projects/CRM/reports?module=LOGIN&coverage=not_passed')->assertInertia(fn ($p) => $p->where('matrix', fn ($rows) => collect($rows)->pluck('key')->all() === ['REQ-LOGIN-01', 'REQ-LOGIN-03', 'REQ-LOGIN-04']));
        $this->get('/projects/CRM/reports?module=LOGIN')->assertInertia(fn ($p) => $p->where('matrix.1.metrics', ['tested' => true, 'reviewed' => true, 'executed' => true, 'passed' => true]));
    }

    /** Đợt 5: so sánh hai lần chạy */
    public function test_two_runs_compare_case_by_case()
    {
        $service = app(TestRunService::class);
        $run = function (array $results) use ($service) {
            $r = $service->create($this->project, $this->qa, ['name' => 'R', 'platform' => Platform::Web], array_map(fn ($n) => $this->ids[$n], array_keys($results)));
            foreach ($r->results as $res) {
                $service->record($res->setRelation('run', $r), $this->qa, ['result' => $results[array_search($res->test_case_id, $this->ids, true)]]);
            }

            return $r;
        };
        $run([1 => 'pass', 2 => 'fail']);
        $run([1 => 'fail', 2 => 'pass', 3 => 'pass']);

        $this->actingAs($this->qa)->get('/projects/CRM/reports/compare?b=CRM-R2')->assertInertia(fn ($p) => $p->component('projects/reports/compare')
            ->where('a.key', 'CRM-R1')->where('b.key', 'CRM-R2') // thiếu A thì lấy lần chạy liền trước cùng nền tảng
            ->where('counts', ['regressed' => 1, 'fixed' => 1, 'changed' => 0, 'same' => 0, 'only_a' => 0, 'only_b' => 1])
            ->where('rows.0', ['key' => 'CRM_LOGIN_TC_001', 'title' => 'Kịch bản 1', 'module' => 'LOGIN', 'a' => 'pass', 'b' => 'fail', 'change' => 'regressed'])
            ->where('rows.2.a', false));
        $this->get('/projects/CRM/reports/compare?a=CRM-R2&b=1')->assertInertia(fn ($p) => $p->where('counts.only_a', 1)->where('counts.fixed', 1));
    }

    /** Đợt 5: tổng hợp bug theo nhóm */
    public function test_bug_summary_groups_by_module_severity_and_requirement()
    {
        $this->bug(['severity' => 'critical', 'test_case_id' => $this->ids[1]]);
        $this->bug(['severity' => 'major', 'test_case_id' => $this->ids[2]]);
        $this->bug(['severity' => 'minor', 'test_case_id' => $this->ids[3]]);
        WorkItem::query()->where('number', 3)->update(['status' => Statuses::for($this->project)->closed()]);
        $page = fn (string $query) => $this->actingAs($this->qa)->get("/projects/CRM/reports/bugs{$query}")->viewData('page')['props'];

        $module = $page('');
        $this->assertSame(['total' => 3, 'open' => 2, 'closed' => 1], array_intersect_key($module['totals'], ['total' => 1, 'open' => 1, 'closed' => 1]));
        $this->assertSame([['LOGIN', 2, 1, 1]], array_map(fn ($g) => [$g['key'], $g['open'], $g['severity']['critical'], $g['severity']['major']], $module['groups']));

        $this->assertSame(['critical', 'major', 'minor'], array_column($page('?by=severity&state=all')['groups'], 'key'));
        // bug của TC_002, TC_003 cùng truy về REQ-LOGIN-02
        $requirements = $page('?by=requirement&state=all')['groups'];
        $this->assertSame([['REQ-LOGIN-02', 2, 1], ['REQ-LOGIN-01', 1, 1]], array_map(fn ($g) => [$g['key'], $g['total'], $g['open']], $requirements));
        $this->get('/projects/CRM/reports/bugs?by=khac')->assertSessionHasErrors('by');
    }

    public function test_coverage_levels_follow_the_skills_repo()
    {
        Checklist::create(['project_id' => $this->project->id, 'code' => 'CL-smoke_20261222', 'platform' => 'web', 'type' => 'smoke', 'title' => 'S'])->items()->create(['no' => 1, 'title' => 'x', 'req_ids' => ['REQ-LOGIN-03']]);
        $file = (string) tempnam(sys_get_temp_dir(), 'tm');
        file_put_contents($file, '<testsuite><testcase name="CRM_LOGIN_TC_001"/><testcase name="CRM_LOGIN_TC_002"/></testsuite>');
        app(AutomationService::class)->store($this->project, $this->qa, new ReportFile($file, 'r.xml', 'CRM'), []);
        unlink($file);
        $this->results(2, ['fail']);
        $this->bug(['severity' => 'major', 'test_case_id' => $this->ids[2]]);

        $rows = Traceability::requirements($this->project);
        $this->assertSame(['automated', 'partial', 'checklist', 'none', 'excluded'], array_column($rows, 'coverage'));
        $this->assertSame(['CRM-1'], array_column($rows[1]['open_bugs'], 'key'));
        $summary = Traceability::summary($rows);
        $this->assertSame([4, 2, 3, 2, 1], [$summary['in_scope'], $summary['covered'], $summary['cases'], $summary['automated'], $summary['results']['fail']]);

        $this->actingAs($this->qa)->get('/projects/CRM/reports')->assertInertia(fn ($p) => $p->where('overall.covered', 2)->where('matrix', null));
        $this->get('/projects/CRM/reports?module=LOGIN&coverage=none')->assertInertia(fn ($p) => $p->has('matrix', 1)->where('matrix.0.key', 'REQ-LOGIN-04'));
        $csv = $this->get('/projects/CRM/reports/traceability.csv?module=LOGIN')->assertOk()->streamedContent();
        $this->assertStringContainsString('REQ-LOGIN-02', $csv);
        $this->assertStringContainsString('CRM_LOGIN_TC_002: Fail', $csv);
    }

    public function test_reports_need_both_view_permissions()
    {
        $this->actingAs(User::factory()->create())->get('/projects/CRM/reports')->assertForbidden();
        $this->actingAs($this->member($this->project, ['developer']))->get('/projects/CRM/reports/risk')->assertOk();
    }

    public function test_risk_score_uses_the_published_scale()
    {
        // chưa có gì chạy: I = 2, G = 3, B = 1 (1/3 test case High)
        [$unit] = ReleaseRisk::build($this->project, null);
        $this->assertSame(['C' => 0, 'D' => 0, 'I' => 2, 'G' => 3, 'B' => 1], $unit['factors']);
        $this->assertSame([6.2, 'low', true], [$unit['score'], $unit['level'], $unit['no_data']]);

        foreach ([1, 2, 3] as $n) {
            $this->results($n, ['pass']);
        }

        $this->bug(['severity' => 'major', 'module_id' => $this->moduleId]);
        $change = ChangeRequest::create(['project_id' => $this->project->id, 'module_id' => $this->moduleId, 'code' => 'X-1', 'title' => 'x', 'changed_on' => now()->subDays(3)]);
        $change->requirements()->createMany([['req_key' => 'REQ-LOGIN-01', 'kind' => 'changed'], ['req_key' => 'REQ-LOGIN-04', 'kind' => 'added']]);
        [$unit] = ReleaseRisk::build($this->project, null);
        // 2 REQ đổi → C 1; Major 3 điểm → D 2; mọi thứ đã chạy nhưng REQ-04 đổi mà chưa có test case → G 2
        $this->assertSame(['C' => 1, 'D' => 2, 'I' => 0, 'G' => 2, 'B' => 1], $unit['factors']);

        $this->bug(['severity' => 'critical', 'module_id' => $this->moduleId]);
        [$unit] = ReleaseRisk::build($this->project, null);
        $this->assertSame(['high', true], [$unit['level'], $unit['forced']]); // còn lỗi Critical thì ít nhất là cao

        // mốc bắt đầu sau ngày đổi: thay đổi cũ không tính
        $milestone = Milestone::create(['project_id' => $this->project->id, 'slug' => 'r1', 'name' => 'R1', 'status' => 'active', 'starts_on' => now()->addDay(), 'scope' => [['module_id' => $this->moduleId, 'platform' => 'web'], ['module_id' => $this->moduleId, 'platform' => 'api']]]);
        $units = collect(ReleaseRisk::build($this->project, $milestone))->keyBy('platform');
        $this->assertSame([0, 'high', 3], [$units['web']['factors']['C'], $units['api']['level'], $units['api']['factors']['G']]);
        $this->actingAs($this->qa)->get('/projects/CRM/reports/risk')->assertInertia(fn ($p) => $p->where('milestone', 'r1'));
    }

    public function test_result_trends_match_the_skills_definitions()
    {
        $kind = fn (string ...$oldestFirst) => TestTrends::kind(array_reverse($oldestFirst));
        $this->assertSame('new_fail', $kind('pass', 'fail'));
        $this->assertSame('repeated', $kind('fail', 'fail'));
        $this->assertSame('fail_once', $kind('fail'));
        $this->assertSame('flip', $kind('pass', 'fail', 'pass'));
        $this->assertSame('fixed', $kind('fail', 'pass'));
        $this->assertSame('blocked', $kind('pass', 'blocked'));
        $this->assertSame('stable', $kind('pass', 'pass'));
    }

    public function test_defect_trends_warn_about_small_samples_and_group_bugs()
    {
        $this->results(2, ['pass', 'fail']);
        $this->results(1, ['fail', 'fail']);
        $this->bug(['severity' => 'major', 'test_case_id' => $this->ids[2], 'found_on' => now()->subDays(40)->format('Y-m-d')]);
        $this->bug(['severity' => 'minor', 'test_case_id' => $this->ids[3], 'found_on' => now()->format('Y-m-d')]);
        $this->bug(['severity' => 'minor', 'status' => 'done', 'resolution' => 'duplicate']);

        $report = DefectTrends::build($this->project);
        $this->assertSame([2, 2, false], [$report['total'], $report['open'], $report['enough']]);
        $this->assertEquals([4, 1], [$report['modules'][0]['points'], $report['modules'][0]['old']]);
        $this->assertSame(['REQ-LOGIN-02', 2], [$report['clusters'][0]['key'], count($report['clusters'][0]['bugs'])]);
        $this->assertSame([['CRM_LOGIN_TC_002', 'new_fail', 1], ['CRM_LOGIN_TC_001', 'repeated', 0]], array_map(fn ($c) => [$c['key'], $c['kind'], count($c['bugs'])], $report['cases']));
        $this->assertSame(2, array_sum(array_column($report['months'], 'found')));
        $this->actingAs($this->qa)->get('/projects/CRM/reports/trends')->assertInertia(fn ($p) => $p->where('report.total', 2));
    }

    public function test_more_bugs_do_not_mean_more_queries()
    {
        Milestone::create(['project_id' => $this->project->id, 'slug' => 'r1', 'name' => 'R1', 'status' => 'active']);
        $this->results(1, ['fail']);
        $count = function (string $path): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->qa)->get($path)->assertOk();

            return count(DB::getQueryLog());
        };
        $paths = ['/dashboard', '/projects/CRM/plans', '/projects/CRM/plans/r1', '/projects/CRM/reports/trends'];
        $this->bug(['test_case_id' => $this->ids[1], 'severity' => 'major']);
        array_map($count, $paths); // lần đầu còn nạp quyền, cài đặt vào bộ nhớ đệm
        $before = array_map($count, $paths);

        foreach (range(1, 8) as $n) {
            $this->bug(['test_case_id' => $this->ids[1], 'severity' => 'major', 'title' => "Lỗi {$n}"]);
        }

        $this->assertSame($before, array_map($count, $paths));
    }

    public function test_agents_read_the_release_report()
    {
        Milestone::create(['project_id' => $this->project->id, 'slug' => 'release_1.0', 'name' => 'Release 1.0', 'status' => 'active']);
        $this->results(1, ['pass']);
        $token = (string) $this->actingAs($this->qa)->postJson('/projects/CRM/tokens', ['name' => 'A', 'write' => false, 'days' => 30])->json('token');
        $this->app['auth']->forgetGuards();
        $call = fn (string $tool, array $arguments = []) => json_decode((string) $this->withToken($token)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => (object) $arguments]],
            ['Accept' => 'application/json, text/event-stream'])->assertOk()->json('result.content.0.text'), true);
        $this->assertSame('release_1.0', $call('tm_get_release_report')['milestones'][0]['slug']);
        $report = $call('tm_get_release_report', ['milestone' => 'release_1.0'])['report'];
        $this->assertSame([1, 2, 'go'], [$report['total']['pass'], $report['total']['untested'], $report['recommendation']]);
        $this->assertSame(['none' => 2, 'manual' => 2], array_filter($call('tm_get_traceability', ['module' => 'LOGIN'])['total']['coverage'], fn ($n, $k) => $n > 0 && $k !== 'excluded', ARRAY_FILTER_USE_BOTH));
    }
}
