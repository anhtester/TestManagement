<?php

namespace Tests\Feature\Admin;

use App\Models\Requirement;
use App\Models\User;
use App\Models\WorkItem;
use App\Services\MembershipService;
use App\WorkItems\Mentions;
use App\WorkItems\WorkItemAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Quyền xem mọi dự án, Admin cấp cho từng người (docs/PLAN.md mục 9.1). Mọi route ghi: PermissionCoverageTest. */
class ViewAllTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private function ceo(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['can_view_all' => true])->save();

        return $user;
    }

    public function test_only_admin_grants_and_revokes_it_and_it_is_logged()
    {
        $project = $this->project();
        $pm = $this->member($project, ['project_manager']);
        $user = User::factory()->create();
        $url = "/admin/users/{$user->id}/view-all";

        $this->actingAs($pm)->put($url, ['allowed' => true])->assertForbidden();
        $this->actingAs($user)->put($url, ['allowed' => true])->assertForbidden();
        $this->get('/projects/CRM')->assertForbidden();

        $admin = $this->admin();
        $this->actingAs($admin)->put($url, ['allowed' => true])->assertSessionHasNoErrors();
        $this->assertTrue($user->fresh()->can_view_all);
        $this->assertDatabaseHas('activity_log', ['log_name' => 'user', 'event' => 'updated', 'subject_id' => $user->id, 'causer_id' => $admin->id]);
        $this->actingAs($user->fresh())->get('/projects/CRM')->assertOk();

        $this->actingAs($admin)->put($url, ['allowed' => false]);
        $this->actingAs($user->fresh())->get('/projects/CRM')->assertForbidden();
        $this->actingAs($admin)->put("/admin/users/{$admin->id}/view-all", ['allowed' => true])->assertStatus(422);
    }

    public function test_it_can_be_set_when_the_account_is_created()
    {
        Notification::fake();
        $this->actingAs($this->admin())->post('/admin/users', ['name' => 'CEO', 'email' => 'ceo@example.com', 'can_view_all' => true])->assertSessionHasNoErrors();
        $this->post('/admin/users', ['name' => 'QA', 'email' => 'qa@example.com'])->assertSessionHasNoErrors();

        $this->assertTrue(User::where('email', 'ceo@example.com')->firstOrFail()->can_view_all);
        $this->assertFalse(User::where('email', 'qa@example.com')->firstOrFail()->can_view_all);
        $this->get('/admin/users?role=view_all')->assertInertia(fn ($p) => $p->count('users', 1)->where('users.0.email', 'ceo@example.com'));
    }

    public function test_sees_every_project_including_later_ones_everywhere()
    {
        $this->project('CRM');
        $ceo = $this->ceo();
        $this->project('BK');

        $this->actingAs($ceo)->get('/projects')->assertInertia(fn ($p) => $p->count('projects', 2)->where('can.create', false)->where('projects.0.my_roles', []));
        $this->get('/dashboard')->assertOk();
        $this->getJson('/search/projects')->assertJsonCount(2, 'data');

        foreach (['', '/requirements', '/test-cases', '/runs', '/members'] as $page) {
            $this->get("/projects/BK{$page}")->assertOk()->assertInertia(fn ($p) => $p->where('can.participate', false)->where('can.editTestCases', false));
        }
        foreach (['/admin/users', '/admin/roles', '/admin/general'] as $page) {
            $this->get($page)->assertForbidden();
        }
    }

    public function test_keeps_the_role_in_own_project_but_not_in_others()
    {
        $crm = $this->project('CRM');
        $this->project('BK');
        $qa = $this->member($crm, ['qa']);
        $qa->forceFill(['can_view_all' => true])->save();

        $this->actingAs($qa)->post('/projects/CRM/tickets', ['type' => 'task', 'title' => 'Việc'])->assertSessionHasNoErrors()->assertRedirect();
        $this->post('/projects/BK/tickets', ['type' => 'task', 'title' => 'Việc'])->assertForbidden();
        $this->assertSame(1, WorkItem::query()->count());
    }

    public function test_tickets_from_a_project_already_left_are_view_only()
    {
        $project = $this->project();
        $user = $this->member($project, ['developer']);
        $this->actingAs($user)->post('/projects/CRM/tickets', ['type' => 'task', 'title' => 'Việc'])->assertSessionHasNoErrors();
        $item = WorkItem::query()->firstOrFail();
        $this->assertTrue((new WorkItemAccess($user, $project))->transition($item));

        app(MembershipService::class)->setRoles($project, $user, [], null);
        $user->forceFill(['can_view_all' => true])->save();
        $access = new WorkItemAccess($user->fresh(), $project);
        $this->assertFalse($access->transition($item) || $access->edit($item) || $access->delete($item) || $access->comment());

        $this->actingAs($user->fresh())->get("/projects/CRM/ticket/{$item->key()}")->assertOk()
            ->assertInertia(fn ($p) => $p->where('ticket.can.edit', false)->where('ticket.can.watch', false)->where('ticket.can.comment', false));
        $this->patch("/projects/CRM/ticket/{$item->number}", ['status' => 'done'])->assertForbidden();
        $this->post("/projects/CRM/ticket/{$item->number}/watch", ['watch' => true])->assertForbidden();
        // bộ lọc đã lưu là của riêng mình, không phải dữ liệu dự án
        $this->post('/projects/CRM/saved-filters', ['name' => 'Gấp', 'filters' => ['type' => 'task']])->assertSessionHasNoErrors();
    }

    public function test_is_not_a_member_so_cannot_be_assigned_mentioned_or_use_tokens()
    {
        $project = $this->project();
        $ceo = $this->ceo();

        $this->assertFalse(Mentions::members($project)->contains('id', $ceo->id));
        $this->actingAs($ceo)->postJson('/projects/CRM/tokens', ['name' => 't', 'agent' => 'claude-code', 'write' => true, 'days' => 30])->assertForbidden();
        $this->assertFalse($ceo->can('participate', $project));
        $this->assertSame(0, Requirement::query()->count());
    }

    public function test_a_locked_account_sees_nothing_and_admin_rights_replace_it()
    {
        $project = $this->project();
        $ceo = $this->ceo();
        $admin = $this->admin();

        $this->actingAs($admin)->post("/admin/users/{$ceo->id}/toggle-admin");
        $this->assertFalse($ceo->fresh()->can_view_all);
        $this->post("/admin/users/{$ceo->id}/toggle-admin");
        $this->assertFalse($ceo->fresh()->canView($project));

        $locked = $this->ceo();
        $locked->forceFill(['disabled_at' => now()])->save();
        $this->assertFalse($locked->canInProject($project, 'test_case.view'));
    }
}
