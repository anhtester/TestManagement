<?php

namespace Tests\Feature\Admin;

use App\Backup\BackupStore;
use App\Demo\DemoProject;
use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\AutomationRun;
use App\Models\BugDetail;
use App\Models\ChangeRequestCase;
use App\Models\IngestBatch;
use App\Models\Project;
use App\Models\TestRun;
use App\Models\User;
use App\Models\WorkItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Dữ liệu mẫu và nút xoá sạch: chỉ Admin, xoá đúng phạm vi, luôn sao lưu trước khi xoá sạch, giữ tài khoản và nhật ký. */
class DemoDataTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    /** Dự án thật có file, thành viên, thông báo */
    private function realProject(string $code = 'CRM'): Project
    {
        $project = $this->project($code);
        $member = $this->member($project, ['qa']);
        $path = "attachments/{$project->id}/a.png";
        Storage::disk('local')->put($path, 'x');
        $ticket = WorkItem::create(['project_id' => $project->id, 'number' => 1, 'type' => 'task', 'title' => 'x', 'status' => 'todo', 'sort_order' => 1]);
        Attachment::create(['project_id' => $project->id, 'attachable_type' => WorkItem::class, 'attachable_id' => $ticket->id, 'path' => $path, 'original_name' => 'a', 'mime' => 'image/png', 'size' => 1]);
        DB::table('notifications')->insert(['id' => (string) str()->uuid(), 'type' => 'x', 'notifiable_type' => User::class, 'notifiable_id' => $member->id, 'data' => json_encode(['project_id' => $project->id])]);

        return $project;
    }

    public function test_only_admin_creates_removes_and_wipes()
    {
        $project = $this->realProject();
        $this->actingAs($this->member($project, ['project_manager']));
        $this->post('/admin/demo')->assertForbidden();
        $this->delete('/admin/demo')->assertForbidden();
        $this->delete('/admin/data', ['confirm' => 'XOA SACH'])->assertForbidden();
        $this->assertSame(1, Project::count());
    }

    public function test_sample_project_is_complete_and_every_page_opens()
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/admin/demo')->assertRedirect('/projects/DEMO');
        $project = DemoProject::find();
        $this->assertNotNull($project);

        $this->assertSame([15, 24, 3, 4], [$project->requirements()->count(), $project->testCases()->count(), $project->modules()->count(), TestRun::count()]);
        $this->assertSame([6, 5, 1], [BugDetail::count(), AutomationRun::count(), User::count()]); // không tạo tài khoản
        $this->assertSame(0, IngestBatch::query()->where('status', '!=', 'applied')->count());
        $this->assertGreaterThan(0, ChangeRequestCase::count());
        $this->assertSame(3, WorkItem::query()->where('type', 'bug')->where('status', 'done')->whereNotNull('resolved_at')->count());
        // dữ liệu trải theo thời gian, không có gì ở tương lai
        $this->assertTrue(TestRun::query()->min('created_at') < now()->subDays(15)->toDateTimeString());
        $this->assertTrue(TestRun::query()->max('started_at') <= now()->toDateTimeString());
        $this->assertSame(1, AuditLog::query()->where('event', 'demo_created')->count());
        $this->assertSame(0, DB::table('notifications')->count());

        foreach (['', '/requirements', '/requirements/change-requests', '/test-cases', '/tickets', '/runs', '/automation', '/automation/cases', '/automation/history', '/plans', '/plans/release_1.0', '/plans/checklists', '/plans/suites',
            '/reports', '/reports/bugs', '/reports/risk', '/reports/trends', '/requirements/ambiguities', '/requirements/risks', '/run/DEMO-R1', '/automation/DEMO-A5', '/export.zip', '/trash'] as $page) {
            $this->get("/projects/DEMO{$page}")->assertOk();
        }

        // bấm lần hai không tạo thêm
        $this->post('/admin/demo')->assertRedirect('/projects/DEMO');
        $this->assertSame(1, Project::count());
        $this->get('/admin/cleanup')->assertInertia(fn ($p) => $p->where('demo.code', 'DEMO')->where('counts.test_cases', 24));
    }

    public function test_removing_the_sample_leaves_a_real_project_with_the_same_code_alone()
    {
        $real = $this->realProject('DEMO');
        $this->actingAs($this->admin())->post('/admin/demo')->assertRedirect('/projects/DEMO2');
        $this->delete('/admin/demo')->assertRedirect();

        $this->assertSame([$real->id], Project::withTrashed()->pluck('id')->all());
        $this->assertSame([1, 1, 1], [WorkItem::count(), DB::table('notifications')->count(), DB::table('model_has_roles')->count()]);
        Storage::disk('local')->assertExists("attachments/{$real->id}/a.png");
        $this->assertNull(DemoProject::find());

        $this->delete('/admin/demo')->assertRedirect(); // không còn gì để xoá
        $this->assertSame(1, Project::count());
        $this->assertSame(1, AuditLog::query()->where('event', 'demo_removed')->count());
    }

    public function test_wipe_needs_the_phrase_backs_up_and_keeps_accounts_and_logs()
    {
        $admin = $this->admin();
        $project = $this->realProject();
        Storage::disk('local')->put('avatars/1.png', 'x');
        $this->actingAs($admin)->post('/admin/demo');
        [$users, $logs, $roles] = [User::count(), AuditLog::count(), DB::table('roles')->count()];

        $this->delete('/admin/data', ['confirm' => 'xoa'])->assertSessionHasErrors('confirm');
        $this->delete('/admin/data')->assertSessionHasErrors('confirm');
        $this->assertSame([2, []], [Project::count(), app(BackupStore::class)->all()]);

        $this->delete('/admin/data', ['confirm' => ' xoá sạch '])->assertSessionHasNoErrors(); // bộ gõ tự thêm dấu

        foreach (['projects', 'modules', 'requirements', 'test_cases', 'test_case_versions', 'test_runs', 'test_results', 'work_items', 'bug_details', 'bug_retests', 'work_item_comments', 'milestones', 'checklists', 'checklist_results',
            'automation_runs', 'automation_results', 'ingest_batches', 'change_requests', 'attachments', 'labels', 'notifications', 'model_has_roles'] as $table) {
            $this->assertSame(0, DB::table($table)->count(), $table);
        }

        $this->assertSame([$users, $roles], [User::count(), DB::table('roles')->count()]);
        $this->assertGreaterThan($logs, AuditLog::count());
        Storage::disk('local')->assertMissing("attachments/{$project->id}/a.png");
        Storage::disk('local')->assertExists('avatars/1.png');

        // bản sao lưu chụp trước khi xoá
        $backup = app(BackupStore::class)->all();
        $this->assertCount(1, $backup);
        $this->assertStringContainsString('DEMO_LOGIN_TC_001', (string) Storage::disk('local')->get('backups/'.$backup[0]['name']));
        $log = AuditLog::query()->where('event', 'data_wiped')->sole();
        $this->assertSame([2, $backup[0]['name']], [$log->properties['projects'], $log->properties['file']]);

        $this->get('/dashboard')->assertOk();
        $this->get('/admin/audit')->assertOk();
        $this->get('/admin/cleanup')->assertInertia(fn ($p) => $p->where('demo', null)->where('counts.projects', 0));
        $this->post('/admin/demo')->assertRedirect('/projects/DEMO'); // bắt đầu lại được
    }

    public function test_nothing_is_erased_when_the_backup_fails()
    {
        $this->realProject();
        $this->mock(BackupStore::class)->shouldReceive('create')->andThrow(new RuntimeException('disk full'));
        $this->actingAs($this->admin())->delete('/admin/data', ['confirm' => 'XOA SACH']);
        $this->assertSame('error', session('inertia.flash_data.toast.type'));
        $this->assertSame([1, 1], [Project::count(), WorkItem::count()]);
        $this->assertSame(0, AuditLog::query()->where('event', 'data_wiped')->count());
    }
}
