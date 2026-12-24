<?php

namespace Tests\Feature;

use App\Models\Milestone;
use App\Models\Project;
use App\Models\TestCase as TestCaseModel;
use App\Models\User;
use App\WorkItems\WorkItemService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_users_can_visit_the_dashboard()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->get(route('dashboard'));
        $response->assertOk();
    }

    public function test_a_role_without_test_case_access_sees_no_results()
    {
        $project = $this->project();
        $developer = $this->member($project, ['developer']);
        $this->actingAs($this->admin())->patch('/admin/roles', ['roles' => ['developer' => ['project.view']]])->assertRedirect();

        $this->actingAs($developer)->get('/dashboard')->assertOk()->assertInertia(fn ($p) => $p
            ->has('projects', 1)->where('projects.0.cases', null)->where('projects.0.coverage', null)->where('projects.0.open_runs', null)
            ->where('projects.0.attention.ambiguities', null)->where('projects.0.bugs.total', 0)->has('runs', 0)->has('milestones', 0));
    }

    public function test_it_only_counts_projects_the_user_belongs_to()
    {
        $mine = $this->project();
        $other = Project::create(['code' => 'BK', 'name' => 'Khác']);
        Milestone::create(['project_id' => $other->id, 'slug' => 'v1', 'name' => 'V1', 'status' => 'active', 'due_on' => '2026-12-30']);
        Milestone::create(['project_id' => $mine->id, 'slug' => 'v2', 'name' => 'V2', 'status' => 'active']);

        $this->actingAs($this->member($mine, ['project_manager']))->get('/dashboard')->assertInertia(fn ($p) => $p
            ->has('projects', 1)->where('projects.0.code', 'CRM')->has('milestones', 1)->where('milestones.0.slug', 'v2'));
    }

    public function test_the_calendar_shows_due_tickets_and_release_dates_of_my_projects()
    {
        $mine = $this->project();
        $other = $this->project('BK');
        $pm = $this->member($mine, ['project_manager']);
        $tickets = app(WorkItemService::class);
        $add = fn (Project $p, string $title, string $due, ?int $assignee = null) => $tickets->create($p, $this->admin(), ['type' => 'task', 'title' => $title, 'due_date' => $due, 'assignee_id' => $assignee]);
        $add($mine, 'Của tôi', '2026-12-29', $pm->id);
        $add($mine, 'Tuần đầu tháng sau', '2027-01-10');      // ngày cuối của lưới 6 tuần
        $add($mine, 'Ngoài lưới', '2027-01-11');
        $add($other, 'Dự án khác', '2026-12-29');
        Milestone::create(['project_id' => $mine->id, 'slug' => 'v1', 'name' => 'V1', 'status' => 'active', 'due_on' => '2026-12-30']);
        Milestone::create(['project_id' => $other->id, 'slug' => 'v2', 'name' => 'V2', 'status' => 'active', 'due_on' => '2026-12-30']);

        $titles = fn (string $query) => $this->actingAs($pm)->getJson("/dashboard/calendar?{$query}")->assertOk()->json('data.events.*.title');
        $this->assertSame(['V1', 'Của tôi', 'Tuần đầu tháng sau'], $titles('month=2026-12'));
        $this->assertSame(['V1', 'Của tôi'], $titles('month=2026-12&mine=1'));
        $this->actingAs($pm)->getJson('/dashboard/calendar?month=12-2026')->assertUnprocessable();
    }

    public function test_the_run_chart_lists_runs_oldest_first_and_respects_permissions()
    {
        $project = $this->project();
        $pm = $this->member($project, ['project_manager']);
        $developer = $this->member($project, ['developer']);
        $case = new TestCaseModel(['project_id' => $project->id, 'module_id' => $project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập'])->id]);
        $case->applyVersioned(['tc_id' => 'CRM_LOGIN_TC_001', 'platform' => 'web', 'scenario' => 'Đăng nhập'], 'upload');

        foreach (['2026-12-02', '2026-12-01'] as $i => $day) {
            $run = $project->testRuns()->create(['number' => $i + 1, 'name' => $day, 'platform' => 'web', 'status' => 'done', 'started_at' => $day]);
            $run->results()->create(['test_case_id' => $case->id, 'tc_id' => 'CRM_LOGIN_TC_001', 'result' => 'pass', 'position' => 1]);
        }

        $project->testRuns()->create(['number' => 3, 'name' => 'Rỗng', 'platform' => 'web', 'status' => 'open', 'started_at' => '2026-12-03']);

        $this->actingAs($pm)->getJson('/dashboard/runs')->assertOk()->assertJsonPath('data.0.runs.*.name', ['2026-12-01', '2026-12-02'])->assertJsonPath('data.0.runs.0.stats.pass', 1);

        $this->actingAs($this->admin())->patch('/admin/roles', ['roles' => ['developer' => ['project.view']]])->assertRedirect();
        $this->actingAs($developer)->getJson('/dashboard/runs')->assertOk()->assertJsonPath('data', []);
    }
}
