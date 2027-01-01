<?php

namespace Tests\Feature\Projects;

use App\Models\AutomationRun;
use App\Models\ChangeRequest;
use App\Models\Milestone;
use App\Models\Module;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\TestCase as TestCaseModel;
use App\Models\TestRun;
use App\Models\TestSuite;
use App\Models\User;
use App\TestRuns\TestRunService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Form sửa mốc release, bộ test, change request, lần chạy: lưu từ trang mở từ trước không đè phần người khác vừa đổi */
class EditGuardTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private Project $project;

    private User $pm;

    private User $other;

    private Module $module;

    /** @var array<int, int> số của test case => id */
    private array $cases = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = $this->project();
        $this->pm = $this->member($this->project, ['project_manager']);
        $this->other = $this->member($this->project, ['project_manager']);
        $this->module = $this->project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập', 'folder' => 'login']);

        foreach ([1, 2, 3] as $n) {
            $case = new TestCaseModel(['project_id' => $this->project->id, 'module_id' => $this->module->id]);
            $case->applyVersioned(['tc_id' => "CRM_LOGIN_TC_00{$n}", 'platform' => 'web', 'scenario' => "Kịch bản {$n}"], 'upload');
            $this->cases[$n] = $case->id;
        }

        $this->actingAs($this->pm);
    }

    /** @return array<string, mixed> */
    private function props(string $path): array
    {
        return json_decode((string) json_encode($this->actingAs($this->pm)->get("/projects/CRM/{$path}")->assertOk()->viewData('page')['props']), true);
    }

    /**
     * Gửi như form: mọi ô đang hiện, tên các ô đã sửa, dấu vết lúc mở.
     *
     * @param  array<string, mixed>  $opened  các ô lúc mở form
     * @param  array<string, mixed>  $mine  các ô người dùng sửa
     * @param  array<string, string>  $seen
     * @return array<string, mixed>
     */
    private static function sent(array $opened, array $mine, array $seen): array
    {
        return [...$opened, ...$mine, 'changed' => array_keys($mine), 'seen' => $seen];
    }

    public function test_an_old_milestone_form_keeps_what_others_changed()
    {
        $this->post('/projects/CRM/plans', ['name' => 'Release 1.0', 'status' => 'active', 'scope' => [], 'criteria' => $this->props('plans/new')['criteria'], 'objectives' => 'Cũ'])->assertSessionHasNoErrors();
        $page = $this->props('plans/release_1.0/edit');
        $opened = [...array_intersect_key($page['milestone'], array_flip(['name', 'slug', 'version', 'status', 'starts_on', 'due_on', 'description', 'objectives', 'out_of_scope', 'scope'])), 'criteria' => $page['criteria']];

        // trong lúc form mở: người khác kết thúc mốc, thêm phạm vi, đổi ngưỡng
        $criteria = $page['criteria'];
        $criteria[0]['threshold'] = 77;
        $scope = [['module_id' => $this->module->id, 'platform' => 'web']];
        $this->actingAs($this->other)->patch('/projects/CRM/plans/release_1.0', [...$opened, 'status' => 'done', 'scope' => $scope, 'criteria' => $criteria, 'objectives' => 'Của người kia'])->assertSessionHasNoErrors();

        $this->actingAs($this->pm)->patch('/projects/CRM/plans/release_1.0', self::sent($opened, ['description' => 'Mô tả của tôi'], $page['seen']))->assertSessionHasNoErrors();
        $m = Milestone::query()->sole();
        $this->assertSame(['done', 'Mô tả của tôi', 'Của người kia', $scope], [$m->status, $m->description, $m->objectives, array_map(fn (array $p) => ['module_id' => $p['module_id'], 'platform' => $p['platform']], $m->scope)]);
        $this->assertEquals(77, $m->criteria[0]['threshold']);

        // cùng một ô: không ghi, nói rõ ai sửa ô nào
        $seen = $this->props('plans/release_1.0/edit')['seen'];
        $this->actingAs($this->other)->patch('/projects/CRM/plans/release_1.0', self::sent($opened, ['objectives' => 'Lần hai'], $seen))->assertSessionHasNoErrors();
        $this->actingAs($this->pm)->patch('/projects/CRM/plans/release_1.0', self::sent($opened, ['objectives' => 'Của tôi'], $page['seen']))
            ->assertSessionHasErrors(['form' => __('assets.changed_since', ['key' => 'Release 1.0', 'name' => $this->other->name, 'fields' => __('audit.field.objectives')])]);
        $this->assertSame('Lần hai', $m->refresh()->objectives);

        // ô bắt buộc mà xoá trống vẫn bị chặn như trước
        $this->patch('/projects/CRM/plans/release_1.0', self::sent($opened, ['name' => ''], $this->props('plans/release_1.0/edit')['seen']))->assertSessionHasErrors('name');
    }

    public function test_renaming_a_suite_keeps_the_test_cases_others_added_and_deprecated_ones()
    {
        $this->post('/projects/CRM/plans/suites', ['name' => 'Smoke', 'platform' => 'web', 'test_cases' => [$this->cases[1], $this->cases[2]]])->assertSessionHasNoErrors();
        $suite = TestSuite::query()->sole();
        TestCaseModel::query()->whereKey($this->cases[2])->update(['is_deprecated' => true]);
        $page = $this->props("plans/suites/{$suite->id}/edit");
        $opened = array_intersect_key($page['suite'], array_flip(['name', 'description', 'platform', 'test_cases']));
        $this->assertSame([$this->cases[1]], $opened['test_cases']);

        $this->actingAs($this->other)->patch("/projects/CRM/plans/suites/{$suite->id}", ['name' => 'Smoke', 'platform' => 'web', 'test_cases' => array_values($this->cases)])->assertSessionHasNoErrors();
        $this->actingAs($this->pm)->patch("/projects/CRM/plans/suites/{$suite->id}", self::sent($opened, ['name' => 'Smoke web'], $page['seen']))->assertSessionHasNoErrors();

        $this->assertSame('Smoke web', $suite->refresh()->name);
        $this->assertEqualsCanonicalizing(array_values($this->cases), $suite->testCases()->pluck('test_cases.id')->all());

        $this->patch("/projects/CRM/plans/suites/{$suite->id}", self::sent($opened, ['test_cases' => [$this->cases[1]]], $page['seen']))->assertSessionHasErrors('form');
        $this->assertSame(3, $suite->testCases()->count());
    }

    public function test_an_old_change_request_form_keeps_requirements_others_added()
    {
        foreach ([1, 2] as $n) {
            (new Requirement(['project_id' => $this->project->id, 'module_id' => $this->module->id]))->applyVersioned(['req_id' => "REQ-LOGIN-0{$n}", 'title' => "Yêu cầu {$n}"], 'upload');
        }

        $base = '/projects/CRM/requirements/change-requests';
        $this->post($base, ['code' => 'PO-1', 'title' => 'Đổi form', 'requirements' => ['REQ-LOGIN-01' => 'changed']])->assertSessionHasNoErrors();
        $change = ChangeRequest::query()->sole();
        $page = $this->props("requirements/change-requests/{$change->id}/edit");
        $opened = array_intersect_key($page['change'], array_flip(['code', 'title', 'module_id', 'ticket', 'changed_on', 'description', 'requirements']));

        $this->actingAs($this->other)->patch("{$base}/{$change->id}", [...$opened, 'requirements' => ['REQ-LOGIN-01' => 'changed', 'REQ-LOGIN-02' => 'added']])->assertSessionHasNoErrors();
        $this->actingAs($this->pm)->patch("{$base}/{$change->id}", self::sent($opened, ['title' => 'Tên mới'], $page['seen']))->assertSessionHasNoErrors();

        $this->assertSame('Tên mới', $change->refresh()->title);
        $this->assertEquals(['REQ-LOGIN-01' => 'changed', 'REQ-LOGIN-02' => 'added'], $change->requirements()->pluck('kind', 'req_key')->all());

        $this->patch("{$base}/{$change->id}", self::sent($opened, ['requirements' => ['REQ-LOGIN-01' => 'removed']], $page['seen']))->assertSessionHasErrors('form');
        $this->assertSame(2, $change->requirements()->count());
    }

    public function test_an_old_run_form_keeps_what_others_changed()
    {
        $run = app(TestRunService::class)->create($this->project, $this->pm, ['name' => 'Đợt 1', 'platform' => 'web', 'build' => '1.0'], [$this->cases[1]]);
        $seen = $this->props("run/{$run->key()}")['run']['seen'];
        $opened = ['name' => 'Đợt 1', 'module_id' => null, 'milestone_id' => null, 'environment' => '', 'build' => '1.0', 'device' => '', 'note' => ''];

        $this->actingAs($this->other)->patch("/projects/CRM/run/{$run->key()}", [...$opened, 'build' => '1.1', 'module_id' => $this->module->id])->assertSessionHasNoErrors();
        $this->actingAs($this->pm)->patch("/projects/CRM/run/{$run->key()}", self::sent($opened, ['note' => 'Ghi chú của tôi'], $seen))->assertSessionHasNoErrors();
        $run = TestRun::query()->sole();
        $this->assertSame(['1.1', $this->module->id, 'Ghi chú của tôi'], [$run->build, $run->module_id, $run->note]);

        $this->patch("/projects/CRM/run/{$run->key()}", self::sent($opened, ['build' => '1.2'], $seen))->assertSessionHasErrors('form');
        $this->assertSame('1.1', $run->refresh()->build);
        // hai người sửa giống hệt nhau thì không có gì để báo
        $this->patch("/projects/CRM/run/{$run->key()}", self::sent($opened, ['build' => '1.1'], $seen))->assertSessionHasNoErrors();
        // trang cũ không gửi dấu vết: như trước
        $this->patch("/projects/CRM/run/{$run->key()}", [...$opened, 'build' => '2.0'])->assertSessionHasNoErrors();
        $this->assertSame('2.0', $run->refresh()->build);
    }

    public function test_an_old_automation_form_keeps_the_milestone_others_picked()
    {
        $milestone = Milestone::query()->create(['project_id' => $this->project->id, 'slug' => 'r1', 'name' => 'R1', 'status' => 'active']);
        $run = AutomationRun::query()->create(['project_id' => $this->project->id, 'number' => 1, 'name' => 'CI', 'format' => 'junit', 'source' => 'upload', 'started_at' => now(), 'created_by' => $this->pm->id]);
        $seen = $this->props("automation/{$run->key()}")['run']['seen'];

        $this->actingAs($this->other)->patch("/projects/CRM/automation/{$run->key()}", ['milestone_id' => $milestone->id, 'report_url' => null])->assertSessionHasNoErrors();
        $this->actingAs($this->pm)->patch("/projects/CRM/automation/{$run->key()}", self::sent(['milestone_id' => null, 'report_url' => null], ['report_url' => 'https://ci.example.test/1'], $seen))->assertSessionHasNoErrors();
        $this->assertSame([$milestone->id, 'https://ci.example.test/1'], [$run->refresh()->milestone_id, $run->report_url]);

        $this->patch("/projects/CRM/automation/{$run->key()}", self::sent(['milestone_id' => null, 'report_url' => null], ['milestone_id' => null], [...$seen, 'milestone_id' => 'khac']))->assertSessionHasErrors('form');
    }
}
