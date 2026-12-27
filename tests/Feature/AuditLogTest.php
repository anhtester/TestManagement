<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Audit log làm trước, không sửa được; model chặn cả xoá từng dòng (docs/PLAN.md mục 9.2). */
class AuditLogTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    public function test_sign_in_events_are_logged_without_passwords()
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'wrong-secret']);
        $failed = AuditLog::where('event', 'login_failed')->latest('id')->firstOrFail();
        $this->assertSame($user->email, $failed->properties['email']);
        $this->assertStringNotContainsString('wrong-secret', json_encode($failed->toArray()));
        $this->assertNotEmpty($failed->properties['ip']);

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->assertDatabaseHas('activity_log', ['event' => 'login', 'causer_id' => $user->id]);
    }

    public function test_audit_entries_cannot_be_edited_or_deleted()
    {
        activity('test')->log('x');
        $log = AuditLog::latest('id')->firstOrFail();

        try {
            $log->update(['description' => 'changed']);
            $this->fail('update phải bị chặn');
        } catch (LogicException) {
        }

        $this->expectException(LogicException::class);
        $log->delete();
    }

    public function test_project_changes_are_logged_and_visible_to_pm_only()
    {
        $project = $this->project();
        $pm = $this->member($project, ['project_manager']);
        $qa = $this->member($project, ['qa']);

        $this->actingAs($pm)->patch('/projects/CRM', ['name' => 'Đổi tên']);
        $this->assertDatabaseHas('activity_log', ['log_name' => 'project', 'event' => 'updated', 'subject_id' => $project->id, 'causer_id' => $pm->id]);

        $this->actingAs($pm)->get('/projects/CRM/audit')->assertOk()->assertInertia(fn ($p) => $p->component('audit/index'));
        $this->actingAs($qa)->get('/projects/CRM/audit')->assertForbidden();
        $this->actingAs($pm)->get('/admin/audit')->assertForbidden();
        $this->actingAs($this->admin())->get('/admin/audit')->assertOk();
    }

    public function test_account_changes_are_logged()
    {
        $user = User::factory()->create();
        $this->actingAs($user)->patch(route('profile.update'), ['name' => 'Tên mới', 'email' => $user->email]);

        $this->assertDatabaseHas('activity_log', ['log_name' => 'user', 'event' => 'updated', 'subject_id' => $user->id]);
    }
}
