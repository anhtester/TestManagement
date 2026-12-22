<?php

namespace Tests\Feature\Projects;

use App\Models\Module;
use App\Models\Project;
use App\Models\TestCase as TestCaseModel;
use App\Models\User;
use App\Reports\TestSelection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Chọn test theo thay đổi và quỹ phút, đúng thang điểm skills-quality-insights mục 3. */
class TestSelectionTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private Project $project;

    private User $qa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = $this->project();
        $this->qa = $this->member($this->project, ['qa']);
        $login = $this->project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập']);
        $cust = $this->project->modules()->create(['prefix' => 'CUST', 'name' => 'Khách hàng']);
        $this->case($login, 1, ['req_ids' => ['REQ-LOGIN-01'], 'risk_level' => 'high', 'priority' => 'high']);
        $this->case($login, 2, ['risk_level' => 'low', 'priority' => 'low', 'tags' => ['@Smoke']]);
        $this->case($login, 3, ['risk_level' => 'critical', 'priority' => 'critical']);
        $this->case($login, 4, ['tags' => ['@Deprecated'], 'is_deprecated' => true]);
        $this->case($login, 5, ['tags' => ['@PersonalOnly']]);
        $this->case($cust, 1, ['tags' => ['@Smoke']]);
        $this->case($cust, 2, []);
    }

    /** @param  array<string, mixed>  $data */
    private function case(Module $module, int $n, array $data): void
    {
        TestCaseModel::create(['project_id' => $this->project->id, 'module_id' => $module->id, 'tc_id' => "CRM_{$module->prefix}_TC_00{$n}", 'platform' => 'web', 'scenario' => "TC {$n}", ...$data]);
    }

    public function test_scores_groups_and_budget_follow_the_skills_scale()
    {
        $r = TestSelection::build($this->project, [], ['REQ-LOGIN-01', 'REQ-LOGIN-99'], ['CUST'], 'web', 10);

        // REQ đổi: Bắt buộc dù vượt quỹ; Smoke trước Theo điểm; module phụ thuộc chỉ lấy @Smoke
        $this->assertSame(['CRM_LOGIN_TC_001', 'CRM_LOGIN_TC_002'], array_column($r['picked'], 'tc'));
        $this->assertSame([0, 1], array_column($r['picked'], 'tier'));
        $this->assertSame(40 + 15 + 10 + 10, $r['picked'][0]['score']); // REQ đổi, Risk High, Priority High, chưa chạy
        // quỹ 10 phút, 4 phút / TC: Smoke của module phụ thuộc (33 điểm, thua 35 của LOGIN_TC_002) và nhóm Theo điểm bị bỏ
        $this->assertSame(['CRM_CUST_TC_001', 'CRM_LOGIN_TC_003'], array_column($r['skipped'], 'tc'));
        $this->assertSame(['CRM_LOGIN_TC_005'], array_column($r['personal'], 'tc'));
        $this->assertEqualsCanonicalizing(['CRM_LOGIN_TC_004', 'CRM_CUST_TC_002'], array_column($r['excluded'], 'tc'));
        $this->assertSame(['REQ-LOGIN-99'], $r['no_case']);
        $this->assertSame(['CUST'], $r['dependent']);
        $this->assertSame(8.0, $r['minutes']);
    }

    public function test_page_lists_the_choice_and_needs_report_access()
    {
        $this->actingAs($this->qa)->get('/projects/CRM/reports/select?req[]=REQ-LOGIN-01&budget=30')->assertOk()
            ->assertInertia(fn ($page) => $page->component('projects/reports/select')->where('result.picked.0.tc', 'CRM_LOGIN_TC_001'));
        $this->actingAs($this->qa)->get('/projects/CRM/reports/select')->assertInertia(fn ($page) => $page->where('result', null));
        $this->actingAs($this->qa)->get('/projects/CRM/reports/select?req[]=REQ-LOGIN-01&budget=0')->assertSessionHasErrors('budget');
    }
}
