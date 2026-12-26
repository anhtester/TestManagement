<?php

namespace Tests\Feature\Admin;

use App\Enums\Platform;
use App\Enums\ProjectRole;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\TestCase as TestCaseModel;
use App\Models\User;
use App\Services\MembershipService;
use App\Support\Translations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Admin chỉnh quyền theo vai trò, áp dụng cho mọi project (docs/PLAN.md mục 9.1). */
class RolePermissionTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    /** @return list<string> */
    private function defaults(string $role): array
    {
        return ProjectRole::from($role)->permissions();
    }

    public function test_only_admin_opens_and_changes_role_permissions()
    {
        $project = $this->project();
        $pm = $this->member($project, ['project_manager']);

        $this->actingAs($pm)->get('/admin/roles')->assertForbidden();
        $this->actingAs($pm)->patch('/admin/roles', ['roles' => ['project_manager' => []]])->assertForbidden();
        $this->actingAs($this->admin())->get('/admin/roles')->assertOk()
            ->assertInertia(fn ($p) => $p->component('admin/roles')->count('roles', 4)->where('roles.0.name', 'project_manager')->where('roles.0.members', 1));
    }

    public function test_change_applies_at_once_to_every_project_and_only_to_that_role()
    {
        $crm = $this->project();
        $erp = $this->project('ERP');
        $dev = $this->member($crm, ['developer']);
        $dev2 = $this->member($erp, ['developer']);
        $ba = $this->member($crm, ['ba']);
        $this->assertFalse($dev->canInProject($crm, 'test_case.edit'));

        $next = [...array_diff($this->defaults('developer'), ['bug.create']), 'test_case.edit'];
        $this->actingAs($this->admin())->patch('/admin/roles', ['roles' => ['developer' => $next]])->assertRedirect();

        $this->assertTrue($dev->canInProject($crm, 'test_case.edit'));
        $this->assertTrue($dev2->canInProject($erp, 'test_case.edit'));
        $this->assertFalse($dev->canInProject($crm, 'bug.create'));
        $this->assertFalse($ba->canInProject($crm, 'test_case.edit'));
        $this->assertTrue($ba->canInProject($crm, 'bug.create'));
    }

    public function test_member_page_uses_the_edited_role_and_personal_overrides_still_win()
    {
        $project = $this->project();
        $pm = $this->member($project, ['project_manager']);
        $dev = $this->member($project, ['developer']);
        $this->actingAs($pm)->post("/projects/CRM/members/{$dev->id}/permission", ['permission' => 'comment.create', 'allowed' => false]);

        $this->actingAs($this->admin())->patch('/admin/roles', ['roles' => ['developer' => [...$this->defaults('developer'), 'test_case.edit']]]);

        $members = $this->actingAs($pm)->get('/projects/CRM/members')->viewData('page')['props']['members'];
        $matrix = collect($members)->firstWhere('id', $dev->id)['permissions'];
        $this->assertSame(['default' => true, 'effective' => true, 'grantable' => true], $matrix['test_case.edit']);
        $this->assertSame(['default' => true, 'effective' => false, 'grantable' => true], $matrix['comment.create']);
        $this->assertFalse($dev->canInProject($project, 'comment.create'));

        // PM tắt riêng quyền vừa được cấp theo vai trò: phải có tác dụng thật
        $this->actingAs($pm)->post("/projects/CRM/members/{$dev->id}/permission", ['permission' => 'test_case.edit', 'allowed' => false]);
        $this->assertFalse($dev->canInProject($project, 'test_case.edit'));
    }

    public function test_locked_permissions_cannot_be_moved_between_roles()
    {
        $project = $this->project();
        $pm = $this->member($project, ['project_manager']);
        $qa = $this->member($project, ['qa']);

        $this->actingAs($this->admin())->patch('/admin/roles', ['roles' => [
            'project_manager' => [],
            'qa' => ['member.manage', 'project.manage'],
        ]])->assertRedirect();

        foreach (ProjectRole::LOCKED as $permission) {
            $this->assertTrue($pm->canInProject($project, $permission), $permission);
        }

        $this->assertFalse($pm->canInProject($project, 'module.manage'));
        $this->assertFalse($qa->canInProject($project, 'member.manage'));
        $this->assertFalse($qa->canInProject($project, 'project.manage'));
        $this->assertTrue($qa->canInProject($project, 'project.view'));
        $this->assertFalse($qa->canInProject($project, 'test_case.view')); // quyền xem từng phần thì tắt được
    }

    public function test_admin_creates_a_role_picks_permissions_and_pm_assigns_it()
    {
        $project = $this->project();
        $pm = $this->member($project, ['project_manager']);
        $admin = $this->admin();

        $this->actingAs($admin)->post('/admin/roles', ['label' => 'Người duyệt', 'description' => 'Duyệt test case'])
            ->assertRedirect('/admin/roles?role=nguoi_duyet');
        $this->actingAs($admin)->patch('/admin/roles', ['roles' => ['nguoi_duyet' => ['test_case.review']]])->assertRedirect();

        $user = User::factory()->create();
        $this->actingAs($pm)->post('/projects/CRM/members', ['user_id' => $user->id, 'roles' => ['nguoi_duyet']])->assertSessionHasNoErrors();

        $this->assertTrue($user->canInProject($project, 'project.view'));
        $this->assertTrue($user->canInProject($project, 'test_case.review'));
        $this->assertTrue($user->canInProject($project, 'test_case.view')); // duyệt thì tự kèm quyền xem
        $this->assertFalse($user->canInProject($project, 'requirement.view'));
        $this->assertFalse($user->canInProject($project, 'task.create'));

        // tên vai trò tự tạo hiện đúng ở mọi trang
        $props = $this->actingAs($user)->get('/projects/CRM/members')->assertOk()->viewData('page')['props'];
        $this->assertSame('Người duyệt', ((array) $props['roleLabels'])['roles.nguoi_duyet']);

        // Admin tạo tài khoản mới với vai trò này được
        $this->actingAs($admin)->post('/admin/users', ['name' => 'Mới', 'email' => 'moi@example.com', 'project_id' => $project->id, 'roles' => ['nguoi_duyet']])
            ->assertSessionHasNoErrors();
    }

    public function test_duplicating_a_role_copies_its_current_permissions_except_manager_only_ones()
    {
        $project = $this->project();
        $admin = $this->admin();
        $this->actingAs($admin)->patch('/admin/roles', ['roles' => ['project_manager' => array_values(array_diff(ProjectRole::allPermissions(), ['audit.view']))]]);
        $this->actingAs($admin)->post('/admin/roles', ['label' => 'Phó PM', 'copy_from' => 'project_manager'])->assertSessionHasNoErrors();

        $deputy = $this->member($project, ['pho_pm']);
        $this->assertTrue($deputy->canInProject($project, 'module.manage'));
        $this->assertFalse($deputy->canInProject($project, 'audit.view'));     // theo bộ đang dùng, không theo mặc định
        $this->assertFalse($deputy->canInProject($project, 'member.manage'));  // chỉ Project Manager
        $this->assertFalse($deputy->canInProject($project, 'project.manage'));
    }

    public function test_role_without_test_case_view_cannot_read_test_case_history()
    {
        $project = $this->project();
        $this->actingAs($this->admin())->post('/admin/roles', ['label' => 'Chỉ xem project']);
        $viewer = $this->member($project, ['chi_xem_project']);
        $module = $project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập']);
        $tc = new TestCaseModel(['project_id' => $project->id, 'module_id' => $module->id]);
        $tc->applyVersioned(['tc_id' => 'CRM_LOGIN_TC_001', 'platform' => Platform::Web, 'scenario' => 'x', 'steps' => 'y'], 'upload');

        $this->actingAs($viewer)->get('/projects/CRM')->assertOk();
        $this->actingAs($viewer)->getJson("/projects/CRM/history/test_case/{$tc->id}")->assertForbidden();
    }

    public function test_custom_roles_are_renamed_and_deleted_only_when_unused_and_everything_is_audited()
    {
        $project = $this->project();
        $admin = $this->admin();
        $this->actingAs($admin)->post('/admin/roles', ['label' => 'Reviewer']);
        $role = Role::query()->where('name', 'reviewer')->firstOrFail();
        $user = $this->member($project, ['reviewer']);

        $this->actingAs($admin)->patch("/admin/roles/{$role->id}", ['label' => 'Reviewer chính', 'description' => 'Duyệt'])->assertSessionHasNoErrors();
        $this->assertSame(['reviewer'], $user->rolesInProject($project)); // đổi tên không làm mất người

        $this->actingAs($admin)->delete("/admin/roles/{$role->id}")->assertStatus(422);
        app(MembershipService::class)->setRoles($project, $user, [], $admin);
        $this->actingAs($admin)->delete("/admin/roles/{$role->id}")->assertRedirect('/admin/roles');
        $this->assertDatabaseMissing('roles', ['name' => 'reviewer']);

        $events = AuditLog::query()->where('log_name', 'role')->orderBy('id')->pluck('event')->all();
        $this->assertSame(['role_created', 'role_permissions_changed', 'role_updated', 'role_deleted'], $events);
        $rows = $this->actingAs($admin)->get('/admin/audit?log=role&event=role_deleted')->viewData('page')['props']['logs']['data'];
        $this->assertSame('Reviewer chính', $rows[0]['subject']); // đã xoá vẫn đọc được tên
    }

    public function test_built_in_roles_keep_their_names_and_custom_names_are_unique()
    {
        $this->actingAs($this->admin());
        $qa = Role::query()->where('name', 'qa')->firstOrFail();
        $this->patch("/admin/roles/{$qa->id}", ['label' => 'Khác'])->assertStatus(422);
        $this->delete("/admin/roles/{$qa->id}")->assertStatus(422);

        $this->post('/admin/roles', ['label' => 'Reviewer'])->assertSessionHasNoErrors();
        $this->post('/admin/roles', ['label' => 'reviewer '])->assertSessionHasErrors('label');
        $this->post('/admin/roles', ['label' => 'project manager'])->assertSessionHasErrors('label');
        $this->post('/admin/roles', ['label' => 'ADMIN'])->assertSessionHasErrors('label');
        $this->post('/admin/roles', ['label' => 'Khác', 'copy_from' => 'khong_co'])->assertSessionHasErrors('copy_from');

        // tên khác nhau nhưng ra cùng mã: tự thêm số
        $this->post('/admin/roles', ['label' => 'Réviewer'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('roles', ['name' => 'reviewer_2', 'label' => 'Réviewer']);
    }

    public function test_non_admins_cannot_manage_custom_roles()
    {
        $pm = $this->member($this->project(), ['project_manager']);
        $role = Role::query()->create(['name' => 'tam', 'guard_name' => 'web', 'label' => 'Tạm']);

        $this->actingAs($pm)->post('/admin/roles', ['label' => 'X'])->assertForbidden();
        $this->actingAs($pm)->patch("/admin/roles/{$role->id}", ['label' => 'X'])->assertForbidden();
        $this->actingAs($pm)->delete("/admin/roles/{$role->id}")->assertForbidden();
    }

    public function test_change_is_audited_with_what_was_granted_and_revoked()
    {
        $admin = $this->admin();
        $next = [...array_diff($this->defaults('ba'), ['test_case.review']), 'test_case.edit'];
        $this->actingAs($admin)->patch('/admin/roles', ['roles' => ['ba' => $next, 'qa' => $this->defaults('qa')]]);

        $logs = AuditLog::query()->where('log_name', 'role')->get();
        $this->assertCount(1, $logs); // vai trò không đổi gì thì không ghi
        $this->assertSame($admin->id, $logs[0]->causer_id);
        $this->assertSame('ba', $logs[0]->properties['role']);
        $this->assertSame(['test_case.edit'], $logs[0]->properties['granted']);
        $this->assertSame(['test_case.review'], $logs[0]->properties['revoked']);

        $rows = $this->actingAs($admin)->get('/admin/audit?log=role')->viewData('page')['props']['logs']['data'];
        $this->assertSame(['role', 'BA'], [$rows[0]['subject_type'], $rows[0]['subject']]);
    }

    public function test_unknown_roles_and_permissions_are_rejected()
    {
        $this->actingAs($this->admin());
        $this->patchJson('/admin/roles', ['roles' => ['hacker' => []]])->assertJsonValidationErrors('roles');
        $this->patchJson('/admin/roles', ['roles' => ['qa' => ['users.delete']]])->assertJsonValidationErrors('roles.qa.0');
    }

    public function test_every_permission_is_shown_once_and_translated()
    {
        $shown = array_merge(...array_values(ProjectRole::GROUPS));
        $this->assertEqualsCanonicalizing(ProjectRole::allPermissions(), $shown);

        foreach (['vi', 'en'] as $locale) {
            foreach ([...$shown, ...array_map(fn ($g) => "group.{$g}", array_keys(ProjectRole::GROUPS))] as $key) {
                $this->assertArrayHasKey("perm.{$key}", Translations::for($locale));
            }

            // màn Vai trò nói rõ quyền này mở những tính năng nào
            foreach ($shown as $key) {
                $this->assertArrayHasKey("perm.{$key}_help", Translations::for($locale));
            }
        }
    }
}
