<?php

namespace Tests\Feature\Projects;

use App\Enums\Platform;
use App\Models\Checklist;
use App\Models\ChecklistItem;
use App\Models\ChecklistResult;
use App\Models\ChecklistRun;
use App\Models\IngestBatch;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\TestCase as TestCaseModel;
use App\Models\TestRun;
use App\Models\TestSuite;
use App\Models\User;
use App\Planning\ExitCriteria;
use App\Reports\ReleaseReport;
use App\TestRuns\TestRunService;
use App\WorkItems\WorkItemService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Mốc release và tiêu chí exit, bộ test, checklist: số liệu đúng luật repo skills, đúng quyền, nhập và hoàn tác được. */
class PlanTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private Project $project;

    private User $pm;

    private User $qa;

    private int $moduleId;

    /** @var array<int, int> số trong TC ID => id */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = $this->project();
        $this->pm = $this->member($this->project, ['project_manager']);
        $this->qa = $this->member($this->project, ['qa']);
        $this->moduleId = $this->project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập', 'folder' => 'login'])->id;

        foreach ([1 => 'web', 2 => 'web', 3 => 'web', 4 => 'mobile'] as $n => $platform) {
            $case = new TestCaseModel(['project_id' => $this->project->id, 'module_id' => $this->moduleId]);
            $case->applyVersioned(['tc_id' => sprintf('CRM_LOGIN_TC_%03d', $n), 'platform' => $platform, 'scenario' => "Kịch bản {$n}", 'expected_result' => "Đúng {$n}", 'priority' => $n === 1 ? 'critical' : 'medium', 'req_ids' => []], 'upload');
            $this->ids[$n] = $case->id;
        }
    }

    /** @param  array<int, string>  $results  số trong TC ID => kết quả */
    private function runCases(array $results, ?int $milestone = null, ?string $at = null): TestRun
    {
        $service = app(TestRunService::class);
        $run = $service->create($this->project, $this->qa, ['name' => 'R', 'platform' => Platform::Web, 'milestone_id' => $milestone], array_map(fn (int $n) => $this->ids[$n], array_keys($results)));

        foreach ($run->results()->with(['testCase', 'run'])->get() as $r) {
            $service->record($r, $this->qa, ['result' => $results[array_search($r->test_case_id, $this->ids, true)]], ['source' => 'web', 'executed_at' => $at ?? now()]);
        }

        return $run;
    }

    /** @param  array<string, mixed>  $data */
    private function save(array $data = [], ?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? $this->qa)->post('/projects/CRM/plans', [
            'name' => 'Release 2.0', 'status' => 'active', 'scope' => [['module_id' => $this->moduleId, 'platform' => 'web']], 'criteria' => ExitCriteria::defaults(), ...$data,
        ]);
    }

    /** @return array<string, string> id tiêu chí => trạng thái */
    private function statuses(): array
    {
        return array_column(ReleaseReport::build($this->project, Milestone::sole())['criteria'], 'status', 'id');
    }

    public function test_milestone_takes_its_slug_from_the_name_and_reports_against_exit_criteria()
    {
        $this->save()->assertSessionHasNoErrors()->assertRedirect('/projects/CRM/plans/release_2.0');
        $this->save()->assertSessionHasErrors('slug');
        $this->save(['slug' => 'Bản 2'])->assertSessionHasErrors('slug');
        $this->get('/projects/CRM/plans/release_2.0')->assertInertia(fn ($p) => $p->where('report.recommendation', 'no_data')->where('report.units.0.state', 'not_run'));

        $this->runCases([1 => 'pass', 2 => 'pass', 3 => 'fail']);
        $report = ReleaseReport::build($this->project, Milestone::sole());
        $this->assertSame([66.6, 'no_go', 1], [$report['rate'], $report['recommendation'], $report['units_run']]);
        $this->assertSame(['met', 'met', 'met', 'unmet', 'met', 'no_data', 'met'], array_values($this->statuses()));

        app(WorkItemService::class)->create($this->project, $this->qa, ['type' => 'bug', 'title' => 'Trắng trang', 'severity' => 'critical', 'test_case_id' => $this->ids[3], 'platform' => 'web']);
        $this->assertSame('unmet', $this->statuses()['critical_bugs']);
        // mobile nằm ngoài phạm vi của mốc
        app(WorkItemService::class)->create($this->project, $this->qa, ['type' => 'bug', 'title' => 'Mobile', 'severity' => 'major', 'test_case_id' => $this->ids[4], 'platform' => 'mobile']);
        $this->assertSame('met', $this->statuses()['major_bugs']);
    }

    public function test_only_runs_of_the_milestone_period_count()
    {
        $this->save(['starts_on' => '2026-12-10']);
        $id = Milestone::sole()->id;
        $this->save(['name' => 'Khác']);
        $this->runCases([1 => 'pass'], at: '2026-12-01 00:00:00');               // trước ngày bắt đầu
        $this->runCases([2 => 'pass'], Milestone::where('name', 'Khác')->sole()->id); // của mốc khác
        $total = fn () => ReleaseReport::build($this->project, Milestone::findOrFail($id))['total'];
        $this->assertSame([0, 3], [$total()['pass'], $total()['untested']]);

        $this->runCases([1 => 'pass'], $id, '2026-12-01 00:00:00'); // gắn thẳng vào mốc thì tính
        $this->runCases([3 => 'blocked']);
        $this->assertSame([1, 1, 1], [$total()['pass'], $total()['blocked'], $total()['untested']]);
    }

    public function test_waivers_and_decision_belong_to_whoever_decides_the_release()
    {
        $this->save(['criteria' => [...ExitCriteria::defaults(), ['id' => 'new', 'on' => true, 'threshold' => null, 'text' => 'Smoke đạt 100% mục P1']]]);
        $this->runCases([1 => 'pass', 2 => 'pass', 3 => 'fail']);
        $this->assertSame('pending', $this->statuses()['c1']);
        $url = '/projects/CRM/plans/release_2.0';

        $this->actingAs($this->qa)->post("{$url}/criteria", ['id' => 'c1', 'action' => 'met'])->assertRedirect();
        $this->post("{$url}/criteria", ['id' => 'pass', 'action' => 'waive', 'note' => 'x'])->assertForbidden();
        $this->post("{$url}/decision", ['decision' => 'go', 'note' => 'x'])->assertForbidden();

        $this->actingAs($this->pm)->post("{$url}/criteria", ['id' => 'pass', 'action' => 'waive'])->assertSessionHasErrors('note');
        $this->post("{$url}/criteria", ['id' => 'pass', 'action' => 'waive', 'note' => 'Lỗi hiển thị, sửa ở bản sau']);
        $this->assertSame('conditional', ReleaseReport::build($this->project, Milestone::sole())['recommendation']);
        $this->post("{$url}/decision", ['decision' => 'conditional'])->assertSessionHasErrors('note');
        $this->post("{$url}/decision", ['decision' => 'conditional', 'note' => 'Chấp nhận TC_003', 'finish' => true])->assertSessionHasNoErrors();
        $m = Milestone::sole();
        $this->assertSame(['conditional', 'done', $this->pm->id, 'conditional'], [$m->decision, $m->status, $m->decided_by, $m->decision_snapshot['recommendation'] ?? null]);
        $this->get('/projects/CRM/audit')->assertInertia(fn ($p) => $p->has('logs.data.0'));

        // xuất báo cáo theo khung báo cáo tổng hợp của repo skills
        $file = $this->actingAs($this->qa)->get("{$url}/report.md")->assertOk()->assertHeader('Content-Type', 'text/markdown; charset=UTF-8');
        $this->assertStringContainsString('attachment; filename="test_summary_release_2.0_', (string) $file->headers->get('Content-Disposition'));
        $md = $file->getContent();
        $this->assertStringContainsString('> ## 🟡 GO CÓ ĐIỀU KIỆN', $md);
        $this->assertStringContainsString('Quyết định của PM: **🟡 GO CÓ ĐIỀU KIỆN**', $md);
        $this->assertStringContainsString('🟡 Ngoại lệ đã duyệt - Lỗi hiển thị, sửa ở bản sau', $md);
        $this->assertMatchesRegularExpression('/\| \*\*Tổng\*\* \| \| \*\*3\*\* \| \*\*2\*\* \| \*\*1\*\* \|/u', $md);
        $this->assertSame(1, DB::table('activity_log')->where('log_name', 'milestone')->where('event', 'exported')->count());
    }

    public function test_changing_criteria_after_the_start_is_flagged()
    {
        $this->save(['status' => 'planned']);
        $edit = fn (float $pass, string $status) => $this->patch('/projects/CRM/plans/release_2.0', [
            'name' => 'Release 2.0', 'slug' => 'release_2.0', 'status' => $status, 'scope' => [], 'criteria' => array_map(fn ($c) => $c['id'] === 'pass' ? [...$c, 'threshold' => $pass] : $c, ExitCriteria::defaults()),
        ])->assertSessionHasNoErrors();
        $edit(80, 'active');
        $this->assertNull(Milestone::sole()->criteria_changed_at);
        $edit(60, 'active');
        $this->assertNotNull(Milestone::sole()->criteria_changed_at);
    }

    public function test_suite_keeps_test_cases_of_one_platform_and_prefills_a_run()
    {
        $data = ['name' => 'Regression web', 'platform' => 'web', 'test_cases' => [$this->ids[1], $this->ids[2]]];
        $this->actingAs($this->qa)->post('/projects/CRM/plans/suites', [...$data, 'test_cases' => [$this->ids[4]]])->assertSessionHasErrors('test_cases');
        $this->post('/projects/CRM/plans/suites', $data)->assertSessionHasNoErrors();
        $suite = TestSuite::sole();
        $this->get("/projects/CRM/runs/new?suite={$suite->id}")->assertInertia(fn ($p) => $p->where('preset.name', 'Regression web')->has('preset.test_cases', 2));
        $this->patch("/projects/CRM/plans/suites/{$suite->id}", [...$data, 'test_cases' => [$this->ids[1]]])->assertSessionHasNoErrors();
        $this->assertSame(1, $suite->testCases()->count());
        // Lịch sử ghi được bỏ test case nào, không chỉ số lượng
        $this->get("/projects/CRM/history/test_suite/{$suite->id}")->assertJsonPath('data.0.event', 'suite_cases_changed')
            ->assertJsonPath('data.0.changes.attributes.removed_cases', ['CRM_LOGIN_TC_002'])->assertJsonPath('data.0.changes.attributes.removed', 1);

        $this->delete("/projects/CRM/plans/suites/{$suite->id}");
        $this->get('/projects/CRM/trash')->assertInertia(fn ($p) => $p->where('items.0.type', 'test_suite')->where('items.0.key', 'Regression web'));
        $this->post("/projects/CRM/trash/test_suite/{$suite->id}/restore");
        $this->assertSame(1, TestSuite::count());
        $this->actingAs($this->member($this->project, ['developer']))->post('/projects/CRM/plans/suites', $data)->assertForbidden();
    }

    public function test_checklist_from_test_cases_borrows_their_results_until_it_is_run()
    {
        $this->runCases([1 => 'pass', 2 => 'fail']);
        $this->actingAs($this->qa)->post('/projects/CRM/plans/checklists', ['type' => 'smoke', 'platform' => 'web', 'module_id' => $this->moduleId, 'title' => 'Smoke', 'test_cases' => [$this->ids[1], $this->ids[2], $this->ids[3]], 'lines' => "Mở trang chủ | Thấy logo\n\n"])->assertSessionHasNoErrors();
        $c = Checklist::sole();
        $this->assertSame(['CL-smoke_'.now('Asia/Ho_Chi_Minh')->format('Ymd'), 4], [$c->code, $c->items()->count()]);
        $this->assertSame(['P1', 'P2'], [$c->items[0]->priority, $c->items[1]->priority]);
        $states = fn () => $this->get("/projects/CRM/plans/checklists/{$c->id}")->inertiaProps('states');
        $first = (array) $states();
        $this->assertSame(['pass', 'fail'], array_column(array_map(fn ($s) => (array) $s, $first), 'result'));

        $this->post("/projects/CRM/plans/checklists/{$c->id}/runs", ['build' => '2.0'])->assertRedirect();
        $run = ChecklistRun::sole();
        $this->patch("/projects/CRM/plans/checklists/{$c->id}/runs/{$run->id}", ['item' => $c->items[1]->id, 'result' => 'pass'])->assertRedirect();
        $this->post("/projects/CRM/plans/checklists/{$c->id}/runs/{$run->id}/finish");
        $this->patch("/projects/CRM/plans/checklists/{$c->id}/runs/{$run->id}", ['item' => $c->items[0]->id, 'result' => 'fail'])->assertSessionHasErrors('result');
        $second = array_map(fn ($s) => (array) $s, (array) $states());
        $this->assertSame(['pass', 'checklist'], [$second[$c->items[1]->id]['result'], $second[$c->items[1]->id]['from']]);

        // checklist thứ hai trong ngày: mã khác
        $this->post('/projects/CRM/plans/checklists', ['type' => 'smoke', 'platform' => 'web', 'module_id' => $this->moduleId, 'title' => 'Smoke 2', 'test_cases' => [$this->ids[1]]]);
        $this->assertStringEndsWith('-2', Checklist::latest('id')->first()->code);
    }

    private const CHECKLIST = <<<'MD'
        ## Đăng nhập — Checklist Smoke (2 mục · ~5 phút)

        **Scope:** Module `login` · Web
        **Mã checklist:** `CL-smoke_20261014` — mã mục khi chạy = `CL-smoke_20261014-<số mục>`

        ### Nhóm: Trang đăng nhập

        | # | Trạng thái | Hạng mục kiểm tra | Kết quả kỳ vọng | Priority | REQ ID | TC ID liên quan | Execution ID |
        |---|---|---|---|---|---|---|---|
        | 1 | ✅ PASS | Mở trang đăng nhập | Có biểu mẫu `Login` | P1 | REQ-LOGIN-01 | CRM_LOGIN_TC_001 | — |
        | 2 | ☐ | Bỏ trống rồi bấm Login | 2 dải đỏ | P2 | REQ-LOGIN-02, REQ-LOGIN-03 | CRM_LOGIN_TC_002 | — |
        MD;

    private const REPORT = <<<'MD'
        # Execution Report — Checklist smoke Login

        | Thông tin | Nội dung |
        |---|---|
        | Run ID | run_1791000000 |
        | Nền tảng | `web` |
        | Loại nguồn | `Checklist smoke` · `CL-smoke_20261014` |
        | Môi trường | Staging |
        | Bắt đầu → Kết thúc | 15-10-2026 09:00 → 09:10 |

        ## 2. Kết quả

        | TC ID | Hạng mục kiểm tra | Kết quả | Bước fail | Ghi chú |
        |---|---|---|---|---|
        | CL-smoke_20261014-01 | Mở trang đăng nhập | ✅ PASS | — | — |
        | CL-smoke_20261014-02 | Bỏ trống rồi bấm Login | ❌ FAIL | — | Chỉ có 1 dải đỏ |
        | CL-smoke_20261014-09 | Mục lạ | ✅ PASS | — | — |
        MD;

    /** @param  array<string, string>  $files */
    private function import(array $files): void
    {
        $this->actingAs($this->qa)->post('/projects/CRM/imports', ['files' => array_map(fn ($path, $content) => ['path' => $path, 'content' => $content], array_keys($files), $files)])->assertSessionHasNoErrors();
    }

    public function test_checklist_markdown_and_its_execution_report_are_imported_and_undone()
    {
        $list = 'docs/checklists/login/web/checklist_smoke_20261014.md';
        $this->import([$list => self::CHECKLIST, 'docs/executions/login/web/run_1791000000/execution_report.md' => self::REPORT]);
        $c = Checklist::sole();
        $this->assertSame(['CL-smoke_20261014', 'smoke', $this->moduleId, 'web'], [$c->code, $c->type, $c->module_id, $c->platform->value]);
        $item = ChecklistItem::where('no', 2)->sole();
        $this->assertSame([['REQ-LOGIN-02', 'REQ-LOGIN-03'], ['CRM_LOGIN_TC_002'], 'Trang đăng nhập'], [$item->req_ids, $item->tc_ids, $item->group_name]);
        $this->assertSame([1, 2, 0], [ChecklistRun::count(), ChecklistResult::count(), TestRun::count()]); // không lẫn vào lần chạy bộ test case
        $this->assertSame('Chỉ có 1 dải đỏ', ChecklistResult::where('result', 'fail')->sole()->note);

        $count = IngestBatch::count();
        $this->import([$list => self::CHECKLIST]);
        $this->assertSame($count, IngestBatch::count()); // nhập lại không đổi gì
        $this->import([$list => str_replace('Mở trang đăng nhập', 'Mở trang khác', self::CHECKLIST)]);
        $this->assertSame('Mở trang đăng nhập', ChecklistItem::where('no', 1)->sole()->title); // đã có lần rà thì không ghi đè

        foreach (IngestBatch::where('status', 'applied')->orderByDesc('id')->get() as $batch) {
            $this->post("/projects/CRM/imports/{$batch->code}/revert");
        }

        $this->assertSame([0, 0], [Checklist::count(), ChecklistRun::count()]);
        $this->import([$list => self::CHECKLIST]);
        $this->assertSame(1, Checklist::count());
    }

    public function test_checklists_export_to_markdown_that_imports_back_unchanged()
    {
        $this->import(['docs/checklists/login/web/checklist_smoke_20261014.md' => self::CHECKLIST]);
        // checklist tạo trên web: mục từ test case và mục gõ tay không có kết quả kỳ vọng
        $this->actingAs($this->qa)->post('/projects/CRM/plans/checklists', ['type' => 'regression', 'platform' => 'web', 'module_id' => $this->moduleId, 'title' => 'Hồi quy | tay',
            'test_cases' => [$this->ids[1], $this->ids[2]], 'lines' => "Mở trang chủ\nĐăng xuất | Về trang đăng nhập"])->assertSessionHasNoErrors();

        foreach (Checklist::orderBy('id')->get() as $c) {
            $file = $this->actingAs($this->qa)->get("/projects/CRM/plans/checklists/{$c->id}/export.md")->assertOk();
            $name = preg_match('/filename="([^"]+)"/', (string) $file->headers->get('Content-Disposition'), $m) ? $m[1] : '';
            $this->assertStringStartsWith('checklist_', $name);
            $preview = $this->actingAs($this->qa)->postJson('/projects/CRM/imports/preview', ['files' => [['path' => "docs/checklists/login/web/{$name}", 'content' => $file->getContent()]]])->assertOk()->json('files.0');
            $this->assertSame([[], ['unchanged']], [$preview['errors'], array_column($preview['rows'], 'result')], $c->code);
        }
    }
}
