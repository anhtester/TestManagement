<?php

namespace Tests\Feature\Projects;

use App\Automation\AutomationService;
use App\Automation\ReportFile;
use App\Models\IngestBatch;
use App\Models\Milestone;
use App\Models\ModuleNote;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\TestCase as TestCaseModel;
use App\Models\TestSuite;
use App\Models\User;
use App\Models\WorkItem;
use App\Reports\ReleaseReport;
use App\TestRuns\TestRunService;
use App\WorkItems\WorkItemService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Mỗi con số ở Tổng quan và Báo cáo mở một danh sách: số dòng của danh sách phải bằng đúng con số đó. */
class ReportNumbersTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private Project $project;

    private User $pm;

    /** @var array<string, TestCaseModel> */
    private array $cases = [];

    /**
     * Hai module, hai nền tảng, đủ các ca dễ lệch: test case Deprecated có kết quả và có script, requirement Deprecated, test case
     * không gắn requirement, bug trùng, bug đã đóng, bug không ghi module, không ghi nền tảng, không có mức độ.
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-23 03:00:00');
        $this->project = $this->project();
        $this->pm = $this->member($this->project, ['project_manager']);
        $modules = ['LOGIN' => $this->project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập'])->id, 'CART' => $this->project->modules()->create(['prefix' => 'CART', 'name' => 'Giỏ hàng'])->id];

        foreach (['LOGIN-01' => ['active', ['web', 'mobile']], 'LOGIN-02' => ['active', ['web']], 'LOGIN-03' => ['deprecated', ['web']], 'LOGIN-04' => ['unverified', ['web']], 'CART-01' => ['changed', ['web', 'api']], 'CART-02' => ['active', ['api']]] as $key => [$status, $platforms]) {
            (new Requirement(['project_id' => $this->project->id, 'module_id' => $modules[strtok($key, '-')]]))->applyVersioned(['req_id' => "REQ-{$key}", 'title' => $key, 'status' => $status, 'platforms' => $platforms], 'upload');
        }

        // mã => [nền tảng, requirement, risk, trạng thái duyệt]
        $rows = [
            'LOGIN_TC_001' => ['web', ['LOGIN-01'], 'high', 'approved'], 'LOGIN_TC_002' => ['web', ['LOGIN-01', 'LOGIN-02'], 'critical', 'draft'], 'LOGIN_TC_003' => ['mobile', ['LOGIN-03'], 'low', 'draft'],
            'LOGIN_TC_004' => ['web', [], 'high', 'draft'], 'LOGIN_TC_005' => ['web', ['LOGIN-02'], 'high', 'draft'], 'CART_TC_001' => ['web', ['CART-01'], 'low', 'approved'], 'CART_TC_002' => ['web', ['CART-01', 'LOGIN-01'], 'medium', 'approved'],
        ];

        foreach ($rows as $key => [$platform, $requirements, $risk, $review]) {
            $case = new TestCaseModel(['project_id' => $this->project->id, 'module_id' => $modules[strtok($key, '_')]]);
            $case->applyVersioned(['tc_id' => "CRM_{$key}", 'platform' => $platform, 'scenario' => $key, 'req_ids' => array_map(fn ($r) => "REQ-{$r}", $requirements), 'risk_level' => $risk], 'upload');
            $case->requirements()->sync(Requirement::whereIn('req_id', $case->req_ids ?? [])->pluck('id'));
            $case->update(['review_status' => $review]);
            $this->cases[$key] = $case;
        }

        $milestone = Milestone::create(['project_id' => $this->project->id, 'slug' => 'v1', 'name' => 'V1', 'status' => 'active']);
        $this->results('LOGIN_TC_001', ['pass', 'fail']);
        $this->results('LOGIN_TC_002', ['fail', 'pass', 'fail'], $milestone, 'Staging');
        $this->results('LOGIN_TC_003', ['skipped']);
        $this->results('LOGIN_TC_005', ['pass']);
        $this->results('CART_TC_001', ['pass', 'blocked'], $milestone);
        $this->results('CART_TC_002', ['fail', 'skipped']);
        $this->cases['LOGIN_TC_005']->update(['is_deprecated' => true]);

        $path = (string) tempnam(sys_get_temp_dir(), 'tm');
        file_put_contents($path, '<testsuites><testsuite name="s" timestamp="2026-12-20T01:00:00">'.implode('', array_map(fn ($k) => "<testcase name=\"CRM_{$k}\"/>", ['LOGIN_TC_001', 'LOGIN_TC_004', 'LOGIN_TC_005', 'CART_TC_001'])).'</testsuite></testsuites>');
        app(AutomationService::class)->store($this->project, $this->pm, new ReportFile($path, 'r.xml', 'CRM'), []);
        unlink($path);

        $suite = TestSuite::create(['project_id' => $this->project->id, 'name' => 'Smoke', 'platform' => 'web']);
        $suite->testCases()->sync([$this->cases['LOGIN_TC_001']->id, $this->cases['LOGIN_TC_005']->id, $this->cases['CART_TC_001']->id]);

        $this->bug(['severity' => 'critical', 'tc_id' => 'LOGIN_TC_001', 'found_on' => '2026-10-05']);
        $this->bug(['severity' => 'major', 'tc_id' => 'LOGIN_TC_002', 'found_on' => '2026-11-30'], ['module_id' => null], ['platform' => null]);
        $this->bug(['severity' => 'minor', 'tc_id' => 'LOGIN_TC_004', 'found_on' => '2026-12-01'], ['status' => 'done', 'resolved_at' => '2026-12-10 05:00:00']);
        $this->bug(['severity' => 'minor', 'found_on' => '2026-12-01'], ['status' => 'done', 'resolved_at' => '2026-12-11 05:00:00'], ['resolution' => 'duplicate']);
        $this->bug([], ['module_id' => null], ['severity' => null, 'platform' => null]);
        $this->bug(['severity' => 'trivial', 'module' => 'CART', 'found_on' => '2026-11-23']);
        WorkItem::where('number', 1)->sole()->retests()->create(['result' => 'not_fixed', 'retested_on' => '2026-11-01', 'tester_id' => $this->pm->id]);
        $this->actingAs($this->pm);
    }

    /** @param  list<string>  $results  cũ trước */
    private function results(string $case, array $results, ?Milestone $milestone = null, ?string $environment = null): void
    {
        $service = app(TestRunService::class);

        foreach ($results as $i => $result) {
            $run = $service->create($this->project, $this->pm, ['name' => 'R', 'platform' => $this->cases[$case]->platform, 'milestone_id' => $milestone?->id, 'environment' => $environment], [$this->cases[$case]->id]);
            $service->record($run->results()->sole()->setRelation('run', $run), $this->pm, ['result' => $result], ['source' => 'web', 'executed_at' => now()->subDays(20 - $i)]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $item
     * @param  array<string, mixed>  $detail
     */
    private function bug(array $data, array $item = [], array $detail = []): void
    {
        $data = ['type' => 'bug', 'title' => 'Lỗi', 'platform' => 'web', ...$data];
        $data['test_case_id'] = isset($data['tc_id']) ? $this->cases[$data['tc_id']]->id : null;
        $data['module_id'] = isset($data['module']) ? $this->project->modules()->where('prefix', $data['module'])->value('id') : ($data['test_case_id'] ? $this->cases[$data['tc_id']]->module_id : null);
        $bug = app(WorkItemService::class)->create($this->project, $this->pm, array_diff_key($data, ['tc_id' => 0, 'module' => 0]));
        $item === [] || WorkItem::whereKey($bug->id)->toBase()->update($item);
        $detail === [] || $bug->bug()->toBase()->update($detail);
    }

    /** @return array<string, mixed> */
    private function props(string $path): array
    {
        return json_decode((string) json_encode($this->get("/projects/CRM/{$path}")->assertOk()->viewData('page')['props']), true);
    }

    /** @param  array<string, string|null>  $filters */
    private function same(int $number, string $list, array $filters): void
    {
        $url = $list.'?'.http_build_query(array_filter($filters));
        $props = $this->props($url);
        $rows = match ($list) {
            'reports' => count($props['matrix']), 'automation/cases' => $props['cases']['total'], default => $props['items']['total']
        };
        $this->assertSame($number, $rows, $url);
    }

    public function test_the_overview_numbers()
    {
        ['progress' => $progress, 'coverage' => $coverage, 'bugs' => $bugs] = $this->props('');
        $total = $progress['total'];
        $this->assertSame([6, 0, 2, 1, 2, 1], [$total['total'], $total['pass'], $total['fail'], $total['blocked'], $total['skipped'], $total['untested']]);
        $this->same($total['total'], 'test-cases', ['state' => 'active']);
        $this->same($total['total'] - $total['untested'], 'test-cases', ['result' => 'ran']);
        $this->assertSame(3, $progress['automated']);
        $this->same($progress['automated'], 'automation/cases', ['kind' => 'automated']);
        $this->same($progress['automated'], 'test-cases', ['script' => 'yes']);
        $this->same($total['total'] - $progress['automated'], 'test-cases', ['script' => 'no']);
        $this->same($coverage['covered'], 'requirements', ['covered' => 'yes']);
        $this->same($bugs['total'], 'tickets/list', ['type' => 'bug', 'state' => 'open']);

        foreach ($bugs['severity'] as $severity => $count) {
            $this->same($count, 'tickets/list', ['type' => 'bug', 'state' => 'open', 'severity' => $severity]);
        }

        foreach ($progress['modules'] as $m) {
            foreach (['pass', 'fail', 'blocked', 'skipped', 'untested'] as $result) {
                $this->same($m['counts'][$result], 'test-cases', ['module' => $m['prefix'], 'result' => $result]);
            }
        }
    }

    /** Độ phủ requirement: Tổng quan, trang Requirement, Báo cáo và go / no-go cùng một con số (người dùng chốt 03-01-2027) */
    public function test_requirement_coverage_is_the_same_everywhere()
    {
        // LOGIN-03 đã gỡ nhưng còn test case: tính; LOGIN-04 chưa kiểm chứng, chưa có test case: không tính
        $expected = ['total' => 5, 'covered' => 4];
        $this->assertSame($expected, $this->props('')['coverage']);
        $this->assertSame($expected, $this->props('requirements')['coverage']);
        $this->assertSame($expected, json_decode((string) json_encode($this->get('/dashboard')->viewData('page')['props']), true)['projects'][0]['coverage']);
        $report = $this->props('reports')['overall'];
        $this->assertSame($expected, ['total' => $report['in_scope'], 'covered' => $report['covered']]);
        $release = ReleaseReport::build($this->project, Milestone::query()->sole())['coverage'];
        $this->assertSame([...$expected, 'missing' => ['REQ-CART-02']], $release);

        $this->same(1, 'requirements', ['covered' => 'no']);
        $this->same(4, 'requirements', ['covered' => 'yes']);
        $this->same(1, 'requirements', ['covered' => 'no', 'status' => 'unverified']); // lọc đúng trạng thái thì vẫn xem được

        foreach (['LOGIN', 'CART'] as $module) {
            $row = collect($this->props('reports')['summary'])->firstWhere('prefix', $module);
            $this->assertSame(['total' => $row['in_scope'], 'covered' => $row['covered']], $this->props("requirements?module={$module}")['coverage'], $module);
        }
    }

    /** Tổng quan toàn hệ thống: số của từng dự án trên trang chung cũng phải khớp danh sách nó mở ra */
    public function test_the_dashboard_numbers()
    {
        $this->bug(['severity' => 'minor', 'due_date' => '2026-12-22']);
        $this->bug(['due_date' => '2026-12-23']);                          // hôm nay: chưa quá hạn
        $this->bug(['due_date' => '2026-12-01'], ['status' => 'done']);    // đã xong thì không tính
        WorkItem::where('number', 1)->update(['source' => 'ai', 'assignee_id' => $this->pm->id]);
        IngestBatch::create(['project_id' => $this->project->id, 'user_id' => $this->pm->id, 'source' => 'api', 'kind' => 'test_cases', 'status' => 'pending_review']);
        ModuleNote::create(['project_id' => $this->project->id, 'module_id' => $this->cases['CART_TC_001']->module_id, 'kind' => 'ambiguity', 'code' => 'AMB-CART-01', 'title' => 'Chưa rõ', 'status' => 'open']);

        $props = json_decode((string) json_encode($this->get('/dashboard')->assertOk()->viewData('page')['props']), true);
        $this->assertCount(1, $props['projects']);
        ['cases' => $cases, 'coverage' => $coverage, 'bugs' => $bugs, 'attention' => $attention] = $p = $props['projects'][0];

        $this->same($cases['total'], 'test-cases', ['state' => 'active']);
        $this->same($cases['total'] - $cases['untested'], 'test-cases', ['result' => 'ran']);
        $this->same($p['automated'], 'automation/cases', ['kind' => 'automated']);
        $this->same($coverage['covered'], 'requirements', ['covered' => 'yes']);
        $this->same($coverage['total'] - $coverage['covered'], 'requirements', ['covered' => 'no']);

        foreach (['pass', 'fail', 'blocked', 'skipped', 'untested'] as $result) {
            $this->same($cases[$result], 'test-cases', ['result' => $result]);
        }

        $this->assertSame($p['open_runs'], $this->props('runs?status=open')['runs']['total']);
        $this->assertSame($p['done_runs'], $this->props('runs?status=done')['runs']['total']);

        $this->same($bugs['total'], 'tickets/list', ['type' => 'bug', 'state' => 'open']);
        $this->assertGreaterThan(0, $none = $bugs['total'] - array_sum($bugs['severity']));

        foreach ([...$bugs['severity'], 'none' => $none] as $severity => $count) {
            $this->same($count, 'tickets/list', ['type' => 'bug', 'state' => 'open', 'severity' => $severity]);
        }

        foreach ($p['modules'] as $module) {
            foreach (['pass', 'fail', 'blocked', 'skipped', 'untested'] as $result) {
                $this->same($module['counts'][$result], 'test-cases', ['module' => $module['prefix'], 'result' => $result]);
            }
        }

        $this->assertNotSame([], $p['tickets']['type']);
        $this->assertSame($bugs['total'], collect($p['tickets']['type'])->firstWhere('key', 'bug')['count']);

        foreach ($p['tickets']['type'] as $type) {
            $this->same($type['count'], 'tickets/list', ['type' => $type['key'], 'state' => 'open']);
        }

        foreach ($p['tickets']['priority'] as $priority => $count) {
            $this->same($count, 'tickets/list', ['priority' => $priority, 'state' => 'open']);
        }

        // đủ 6 tháng kể cả tháng trống; cùng số với trang Xu hướng lỗi
        $this->assertSame(['2026-07', '2026-08', '2026-09', '2026-10', '2026-11', '2026-12'], array_column($p['months'], 'month'));

        foreach ($p['months'] as $m) {
            $this->same($m['found'], 'tickets/list', ['type' => 'bug', 'defect' => 'real', 'found' => $m['month']]);
            $this->same($m['closed'], 'tickets/list', ['type' => 'bug', 'defect' => 'real', 'resolved' => $m['month']]);
        }

        $this->assertSame(['overdue' => 1, 'unconfirmed' => 1, 'batches' => 1, 'ambiguities' => 1], $attention);
        $this->same(1, 'tickets/list', ['due' => 'overdue']);
        $this->same(1, 'tickets/list', ['confirm' => 'waiting']);
        $this->same(1, 'requirements/ambiguities', ['status' => 'open']);
        $this->assertSame(1, $this->props('imports?status=pending_review')['batches']['total']);

        $this->assertSame(['CRM' => 1], $props['work']['tickets_by']);
        $this->same(1, 'tickets/list', ['assignee' => 'me', 'state' => 'open']);

        $release = $props['milestones'][0];
        $this->assertSame(['CRM', 'v1', false], [$release['project'], $release['slug'], $release['scoped']]);
        $this->same($release['report']['bugs'], 'tickets/list', ['type' => 'bug', 'state' => 'open', 'release' => 'v1']);

        foreach (['pass', 'fail', 'blocked', 'skipped', 'untested'] as $result) {
            $this->same($release['report']['total'][$result], 'test-cases', ['milestone' => 'v1', 'result' => $result]);
        }
    }

    public function test_the_traceability_numbers_in_every_scope()
    {
        foreach ([[], ['milestone' => 'v1'], ['environment' => 'Staging']] as $scope) {
            $props = $this->props('reports?'.http_build_query($scope));
            $this->assertNull($props['matrix']);

            foreach ([['', $props['overall']], ...array_map(fn ($m) => [$m['prefix'], $m], $props['summary'])] as [$module, $s]) {
                $in = [...$scope, 'module' => $module];
                $this->same($s['covered'], 'reports', [...$in, 'coverage' => 'covered']);
                $this->same($s['platforms']['gaps'], 'reports', [...$in, 'coverage' => 'platform_gap']);

                foreach ($s['coverage'] as $level => $count) {
                    $this->same($count, 'reports', [...$in, 'coverage' => $level]);
                }

                foreach ($s['metrics'] as $metric => $count) {
                    $this->same($count, 'reports', [...$in, 'coverage' => $metric]);
                    $this->same($s['in_scope'] - $count, 'reports', [...$in, 'coverage' => "not_{$metric}"]);
                }

                // test case của module này có thể gắn requirement của module kia: đếm theo module của requirement
                $cases = $module === '' ? ['linked' => 'yes'] : ['req_module' => $module];
                $this->same($s['cases'], 'test-cases', $cases);
                $this->same($s['automated'], 'test-cases', [...$cases, 'script' => 'yes']);

                foreach (array_diff_key($s['results'], ['total' => 0]) as $result => $count) {
                    $this->same($count, 'test-cases', [...$scope, ...$cases, 'result' => $result]);
                }
            }
        }
    }

    public function test_the_bug_summary_numbers()
    {
        foreach (['module', 'severity', 'status', 'assignee', 'test_case', 'requirement'] as $by) {
            $props = $this->props("reports/bugs?by={$by}&state=all");
            $this->same($props['totals']['open'], 'tickets/list', ['type' => 'bug', 'state' => 'open']);
            $this->same($props['totals']['closed'], 'tickets/list', ['type' => 'bug', 'state' => 'closed']);
            $this->assertNotEmpty($props['groups']);

            foreach ($props['groups'] as $g) {
                $this->same($g['total'], 'tickets/list', ['type' => 'bug', ...$g['link']]);
                $this->same($g['open'], 'tickets/list', ['type' => 'bug', 'state' => 'open', ...$g['link']]);
                $this->same($g['closed'], 'tickets/list', ['type' => 'bug', 'state' => 'closed', ...$g['link']]);

                foreach ($by === 'severity' ? [] : $g['severity'] as $severity => $count) {
                    $this->same($count, 'tickets/list', ['type' => 'bug', 'state' => 'open', ...$g['link'], 'severity' => $severity]);
                }
            }
        }
    }

    public function test_the_defect_trend_numbers()
    {
        $report = $this->props('reports/trends')['report'];
        $real = ['type' => 'bug', 'defect' => 'real'];
        $this->assertSame([5, 4], [$report['total'], $report['open']]);
        $this->same($report['total'], 'tickets/list', $real);
        $this->same($report['open'], 'tickets/list', [...$real, 'state' => 'open']);

        foreach ($report['months'] as $m) {
            $this->same($m['found'], 'tickets/list', [...$real, 'found' => $m['month']]);
            $this->same($m['closed'], 'tickets/list', [...$real, 'resolved' => $m['month']]);
        }

        // lỗi mở đúng 30 ngày là lỗi già; CART có một
        $this->assertSame([1, 1], [collect($report['modules'])->firstWhere('prefix', 'CART')['old'], collect($report['modules'])->firstWhere('prefix', 'LOGIN')['not_fixed']]);

        foreach ($report['modules'] as $m) {
            $in = [...$real, 'module' => $m['prefix'] ?? 'none'];
            $this->same($m['total'], 'tickets/list', $in);
            $this->same($m['open'], 'tickets/list', [...$in, 'state' => 'open']);
            $this->same($m['old'], 'tickets/list', [...$in, 'defect' => 'old']);
            $this->same($m['not_fixed'], 'tickets/list', [...$in, 'defect' => 'not_fixed']);

            foreach ($m['severity'] as $severity => $count) {
                $this->same($count, 'tickets/list', [...$in, 'state' => 'open', 'severity' => $severity]);
            }
        }

        foreach (array_count_values(array_column($report['cases'], 'kind')) as $kind => $count) {
            $this->same($count, 'test-cases', ['trend' => $kind]);
        }
    }

    public function test_the_risk_release_and_suite_numbers()
    {
        foreach ($this->props('reports/risk?milestone=all')['units'] as $u) {
            $in = ['module' => $u['module']['prefix'], 'platform' => $u['platform']];
            $facts = $u['facts'];
            $this->same($facts['bugs'], 'tickets/list', ['type' => 'bug', 'state' => 'open', ...$in]);
            $this->same($facts['critical'], 'tickets/list', ['type' => 'bug', 'state' => 'open', 'severity' => 'critical', ...$in]);
            $this->same($facts['shaky'], 'test-cases', ['trend' => 'shaky', ...$in]);
            $ran = $this->props('test-cases?'.http_build_query(['trend' => 'judged', ...$in]))['items']['total'];
            $failing = $this->props('test-cases?'.http_build_query(['trend' => 'failing', ...$in]))['items']['total'];
            $serious = $this->props('test-cases?'.http_build_query(['risk' => 'serious', 'state' => 'active', ...$in]))['items']['total'];
            $this->assertEquals([$facts['ran'], $facts['fail_rate'], $facts['serious']], [round($ran / $facts['cases'] * 100, 1), $ran === 0 ? 0 : round($failing / $ran * 100, 1), round($serious / $facts['cases'] * 100, 1)]);
            $this->assertCount($facts['changes'], $u['changed']);
        }

        $report = $this->props('plans/v1')['report'];
        $this->assertFalse($report['scoped']);

        foreach ([[[], $report['total']], ...array_map(fn ($u) => [['module' => $u['module']['prefix'], 'platform' => $u['platform']], $u['counts']], $report['units'])] as [$in, $counts]) {
            foreach (array_diff_key($counts, ['total' => 0]) as $result => $count) {
                $this->same($count, 'test-cases', [...$in, 'milestone' => 'v1', 'result' => $result]);
            }
        }

        $suite = $this->props('plans/suites')['suites'][0];
        $this->same($suite['stats']['total'], 'test-cases', ['suite' => (string) $suite['id'], 'state' => 'active']);

        foreach (array_diff_key($suite['stats'], ['total' => 0]) as $result => $count) {
            $this->same($count, 'test-cases', ['suite' => (string) $suite['id'], 'result' => $result]);
        }
    }

    public function test_one_requirement_opens_its_own_test_cases()
    {
        $this->same(3, 'test-cases', ['req_id' => 'REQ-LOGIN-01', 'state' => 'active']);
        $this->same(1, 'test-cases', ['req_id' => 'REQ-LOGIN-02', 'state' => 'active']);
        $this->same(2, 'test-cases', ['req_id' => 'REQ-LOGIN-02']);
        $this->same(1, 'test-cases', ['linked' => 'no']);
        // bộ lọc của dự án khác không lọt vào
        $other = TestSuite::create(['project_id' => $this->project('BK')->id, 'name' => 'X', 'platform' => 'web']);
        $this->same(0, 'test-cases', ['suite' => (string) $other->id]);
        $this->get('/projects/CRM/test-cases?result=wrong')->assertSessionHasErrors('result');
    }
}
