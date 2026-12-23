<?php

namespace Tests\Feature;

use App\Models\Milestone;
use App\Models\Project;
use App\Models\User;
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
}
