<?php

namespace Tests\Feature\Projects;

use App\Models\User;
use App\Services\MembershipService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** PM gán thành viên và phân quyền chi tiết từng người (docs/PLAN.md mục 9.1). */
class MemberPermissionTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    public function test_pm_adds_existing_users_with_dev_ba_qa_roles_but_not_pm()
    {
        $project = $this->project();
        $pm = $this->member($project, ['project_manager']);
        $someone = User::factory()->create();

        $this->actingAs($pm)->post('/projects/CRM/members', ['user_id' => $someone->id, 'roles' => ['project_manager']])
            ->assertSessionHasErrors('roles.0');
        $this->actingAs($pm)->post('/projects/CRM/members', ['user_id' => $someone->id, 'roles' => ['qa', 'ba']])
            ->assertSessionHasNoErrors();

        $this->assertSame(['ba', 'qa'], $someone->rolesInProject($project));
        $this->assertTrue($someone->canInProject($project, 'test_case.import')); // quyền cộng dồn
        $this->assertTrue($someone->canInProject($project, 'epic_story.edit'));
        $this->assertDatabaseHas('activity_log', ['event' => 'member_added', 'subject_id' => $project->id]);
    }

    public function test_member_list_filters_without_offering_hidden_members_as_candidates()
    {
        $project = $this->project();
        $pm = $this->member($project, ['project_manager']);
        $pm->forceFill(['name' => 'Lê Quản Lý', 'email' => 'pm@example.com'])->save(); // tên ngẫu nhiên có khi trùng chữ đang tìm
        $qa = $this->member($project, ['qa', 'ba']);
        $qa->forceFill(['name' => 'Đặng Thử'])->save();
        $dev = $this->member($project, ['developer']);
        $dev->forceFill(['name' => 'Trần Lập Trình', 'email' => 'dev@example.com', 'disabled_at' => now()])->save();
        $outsider = User::factory()->create();
        $props = fn (array $query) => $this->actingAs($pm)->get('/projects/CRM/members?'.http_build_query($query))->assertOk()->inertiaProps();
        $ids = fn (array $query) => collect($props($query)['members'])->pluck('id')->sort()->values()->all();

        $this->assertSame([$pm->id, $qa->id, $dev->id], $ids([]));
        $this->assertSame([$qa->id], $ids(['q' => 'dang thu']));
        $this->assertSame([$qa->id], $ids(['role' => 'ba']));
        $this->assertSame([$dev->id], $ids(['status' => 'disabled']));
        $this->assertSame([$pm->id, $qa->id], $ids(['status' => 'active']));
        $this->assertSame([$outsider->id], collect($props(['role' => 'ba'])['candidates'])->pluck('id')->all());
    }

    public function test_role_defaults_follow_the_matrix()
    {
        $project = $this->project();
        $dev = $this->member($project, ['developer']);
        $qa = $this->member($project, ['qa']);
        $ba = $this->member($project, ['ba']);

        $this->assertTrue($dev->canInProject($project, 'test_case.view'));
        $this->assertFalse($dev->canInProject($project, 'test_case.edit'));
        $this->assertFalse($dev->canInProject($project, 'bug.edit'));
        $this->assertTrue($qa->canInProject($project, 'test_case.delete'));
        $this->assertFalse($qa->canInProject($project, 'epic_story.edit'));
        $this->assertTrue($ba->canInProject($project, 'test_case.review'));
        $this->assertFalse($ba->canInProject($project, 'test_case.import'));
        $this->assertFalse($qa->canInProject($project, 'member.manage'));
    }

    public function test_pm_turns_individual_permissions_on_and_off_per_member()
    {
        $project = $this->project();
        $other = $this->project('BK');
        $pm = $this->member($project, ['project_manager']);
        $dev = $this->member($project, ['developer']);
        app(MembershipService::class)->setRoles($other, $dev, ['developer'], null);

        $this->actingAs($pm)->post("/projects/CRM/members/{$dev->id}/permission", ['permission' => 'test_case.edit', 'allowed' => true]);
        $this->assertTrue($dev->canInProject($project, 'test_case.edit'));
        $this->assertFalse($dev->canInProject($other, 'test_case.edit')); // chỉ có hiệu lực trong project đó

        $this->actingAs($pm)->post("/projects/CRM/members/{$dev->id}/permission", ['permission' => 'comment.create', 'allowed' => false]);
        $this->assertFalse($dev->canInProject($project, 'comment.create'));
        $this->assertTrue($dev->canInProject($other, 'comment.create'));

        // quyền xem không tắt được
        $this->actingAs($pm)->post("/projects/CRM/members/{$dev->id}/permission", ['permission' => 'test_case.view', 'allowed' => false])
            ->assertSessionHasErrors('permission');

        $this->actingAs($pm)->post("/projects/CRM/members/{$dev->id}/reset");
        $this->assertFalse($dev->canInProject($project, 'test_case.edit'));
        $this->assertTrue($dev->canInProject($project, 'comment.create'));
        $this->assertDatabaseHas('activity_log', ['event' => 'permission_changed', 'subject_id' => $project->id]);
    }

    public function test_pm_cannot_touch_self_or_other_managers_but_admin_may_remove_even_the_last_one()
    {
        $project = $this->project();
        $pm = $this->member($project, ['project_manager']);
        $pm2 = $this->member($project, ['project_manager']);
        $qa = $this->member($project, ['qa']);

        $this->actingAs($pm)->patch("/projects/CRM/members/{$pm->id}", ['roles' => ['qa']])->assertForbidden();
        $this->actingAs($pm)->delete("/projects/CRM/members/{$pm2->id}")->assertForbidden();
        $this->actingAs($qa)->post("/projects/CRM/members/{$pm->id}/permission", ['permission' => 'bug.edit', 'allowed' => false])->assertForbidden();

        $admin = $this->admin();
        $last = fn () => collect($this->actingAs($admin)->get('/projects/CRM/members')->assertOk()->inertiaProps('members'))->pluck('last_manager', 'id')->all();
        $this->assertSame([false, false], [$last()[$pm->id], $last()[$pm2->id]]);
        $this->actingAs($admin)->delete("/projects/CRM/members/{$pm2->id}")->assertRedirect();
        $this->assertSame([true, false], [$last()[$pm->id], $last()[$qa->id]]);
        $this->actingAs($admin)->delete("/projects/CRM/members/{$pm->id}")->assertSessionHas('inertia.flash_data.toast.type', 'success'); // PM cuối cùng
        $this->assertFalse($pm->fresh()->isMemberOf($project));
    }

    public function test_removed_member_loses_access_and_overrides()
    {
        $project = $this->project();
        $pm = $this->member($project, ['project_manager']);
        $dev = $this->member($project, ['developer']);
        $this->actingAs($pm)->post("/projects/CRM/members/{$dev->id}/permission", ['permission' => 'test_case.edit', 'allowed' => true]);

        $this->actingAs($pm)->delete("/projects/CRM/members/{$dev->id}")->assertRedirect();

        $this->assertFalse($dev->isMemberOf($project));
        $this->assertFalse($dev->canInProject($project, 'test_case.edit'));
        $this->actingAs($dev)->get('/projects/CRM')->assertForbidden();
    }
}
