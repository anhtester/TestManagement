<?php

namespace Tests\Feature\Projects;

use App\Ingest\ImpactDocument;
use App\Models\ChangeRequest;
use App\Models\ChangeRequestCase;
use App\Models\IngestBatch;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\TestCase as TestCaseModel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Change request: tính test case bị ảnh hưởng, nhập impact report của repo skills, đánh dấu và xử lý. */
class ChangeRequestTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private Project $project;

    private User $qa;

    private int $moduleId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = $this->project();
        $this->qa = $this->member($this->project, ['qa']);
        $this->moduleId = $this->project->modules()->create(['prefix' => 'PRJ', 'name' => 'Dự án'])->id;
        $base = ['project_id' => $this->project->id, 'module_id' => $this->moduleId];

        foreach (['42', '51', '58', '79'] as $n) {
            (new Requirement($base))->applyVersioned(['req_id' => "REQ-PRJ-{$n}", 'title' => "Yêu cầu {$n}"], 'upload');
        }

        // 18 phủ REQ 42; 31 chỉ phủ REQ 58; 32 phủ cả 51 và 58
        foreach (['018' => ['REQ-PRJ-42'], '031' => ['REQ-PRJ-58'], '032' => ['REQ-PRJ-51', 'REQ-PRJ-58']] as $n => $reqs) {
            $case = new TestCaseModel($base);
            $case->applyVersioned(['tc_id' => "CRM_PRJ_TC_{$n}", 'platform' => 'web', 'scenario' => "Kịch bản {$n}", 'req_ids' => $reqs, 'tags' => $n === '032' ? ['@Smoke'] : []], 'upload');
            $case->requirements()->sync(Requirement::whereIn('req_id', $reqs)->pluck('id'));
        }
    }

    /** @return array<string, string|null> tc_key => việc */
    private function actions(): array
    {
        return ChangeRequestCase::orderBy('id')->get()->mapWithKeys(fn (ChangeRequestCase $c) => [$c->tc_key ?? '' => $c->action])->all();
    }

    public function test_affected_test_cases_follow_from_the_changed_requirements()
    {
        $data = ['code' => 'CRM-812', 'title' => 'Bỏ sao chép dự án', 'module_id' => $this->moduleId, 'requirements' => ['REQ-PRJ-42' => 'changed', 'REQ-PRJ-58' => 'removed', 'REQ-PRJ-79' => 'added']];
        $this->actingAs($this->member($this->project, ['developer']))->post('/projects/CRM/requirements/change-requests', $data)->assertForbidden();
        $this->actingAs($this->qa)->post('/projects/CRM/requirements/change-requests', [...$data, 'requirements' => ['REQ-PRJ-99' => 'changed']])->assertSessionHasErrors('requirements');
        $this->post('/projects/CRM/requirements/change-requests', [...$data, 'ticket' => 'CRM-99'])->assertSessionHasErrors('ticket');
        $this->post('/projects/CRM/requirements/change-requests', $data)->assertSessionHasNoErrors();

        // 032 còn phủ REQ 51 nên chỉ xem lại; 031 không còn phủ gì
        $this->assertSame(['CRM_PRJ_TC_018' => 'review', 'CRM_PRJ_TC_031' => 'deprecate', 'CRM_PRJ_TC_032' => 'review', '' => 'create'], $this->actions());
        $change = ChangeRequest::sole();
        $this->post('/projects/CRM/requirements/change-requests', $data)->assertSessionHasErrors('code');

        $this->get('/projects/CRM/test-cases?flag=review&open=CRM_PRJ_TC_018')->assertInertia(fn ($p) => $p->where('items.total', 3)->where('items.data.0.flagged', true)->where('item.changes.0.code', 'CRM-812'));
        $updated = fn () => collect($this->get("/projects/CRM/requirements/change-requests/{$change->id}")->inertiaProps('cases'))->pluck('updated', 'key')->all();
        $this->assertSame([false, false, false], array_values(array_slice($updated(), 0, 3)));
        TestCaseModel::where('tc_id', 'CRM_PRJ_TC_018')->sole()->applyVersioned(['scenario' => 'Đã sửa'], 'upload');
        $this->assertTrue($updated()['CRM_PRJ_TC_018']);

        $ids = ChangeRequestCase::where('tc_key', 'CRM_PRJ_TC_018')->pluck('id')->all();
        $this->post("/projects/CRM/requirements/change-requests/{$change->id}/resolve", ['items' => $ids, 'status' => 'done'])->assertRedirect();
        $this->get('/projects/CRM/test-cases?flag=review')->assertInertia(fn ($p) => $p->where('items.total', 2));
        $this->get('/projects/CRM/requirements/change-requests')->assertInertia(fn ($p) => $p->where('changes.0.open', 3)->where('changes.0.cases', 4));

        $this->get("/projects/CRM/requirements/change-requests/{$change->id}/edit")->assertInertia(fn ($p) => $p->has('options', 4)->where('change.requirements.REQ-PRJ-58', 'removed'));
        $this->postJson('/projects/CRM/requirements/change-requests/preview', ['requirements' => ['REQ-PRJ-58' => 'removed']])->assertJsonPath('data.0.tc_key', 'CRM_PRJ_TC_031')->assertJsonCount(2, 'data');

        // sửa change request: mục đã xử lý vẫn là đã xử lý
        $this->patch("/projects/CRM/requirements/change-requests/{$change->id}", [...$data, 'requirements' => ['REQ-PRJ-42' => 'changed']])->assertSessionHasNoErrors();
        $this->assertSame(['CRM_PRJ_TC_018' => 'review'], $this->actions());
        $this->assertSame('done', ChangeRequestCase::sole()->status);

        $this->get("/projects/CRM/runs/new?change={$change->id}&platform=web")->assertInertia(fn ($p) => $p->has('preset.test_cases', 2)); // 018 và smoke của module
        $this->delete("/projects/CRM/requirements/change-requests/{$change->id}");
        $this->get('/projects/CRM/trash')->assertInertia(fn ($p) => $p->where('items.0.type', 'change_request'));
    }

    private const IMPACT = <<<'MD'
        # Impact Report — `PO-2026-09-19` · Module `PRJ`

        > **Nguồn thay đổi:** quyết định của PO ngày 19-09-2026. **Không có file ticket**.

        ## Tóm tắt

        | Nhóm | Số lượng | REQ |
        |---|---|---|
        | 🟢 Thêm mới | 3 | `REQ-PRJ-79` → 81 |
        | 🟡 Sửa | 2 | `REQ-PRJ-42` (Deadline), `51` |
        | 🔴 Bỏ | 1 | REQ-PRJ-58 |
        | ⏸️ Trùng, không tác động | 1 | REQ-PRJ-14 |

        ## Test case cần xử lý

        | TC ID | REQ liên quan | Hành động | Lý do |
        |---|---|---|---|
        | CRM_PRJ_TC_018 · 032 | REQ-PRJ-42 | ⚠️ Review & sửa | Deadline thành bắt buộc |
        | CRM_PRJ_TC_031 | REQ-PRJ-58 | 🗑️ Deprecated | Đã gỡ Copy Project |
        | — | REQ-PRJ-79 → 81 | ➕ Viết mới | Chưa có TC |
        | — | REQ-PRJ-27 | 🚫 Không viết | Ngoài phạm vi |
        MD;

    public function test_impact_report_is_imported_updated_and_undone()
    {
        $send = fn (string $content) => $this->actingAs($this->qa)->post('/projects/CRM/imports', ['files' => [['path' => 'docs/requirements/projects/impact/impact_PO-2026-09-19.md', 'content' => $content]]])->assertSessionHasNoErrors();
        $send(self::IMPACT);
        $change = ChangeRequest::sole();
        $this->assertSame(['PO-2026-09-19', $this->moduleId, '2026-09-19'], [$change->code, $change->module_id, $change->changed_on?->format('Y-m-d')]);
        $this->assertSame(['REQ-PRJ-79' => 'added', 'REQ-PRJ-80' => 'added', 'REQ-PRJ-81' => 'added', 'REQ-PRJ-42' => 'changed', 'REQ-PRJ-51' => 'changed', 'REQ-PRJ-58' => 'removed'], $change->requirements()->pluck('kind', 'req_key')->all());
        $this->assertSame(['CRM_PRJ_TC_018' => 'review', 'CRM_PRJ_TC_032' => 'review', 'CRM_PRJ_TC_031' => 'deprecate', '' => 'create'], $this->actions());
        $this->assertSame('REQ-PRJ-79, REQ-PRJ-80, REQ-PRJ-81', ChangeRequestCase::whereNull('tc_key')->sole()->requirements);

        $send(self::IMPACT);
        $this->assertSame(1, IngestBatch::count()); // không đổi gì
        $send(str_replace('| CRM_PRJ_TC_031 | REQ-PRJ-58 | 🗑️ Deprecated | Đã gỡ Copy Project |'."\n", '', self::IMPACT));
        $this->assertArrayNotHasKey('CRM_PRJ_TC_031', $this->actions());

        [$first, $second] = IngestBatch::orderBy('id')->get()->all();
        $this->post("/projects/CRM/imports/{$second->code}/revert");
        $this->assertArrayHasKey('CRM_PRJ_TC_031', $this->actions());
        $this->post("/projects/CRM/imports/{$first->code}/revert");
        $this->assertSame(0, ChangeRequest::count());
    }

    public function test_an_impact_report_with_a_row_inserted_in_the_middle_is_unchanged_the_second_time()
    {
        $send = fn (string $content) => $this->actingAs($this->qa)->post('/projects/CRM/imports', ['files' => [['path' => 'docs/requirements/projects/impact/impact_PO-2026-09-19.md', 'content' => $content]]])->assertSessionHasNoErrors();
        $send(self::IMPACT);
        // thứ tự dòng trong CSDL khác file không phải là thay đổi
        $more = str_replace('| CRM_PRJ_TC_031 |', "| CRM_PRJ_TC_050 | REQ-PRJ-42 | ⚠️ Review & sửa | Xem lại |\n| CRM_PRJ_TC_031 |", self::IMPACT);
        $send($more);
        $send($more);
        $this->assertSame(2, IngestBatch::count());
    }

    /** L-80: gói của cả dự án nhập vào dự án trống; theo tên file thì impact/ đứng trước web/ */
    public function test_impact_report_in_the_same_import_as_its_module_is_not_blocked()
    {
        $impact = str_replace('PRJ', 'SHOP', self::IMPACT);
        $files = [
            ['path' => 'docs/requirements/shop/impact/impact_PO-2026-09-19.md', 'content' => $impact],
            ['path' => 'docs/requirements/shop/web/requirements_shop_web.md', 'content' => implode("\n", [
                '# Đặc tả Yêu cầu — Module Cửa hàng (`SHOP`) · Nền tảng **Web**', '',
                '| REQ ID | Tên yêu cầu | Mô tả | Acceptance Criteria | Trạng thái | Cập nhật lần cuối | Nguồn |', '|---|---|---|---|---|---|---|',
                '| REQ-SHOP-42 | Deadline | Có ô Deadline | Bắt buộc | 🟢 | — | DOM |',
            ])],
            ['path' => 'docs/testcases/shop/web/test_cases_shop_web.md', 'content' => implode("\n", [
                '# Test Cases — `SHOP` · Web — 1 TC', '',
                '| TC ID | REQ ID | Module | Risk Level | Test Scenario | Pre-Condition | Test Steps | Test Data | Expected Result | Priority | Automation | Auto Type | Tags |', '|---|---|---|---|---|---|---|---|---|---|---|---|---|',
                '| CRM_SHOP_TC_018 | REQ-SHOP-42 | SHOP | High | Bỏ trống Deadline | — | 1. Lưu | — | Báo lỗi | High | Yes | UI | @Shop |',
            ])],
        ];
        $results = fn (User $user, array $files) => collect($this->actingAs($user)->postJson('/projects/CRM/imports/preview', ['files' => $files])->assertOk()->json('files'))
            ->flatMap(fn ($f) => $f['rows'])->mapWithKeys(fn ($r) => [$r['key'] => [$r['result'], $r['message']]])->all();
        $pm = $this->member($this->project, ['project_manager']);

        // người không có quyền tạo module vẫn bị chặn, và câu báo khi ấy là đúng
        $this->assertSame(['blocked', 'Chưa có module SHOP và bạn không có quyền tạo module.'], $results($this->qa, [$files[0]])['PO-2026-09-19']);

        $this->assertSame(['created', null], $results($pm, $files)['PO-2026-09-19']);
        $this->assertSame(0, $this->project->modules()->where('prefix', 'SHOP')->count()); // xem trước không ghi gì
        $this->post('/projects/CRM/imports', ['files' => $files])->assertSessionHasNoErrors();
        $change = ChangeRequest::sole();
        $this->assertSame(['SHOP', 'Cửa hàng'], [$change->module?->prefix, $change->module?->name]);
        $this->assertNotNull($change->cases()->where('tc_key', 'CRM_SHOP_TC_018')->sole()->case_version); // test case đã có trước
        $this->assertSame(['unchanged', null], $results($pm, $files)['PO-2026-09-19']);
    }

    /** Impact report thật của repo skills, nếu máy có repo đó */
    public function test_real_impact_reports_are_read()
    {
        $root = 'D:/ANHTESTER/ClaudeCode/claude-testing-skills-new/docs/requirements/';

        if (! is_dir($root)) {
            $this->markTestSkipped('Máy này không có repo skills');
        }

        $read = fn (string $path) => (new ImpactDocument('docs/requirements/'.$path, (string) file_get_contents($root.$path)))->change;
        $login = $read('login/impact/impact_PO-2026-08-18.md');
        $this->assertSame(['PO-2026-08-18', 'LOGIN', null], [$login['code'], $login['module'], $login['error']]);
        $this->assertSame(['REQ-LOGIN-41' => 'added', 'REQ-LOGIN-27' => 'changed', 'REQ-LOGIN-30' => 'changed', 'REQ-LOGIN-40' => 'changed'], $login['requirements']);
        $auth = $read('_book-api/auth/impact/impact_DEMO-AMB-2509.md');
        $this->assertSame(['added', 'added', 'changed'], array_values($auth['requirements']));
        $this->assertSame(['BK_AUTH_TC_062', 'BK_AUTH_TC_075'], array_slice(array_column($auth['cases'], 'tc_key'), 0, 2));
    }
}
