<?php

namespace Tests\Feature\Api;

use App\Models\ChangeRequest;
use App\Models\Checklist;
use App\Models\ChecklistResult;
use App\Models\IngestBatch;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\TestCase as TestCaseModel;
use App\Models\TestRun;
use App\Models\TestSuite;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Response;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Công cụ MCP cho kế hoạch: bộ test, mốc release, checklist, change request, báo cáo, lịch sử, gửi file Markdown. */
class McpPlanTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private Project $project;

    private User $qa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = $this->project();
        $this->qa = $this->member($this->project, ['qa']);
        $module = $this->project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập', 'folder' => 'login']);
        (new Requirement(['project_id' => $this->project->id, 'module_id' => $module->id]))->applyVersioned(['req_id' => 'REQ-LOGIN-01', 'title' => 'Mở trang'], 'upload');

        foreach ([1 => 'web', 2 => 'web', 3 => 'web', 4 => 'mobile'] as $n => $platform) {
            $case = new TestCaseModel(['project_id' => $this->project->id, 'module_id' => $module->id]);
            $case->applyVersioned(['tc_id' => sprintf('CRM_LOGIN_TC_%03d', $n), 'platform' => $platform, 'scenario' => "Kịch bản {$n}", 'priority' => 'high', 'req_ids' => ['REQ-LOGIN-01']], 'upload');
            $case->requirements()->sync(Requirement::pluck('id'));
        }
    }

    private function token(User $user): string
    {
        return (string) $this->actingAs($user)->postJson('/projects/CRM/tokens', ['name' => 'Agent', 'agent' => 'codex', 'write' => true, 'days' => 30])->assertCreated()->json('token');
    }

    /**
     * @param  array<string, mixed>  $params
     * @return TestResponse<Response>
     */
    private function rpc(string $method, array $params, string $token): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params], ['Accept' => 'application/json, text/event-stream', 'Authorization' => "Bearer {$token}"]);
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function use(string $tool, array $arguments, string $token): array
    {
        $result = $this->rpc('tools/call', ['name' => $tool, 'arguments' => $arguments], $token)->assertOk()->json('result');
        $this->assertFalse($result['isError'], $result['content'][0]['text']);

        return json_decode($result['content'][0]['text'], true);
    }

    /** @param  array<string, mixed>  $arguments */
    private function fails(string $tool, array $arguments, string $token): string
    {
        $result = $this->rpc('tools/call', ['name' => $tool, 'arguments' => $arguments], $token)->assertOk()->json('result');
        $this->assertTrue($result['isError']);

        return $result['content'][0]['text'];
    }

    private function revert(string $batch): void
    {
        $this->actingAs($this->qa)->post("/projects/CRM/imports/{$batch}/revert")->assertRedirect();
    }

    /** @return list<string> */
    private function suiteCases(): array
    {
        return TestSuite::sole()->testCases()->orderBy('tc_id')->pluck('tc_id')->all();
    }

    public function test_suites_and_milestones_are_saved_run_and_undone()
    {
        $token = $this->token($this->qa);
        $created = $this->use('tm_save_suite', ['name' => 'Web smoke', 'platform' => 'web', 'tc_ids' => ['CRM_LOGIN_TC_001', 'CRM_LOGIN_TC_002'], 'model' => 'gpt-5'], $token);
        $this->assertSame(['applied', 'created'], [$created['status'], $created['results'][0]['result']]);
        $this->assertSame(['mcp', 'codex', 'gpt-5'], [IngestBatch::sole()->source, IngestBatch::sole()->agent, IngestBatch::sole()->model]);

        $changed = $this->use('tm_save_suite', ['name' => 'Web smoke', 'add' => ['CRM_LOGIN_TC_003'], 'remove' => ['CRM_LOGIN_TC_001']], $token);
        $this->assertSame('updated', $changed['results'][0]['result']);
        $this->assertSame(['CRM_LOGIN_TC_002', 'CRM_LOGIN_TC_003'], $this->suiteCases());
        $changes = $this->use('tm_get_history', ['type' => 'suite', 'key' => 'Web smoke'], $token)['events'][0]['changes']['attributes'];
        $this->assertSame([['CRM_LOGIN_TC_003'], ['CRM_LOGIN_TC_001']], [$changes['added_cases'], $changes['removed_cases']]);
        $this->assertSame('unchanged', $this->use('tm_save_suite', ['name' => 'Web smoke', 'tc_ids' => ['CRM_LOGIN_TC_003', 'CRM_LOGIN_TC_002']], $token)['status']);
        // test case mobile không vào bộ test web; mã lạ bị chặn
        $this->assertSame('blocked', $this->use('tm_save_suite', ['name' => 'Web smoke', 'add' => ['CRM_LOGIN_TC_004']], $token)['status']);
        $this->assertStringContainsString('CRM_LOGIN_TC_099', $this->use('tm_save_suite', ['name' => 'Khác', 'platform' => 'web', 'tc_ids' => ['CRM_LOGIN_TC_099']], $token)['results'][0]['message']);

        $listed = $this->use('tm_get_suite', [], $token)['suites'];
        $this->assertSame([['Web smoke', 2]], array_map(fn ($s) => [$s['name'], $s['stats']['total']], $listed));

        $milestone = $this->use('tm_save_milestone', ['milestone' => 'release_2.0', 'name' => 'Release 2.0', 'scope' => [['module' => 'LOGIN', 'platform' => 'web']]], $token);
        $this->assertSame('created', $milestone['results'][0]['result']);
        $this->assertSame('updated', $this->use('tm_save_milestone', ['milestone' => 'release_2.0', 'status' => 'active', 'due_on' => '2027-01-15'], $token)['results'][0]['result']);
        $m = Milestone::sole();
        $this->assertEquals(['active', 'Release 2.0', [['module_id' => $this->project->modules()->value('id'), 'platform' => 'web']]], [$m->status, $m->name, $m->scope]);
        $this->assertSame('blocked', $this->use('tm_save_milestone', ['milestone' => 'Release 3'], $token)['status']); // mã sai dạng, thiếu tên
        $this->assertSame('blocked', $this->use('tm_save_milestone', ['milestone' => 'release_3', 'name' => 'R3', 'scope' => [['module' => 'KHONG', 'platform' => 'web']]], $token)['status']);

        // lần chạy lấy test case từ bộ test, tính vào mốc release
        $run = $this->use('tm_create_run', ['name' => 'Smoke', 'platform' => 'web', 'suite' => 'Web smoke', 'milestone' => 'release_2.0'], $token);
        $this->assertSame('created', $run['results'][0]['result']);
        $this->assertSame([2, $m->id], [TestRun::sole()->results()->count(), TestRun::sole()->milestone_id]);
        $this->assertSame('blocked', $this->use('tm_create_run', ['name' => 'Mobile', 'platform' => 'mobile', 'suite' => 'Web smoke'], $token)['status']);
        $this->assertSame('blocked', $this->use('tm_create_run', ['name' => 'X', 'platform' => 'web', 'milestone' => 'khong_co'], $token)['status']);
        $this->assertSame('release_2.0', $this->use('tm_get_release_report', [], $token)['milestones'][0]['slug']);

        // hoàn tác: bộ test về danh sách cũ; mốc đã có lần chạy gắn vào thì giữ lại
        $this->revert($changed['batch']);
        $this->assertSame(['CRM_LOGIN_TC_001', 'CRM_LOGIN_TC_002'], $this->suiteCases());
        $this->revert($milestone['batch']);
        $this->assertSame('revert_skipped', IngestBatch::where('code', $milestone['batch'])->sole()->items()->sole()->result);
        $this->revert($created['batch']);
        $this->assertSame(0, TestSuite::count());

        // Developer không quản lý kế hoạch: không thấy công cụ ghi bộ test, mốc release
        $dev = $this->token($this->member($this->project, ['developer']));
        $names = $this->rpc('tools/list', [], $dev)->json('result.tools.*.name');
        $this->assertNotContains('tm_save_suite', $names);
        $this->assertContains('tm_get_suite', $names);
    }

    private const CHECKLIST = <<<'MD'
        ## Đăng nhập — Checklist Smoke (2 mục · ~5 phút)

        **Scope:** Module `login` · Web
        **Mã checklist:** `CL-smoke_20261014` — mã mục khi chạy = `CL-smoke_20261014-<số mục>`

        ### Nhóm: Trang đăng nhập

        | # | Trạng thái | Hạng mục kiểm tra | Kết quả kỳ vọng | Priority | REQ ID | TC ID liên quan | Execution ID |
        |---|---|---|---|---|---|---|---|
        | 1 | ✅ PASS | Mở trang đăng nhập | Có biểu mẫu `Login` | P1 | REQ-LOGIN-01 | CRM_LOGIN_TC_001 | — |
        | 2 | ☐ | Bỏ trống rồi bấm Login | 2 dải đỏ | P2 | REQ-LOGIN-01 | CRM_LOGIN_TC_002 | — |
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
        MD;

    private const IMPACT = <<<'MD'
        # Impact Report — `PO-2026-12-20` · Module `LOGIN`

        > **Nguồn thay đổi:** quyết định của PO ngày 20-12-2026. **Không có file ticket**.

        ## Tóm tắt

        | Nhóm | Số lượng | REQ |
        |---|---|---|
        | 🟡 Sửa | 1 | `REQ-LOGIN-01` |

        ## Test case cần xử lý

        | TC ID | REQ liên quan | Hành động | Lý do |
        |---|---|---|---|
        | CRM_LOGIN_TC_001 | REQ-LOGIN-01 | ⚠️ Review & sửa | Đổi chữ trên nút |
        MD;

    public function test_checklists_and_change_requests_come_in_as_files()
    {
        $token = $this->token($this->qa);
        $files = [
            ['path' => 'docs/checklists/login/web/checklist_smoke_20261014.md', 'content' => self::CHECKLIST],
            ['path' => 'docs/executions/login/web/run_1791000000/execution_report.md', 'content' => self::REPORT],
        ];
        $preview = $this->use('tm_push_files', ['files' => [$files[0]], 'dry_run' => true], $token)['files'];
        $this->assertSame(['ready', 0], [$preview[0]['status'], Checklist::count()]);

        $sent = $this->use('tm_push_files', ['files' => $files, 'model' => 'gpt-5'], $token)['files'];
        $this->assertSame(['applied', 'applied'], array_column($sent, 'status'));
        $this->assertSame([2, 'mcp'], [ChecklistResult::count(), IngestBatch::latest('id')->first()->source]);
        $this->assertStringContainsString('extra', $this->fails('tm_push_files', ['files' => $files, 'extra' => 1], $token)); // gõ sai tên trường thì báo

        $list = $this->use('tm_get_checklist', [], $token)['checklists'];
        $this->assertSame([['CL-smoke_20261014', 1, 1]], array_map(fn ($c) => [$c['code'], $c['stats']['pass'], $c['stats']['fail']], $list));
        $one = $this->use('tm_get_checklist', ['code' => 'CL-smoke_20261014'], $token);
        $this->assertSame(['CL-smoke_20261014-02', 'fail'], [$one['items'][1]['key'], $one['items'][1]['state']]);
        $this->assertSame([['run_1791000000', 1]], array_map(fn ($c) => [$c['external_code'], $c['counts']['fail']], $one['checks']));
        $this->fails('tm_get_checklist', ['code' => 'CL-khong-co'], $token);

        $impact = $this->use('tm_push_files', ['files' => [['path' => 'docs/requirements/login/impact/impact_PO-2026-12-20.md', 'content' => self::IMPACT]]], $token)['files'];
        $this->assertSame('applied', $impact[0]['status']);
        $this->assertSame(1, ChangeRequest::count());
        $this->assertSame([['PO-2026-12-20', 1, 1]], array_map(fn ($c) => [$c['code'], $c['test_case_tasks'], $c['open']], $this->use('tm_get_change_request', [], $token)['change_requests']));
        $change = $this->use('tm_get_change_request', ['code' => 'PO-2026-12-20'], $token);
        $this->assertSame([['REQ-LOGIN-01', 'changed']], array_map(fn ($r) => [$r['req_id'], $r['kind']], $change['requirements']));
        $this->assertSame([['CRM_LOGIN_TC_001', 'review', 'open', false]], array_map(fn ($t) => [$t['tc_id'], $t['action'], $t['status'], $t['looks_done']], $change['test_case_tasks']));

        // chọn test hồi quy theo change request
        $picked = $this->use('tm_get_report', ['kind' => 'select_tests', 'change_requests' => ['PO-2026-12-20'], 'platform' => 'web'], $token);
        $this->assertSame(['REQ-LOGIN-01'], $picked['changed']);
        $this->assertContains('CRM_LOGIN_TC_001', array_column($picked['picked'], 'tc'));
        $this->fails('tm_get_report', ['kind' => 'select_tests', 'change_requests' => ['CR-KHONG']], $token);
    }

    public function test_reports_and_history()
    {
        $token = $this->token($this->qa);
        foreach (['pass', 'fail'] as $i => $result) {
            $this->use('tm_create_run', ['name' => "Lần {$i}", 'platform' => 'web', 'tc_ids' => ['CRM_LOGIN_TC_001']], $token);
            $this->use('tm_report_result', ['run' => 'CRM-R'.($i + 1), 'results' => [['tc_id' => 'CRM_LOGIN_TC_001', 'result' => $result, 'actual' => $result === 'fail' ? 'Trang trắng' : null]]], $token);
        }

        $compare = $this->use('tm_get_report', ['kind' => 'compare_runs', 'b' => 'CRM-R2'], $token);
        $this->assertSame(['CRM-R1', 'CRM-R2', 1], [$compare['a'], $compare['b'], $compare['counts']['regressed']]);
        $this->fails('tm_get_report', ['kind' => 'compare_runs'], $token);

        $this->use('tm_create_bug', ['title' => 'Trang trắng', 'severity' => 'major', 'tc_id' => 'CRM_LOGIN_TC_001', 'run' => 'CRM-R2'], $token);
        $this->assertSame(['major'], array_column($this->use('tm_get_report', ['kind' => 'bug_summary', 'by' => 'severity'], $token)['groups'], 'key'));
        $this->assertSame(1, $this->use('tm_get_report', ['kind' => 'defect_trends'], $token)['total']);

        $this->use('tm_update_work_item', ['key' => 'CRM-1', 'priority' => 'low'], $token); // bug mới đã lấy high của test case
        $events = $this->use('tm_get_history', ['type' => 'work_item', 'key' => 'CRM-1'], $token)['events'];
        $this->assertSame('updated', $events[0]['event']);
        $this->assertSame(['mcp', $this->qa->name], [$events[0]['via'], $events[0]['by']]);
        $this->assertArrayNotHasKey('ip', $events[0]);
        $this->assertNotEmpty($this->use('tm_get_history', ['type' => 'test_run', 'key' => 'CRM-R2'], $token)['events']);
        $this->assertFalse($this->use('tm_get_history', ['type' => 'test_case', 'key' => 'CRM_LOGIN_TC_001'], $token)['in_trash']);
        $this->fails('tm_get_history', ['type' => 'test_case', 'key' => 'CRM_LOGIN_TC_999'], $token);
    }
}
