<?php

namespace Tests\Feature\Projects;

use App\Models\Project;
use App\Models\TestCase as TestCaseModel;
use App\Models\TestRun;
use App\Models\TestSuite;
use App\Models\User;
use App\TestRuns\TestRunService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Nhân bản lần chạy, bộ test (đợt 4) */
class DuplicateTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private Project $project;

    private User $qa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = $this->project();
        $this->qa = $this->member($this->project, ['qa']);
        $module = $this->project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập']);

        foreach (['001', '002', '003'] as $n) {
            TestCaseModel::create(['project_id' => $this->project->id, 'module_id' => $module->id, 'tc_id' => "CRM_LOGIN_TC_{$n}", 'platform' => 'web', 'scenario' => $n]);
        }
    }

    public function test_run_copy_keeps_cases_and_assignees_but_not_results()
    {
        $run = app(TestRunService::class)->create($this->project, $this->qa, ['name' => 'Smoke', 'platform' => 'web', 'environment' => 'Staging', 'build' => '1.2'], TestCaseModel::pluck('id')->all());
        $first = $run->results()->orderBy('id')->firstOrFail();
        $first->update(['assignee_id' => $this->qa->id, 'result' => 'fail']);
        TestCaseModel::where('tc_id', 'CRM_LOGIN_TC_003')->firstOrFail()->moveToTrash($this->qa);

        $this->actingAs($this->qa)->post('/projects/CRM/run/CRM-R1/duplicate')->assertRedirect('/projects/CRM/run/CRM-R2');
        $copy = TestRun::where('number', 2)->sole();
        $this->assertSame(['Bản sao: Smoke', 'Staging', '1.2', 2], [$copy->name, $copy->environment, $copy->build, $copy->results()->count()]);
        $this->assertSame(0, $copy->results()->whereNotNull('result')->count());
        $this->assertSame($this->qa->id, $copy->results()->where('test_case_id', $first->test_case_id)->value('assignee_id'));

        $this->actingAs($this->member($this->project, ['developer']))->post('/projects/CRM/run/CRM-R1/duplicate')->assertForbidden();
    }

    public function test_suite_copy_opens_a_prefilled_create_form()
    {
        $pm = $this->member($this->project, ['project_manager']);
        $this->actingAs($pm)->post('/projects/CRM/plans/suites', ['name' => 'Hồi quy', 'platform' => 'web', 'test_cases' => TestCaseModel::pluck('id')->all()])->assertSessionHasNoErrors();
        $suite = TestSuite::sole();

        $this->get("/projects/CRM/plans/suites/new?copy={$suite->id}")->assertInertia(fn ($p) => $p->where('suite', null)
            ->where('copy.name', 'Bản sao: Hồi quy')->where('copy.test_cases', TestCaseModel::orderBy('id')->pluck('id')->all()));
        $this->post('/projects/CRM/plans/suites', ['name' => 'Bản sao: Hồi quy', 'platform' => 'web', 'test_cases' => TestCaseModel::pluck('id')->all()])->assertSessionHasNoErrors();
        $this->assertSame(2, TestSuite::count());
    }
}
