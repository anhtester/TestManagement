<?php

namespace Tests\Feature\Projects;

use App\Enums\Platform;
use App\Models\Project;
use App\Models\TestCase as TestCaseModel;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Thùng rác 30 ngày; ai xoá thì người đó phục hồi được, PM và Admin phục hồi mọi mục (docs/PLAN.md mục 9.3). */
class TrashTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private function makeTestCase(Project $project, string $id = 'CRM_LOGIN_TC_001'): TestCaseModel
    {
        $module = $project->modules()->firstOrCreate(['prefix' => 'LOGIN'], ['name' => 'Đăng nhập']);
        $tc = new TestCaseModel(['project_id' => $project->id, 'module_id' => $module->id]);
        $tc->applyVersioned(['tc_id' => $id, 'platform' => Platform::Web, 'scenario' => 'Đăng nhập đúng', 'steps' => '1. Mở trang'], 'upload');

        return $tc;
    }

    public function test_whoever_deleted_can_restore_and_pm_can_restore_everything()
    {
        $project = $this->project();
        $qa = $this->member($project, ['qa']);
        $qa2 = $this->member($project, ['qa']);
        $pm = $this->member($project, ['project_manager']);
        $tc = $this->makeTestCase($project);

        $tc->moveToTrash($qa);
        $trashed = TestCaseModel::onlyTrashed()->findOrFail($tc->id);

        $this->assertTrue(Gate::forUser($qa)->allows('restore', $trashed));
        $this->assertFalse(Gate::forUser($qa2)->allows('restore', $trashed));
        $this->assertTrue(Gate::forUser($pm)->allows('restore', $trashed));
        $this->assertTrue(Gate::forUser($this->admin())->allows('restore', $trashed));

        $this->actingAs($qa2)->post("/projects/CRM/trash/test_case/{$tc->id}/restore")->assertForbidden();
        $this->actingAs($qa)->get('/projects/CRM/trash')->assertInertia(fn ($p) => $p->count('items', 1));
        $this->actingAs($qa2)->get('/projects/CRM/trash')->assertInertia(fn ($p) => $p->count('items', 0)); // chỉ thấy mục mình xoá
        $this->actingAs($qa)->post("/projects/CRM/trash/test_case/{$tc->id}/restore")->assertRedirect();

        $this->assertNull($tc->fresh()->deleted_at);
        $this->assertDatabaseHas('activity_log', ['log_name' => 'trash', 'event' => 'restored', 'subject_id' => $tc->id]);
    }

    public function test_after_30_days_content_is_purged_but_the_id_is_kept_forever()
    {
        $project = $this->project();
        $qa = $this->member($project, ['qa']);
        $tc = $this->makeTestCase($project);
        $tc->moveToTrash($qa);

        $this->travel(29)->days();
        $this->artisan('trash:purge')->assertSuccessful();
        $this->assertNull(TestCaseModel::withTrashed()->find($tc->id)->purged_at);

        $this->travel(2)->days();
        $this->artisan('trash:purge')->assertSuccessful();

        $purged = TestCaseModel::withTrashed()->find($tc->id);
        $this->assertNotNull($purged->purged_at);
        $this->assertSame('CRM_LOGIN_TC_001', $purged->tc_id);    // ID còn giữ
        $this->assertNull($purged->scenario);                     // nội dung đã xoá
        $this->assertSame(0, $purged->versions()->count());
        $this->assertSame($qa->id, $purged->deleted_by);

        // không ai phục hồi được, kể cả Admin; ID không cấp lại được
        $this->actingAs($this->admin())->post("/projects/CRM/trash/test_case/{$tc->id}/restore")->assertStatus(410);
        $this->expectException(QueryException::class);
        $this->makeTestCase($project, 'CRM_LOGIN_TC_001');
    }

    public function test_non_members_cannot_open_trash()
    {
        $project = $this->project();
        $this->actingAs(User::factory()->create())->get('/projects/CRM/trash')->assertForbidden();
    }
}
