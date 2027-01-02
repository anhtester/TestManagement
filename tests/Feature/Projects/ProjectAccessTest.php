<?php

namespace Tests\Feature\Projects;

use App\Enums\Platform;
use App\Models\Project;
use App\Models\TestCase as TestCaseModel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

class ProjectAccessTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    public function test_only_admin_creates_projects_and_manager_is_optional()
    {
        $admin = $this->admin();
        $pmUser = User::factory()->create();

        // hệ thống mới cài chỉ có Admin: tạo dự án trước, chỉ định PM sau
        $this->actingAs($admin)->post('/projects', ['code' => 'NEW', 'name' => 'New', 'manager_ids' => []])->assertRedirect('/projects/NEW');
        $this->get('/projects/NEW')->assertOk();
        $this->get('/projects/NEW/members')->assertOk();
        $this->post('/projects', ['code' => 'BAD', 'name' => 'Bad', 'manager_ids' => [999999]])->assertSessionHasErrors('manager_ids.0');
        $this->actingAs($admin)->post('/projects', ['code' => 'BK', 'name' => 'Book API', 'namespace' => '_book-api', 'manager_ids' => [$pmUser->id]])
            ->assertRedirect('/projects/BK');

        $project = Project::where('code', 'BK')->firstOrFail();
        $this->assertSame(['project_manager'], $pmUser->rolesInProject($project));

        $this->actingAs($pmUser)->post('/projects', ['code' => 'X1', 'name' => 'X', 'manager_ids' => [$pmUser->id]])->assertForbidden();
    }

    public function test_members_see_only_their_projects()
    {
        $crm = $this->project('CRM');
        $bk = $this->project('BK');
        $qa = $this->member($crm, ['qa']);

        $this->actingAs($qa)->get('/projects')->assertInertia(fn ($p) => $p->count('projects', 1)->where('projects.0.code', 'CRM'));
        $this->actingAs($qa)->get('/projects/CRM')->assertOk();
        $this->actingAs($qa)->get('/projects/BK')->assertForbidden();
        $this->actingAs($this->admin())->get('/projects/BK')->assertOk(); // Admin thấy mọi project
    }

    public function test_pm_edits_project_and_modules_others_cannot()
    {
        $project = $this->project();
        $pm = $this->member($project, ['project_manager']);
        $dev = $this->member($project, ['developer']);

        $this->actingAs($pm)->patch('/projects/CRM', ['name' => 'Perfex CRM 2'])->assertSessionHasNoErrors();
        $this->assertSame('Perfex CRM 2', $project->fresh()->name);
        $this->actingAs($dev)->patch('/projects/CRM', ['name' => 'Hack'])->assertForbidden();

        $this->actingAs($pm)->post('/projects/CRM/modules', ['prefix' => 'LOGIN', 'name' => 'Đăng nhập'])->assertSessionHasNoErrors();
        $this->actingAs($pm)->post('/projects/CRM/modules', ['prefix' => 'LOGIN', 'name' => 'Trùng'])->assertSessionHasErrors('prefix');
        $this->actingAs($dev)->post('/projects/CRM/modules', ['prefix' => 'CUST', 'name' => 'Khách hàng'])->assertForbidden();
    }

    public function test_module_prefix_is_locked_once_it_has_test_cases()
    {
        $project = $this->project();
        $pm = $this->member($project, ['project_manager']);
        $module = $project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập']);
        $tc = new TestCaseModel(['project_id' => $project->id, 'module_id' => $module->id]);
        $tc->applyVersioned(['tc_id' => 'CRM_LOGIN_TC_001', 'platform' => Platform::Web, 'scenario' => 'x'], 'upload');

        $this->actingAs($pm)->patch("/projects/CRM/modules/{$module->id}", ['prefix' => 'AUTH', 'name' => 'Đăng nhập'])
            ->assertSessionHasErrors('prefix');
        $this->actingAs($pm)->patch("/projects/CRM/modules/{$module->id}", ['prefix' => 'LOGIN', 'name' => 'Xác thực'])
            ->assertSessionHasNoErrors();
    }
}
