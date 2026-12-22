<?php

namespace Tests\Feature\Admin;

use App\Automation\ReportStore;
use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\AutomationRun;
use App\Models\BugDetail;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\TestCase as TestCaseModel;
use App\Models\TestResult;
use App\Models\TestRun;
use App\Models\WorkItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Dọn dẹp dữ liệu: chỉ Admin, chỉ xoá đúng nhóm và phạm vi đã chọn, không đụng evidence của bug đang mở hay mốc release. */
class CleanupTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        // không đụng nhật ký thật của máy đang chạy test
        $this->app->useStoragePath(sys_get_temp_dir().'/tm-cleanup-'.uniqid());
        mkdir(storage_path('logs'), recursive: true);
        $this->project = $this->project();
    }

    private function ranCase(?Milestone $milestone = null): TestResult
    {
        $module = $this->project->modules()->firstOrCreate(['prefix' => 'LOGIN'], ['name' => 'Đăng nhập']);
        $n = TestCaseModel::count() + 1;
        $case = new TestCaseModel(['project_id' => $this->project->id, 'module_id' => $module->id]);
        $case->applyVersioned(['tc_id' => "CRM_LOGIN_TC_00{$n}", 'platform' => 'web', 'scenario' => 'x'], 'upload');
        $run = TestRun::create(['project_id' => $this->project->id, 'number' => $n, 'name' => "R{$n}", 'platform' => 'web', 'milestone_id' => $milestone?->id]);

        return $run->results()->create(['test_case_id' => $case->id, 'position' => 1]);
    }

    private function file(TestResult|WorkItem $owner, string $mime, int $days = 60): Attachment
    {
        $path = "attachments/{$this->project->id}/".uniqid().'.bin';
        Storage::disk('local')->put($path, str_repeat('x', 10));
        $a = new Attachment(['project_id' => $this->project->id, 'attachable_type' => $owner::class, 'attachable_id' => $owner->id, 'path' => $path, 'original_name' => 'a', 'mime' => $mime, 'size' => 10]);
        $a->forceFill(['created_at' => now()->subDays($days)])->save();

        return $a;
    }

    private function ticket(string $type, string $status): WorkItem
    {
        $n = WorkItem::count() + 1;

        return WorkItem::create(['project_id' => $this->project->id, 'number' => $n, 'type' => $type, 'title' => 'x', 'status' => $status, 'sort_order' => $n]);
    }

    /** @return list<int> */
    private function left(): array
    {
        return Attachment::withTrashed()->orderBy('id')->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }

    public function test_only_admin_cleans()
    {
        $file = $this->file($this->ranCase(), 'image/png');
        $this->actingAs($this->member($this->project, ['project_manager']))->get('/admin/cleanup')->assertForbidden();
        $this->delete('/admin/cleanup', ['groups' => ['run_images']])->assertForbidden();
        $this->put('/admin/cleanup/settings', ['keep' => 1])->assertForbidden();
        $this->assertSame([$file->id], $this->left());
    }

    public function test_deletes_only_the_chosen_groups_and_keeps_protected_files()
    {
        $image = $this->file($this->ranCase(), 'image/png');
        $video = $this->file($this->ranCase(), 'video/mp4');
        $recent = $this->file($this->ranCase(), 'image/png', 1);
        $release = $this->file($this->ranCase(Milestone::create(['project_id' => $this->project->id, 'slug' => 'r1', 'name' => 'R1'])), 'image/png');
        $withBug = $this->ranCase();
        $evidence = $this->file($withBug, 'image/png');
        BugDetail::create(['work_item_id' => $this->ticket('bug', 'todo')->id, 'test_result_id' => $withBug->id]);
        $open = $this->file($this->ticket('task', 'todo'), 'image/png');
        $closed = $this->file($this->ticket('task', 'done'), 'image/png');

        $this->actingAs($this->admin())->get('/admin/cleanup')->assertInertia(fn ($p) => $p->component('admin/cleanup')
            ->where('groups.run_images', ['count' => 1, 'size' => 10])->where('groups.run_videos.count', 1)->where('groups.ticket_files.count', 1)->where('filters.days', '30'));

        $this->delete('/admin/cleanup', ['groups' => ['run_images']])->assertSessionHasNoErrors();
        $this->assertSame([$video->id, $recent->id, $release->id, $evidence->id, $open->id, $closed->id], $this->left());
        Storage::disk('local')->assertMissing($image->path);
        $log = AuditLog::query()->where('event', 'data_cleaned')->sole();
        $this->assertSame([1, ['run_images']], [$log->properties['files'], $log->properties['groups']]);

        // mọi thời gian, kể cả mốc release: bug đang mở và ticket chưa đóng vẫn được giữ
        $this->delete('/admin/cleanup', ['groups' => ['run_images', 'run_videos', 'ticket_files'], 'days' => '0', 'milestones' => 'include'])->assertSessionHasNoErrors();
        $this->assertSame([$evidence->id, $open->id], $this->left());
        $this->delete('/admin/cleanup', ['groups' => ['users']])->assertSessionHasErrors('groups.0');
    }

    public function test_leftovers_trash_and_logs()
    {
        $disk = Storage::disk('local');
        $used = $this->file($this->ranCase(), 'image/png');
        $trashed = $this->file($this->ranCase(), 'image/png');
        $trashed->delete();
        $old = now()->subDays(3)->getTimestamp();

        foreach (["attachments/{$this->project->id}/orphan.png", "reports/{$this->project->id}/orphan.html", 'incoming/abc', 'backups/keep.sql'] as $path) {
            $disk->put($path, 'xx');
            touch($disk->path($path), $old);
        }

        touch($disk->path($used->path), $old);
        $disk->put("attachments/{$this->project->id}/just-now.png", 'xx');
        file_put_contents(storage_path('logs/laravel.log'), 'lỗi');

        $this->actingAs($this->admin())->get('/admin/cleanup?days=0')->assertInertia(fn ($p) => $p->where('groups.leftovers', ['count' => 3, 'size' => 6])->where('groups.trash.count', 1)->where('groups.logs.count', 1));
        // chọn một dự án: không đụng file chung
        $this->get('/admin/cleanup?days=0&project=CRM')->assertInertia(fn ($p) => $p->where('groups.leftovers.count', 2)->where('groups.logs.count', 0));
        $this->delete('/admin/cleanup', ['groups' => ['leftovers', 'trash', 'logs'], 'days' => '0'])->assertSessionHasNoErrors();
        $disk->assertExists([$used->path, 'backups/keep.sql', "attachments/{$this->project->id}/just-now.png"]);
        $disk->assertMissing(['incoming/abc', $trashed->path, "reports/{$this->project->id}/orphan.html"]);
        $this->assertSame([$used->id], $this->left());
        $this->assertSame('', file_get_contents(storage_path('logs/laravel.log')));
    }

    public function test_reports_and_retention_setting()
    {
        foreach ([1, 2, 3] as $n) {
            Storage::disk('local')->put("reports/{$this->project->id}/{$n}.html", 'x');
            (new AutomationRun(['project_id' => $this->project->id, 'number' => $n, 'name' => "A{$n}", 'format' => 'allure', 'started_at' => now()->subDays(50 - $n)]))
                ->forceFill(['report_path' => "reports/{$this->project->id}/{$n}.html", 'report_size' => 1])->save();
        }

        $this->actingAs($this->admin())->put('/admin/cleanup/settings', ['keep' => 0])->assertSessionHasErrors('keep');
        $this->put('/admin/cleanup/settings', ['keep' => 2])->assertSessionHasNoErrors();
        $this->assertSame([2, [2, 3]], [ReportStore::keep(), AutomationRun::whereNotNull('report_path')->orderBy('number')->pluck('number')->all()]);
        $this->delete('/admin/cleanup', ['groups' => ['reports']])->assertSessionHasNoErrors();
        $this->assertSame([0, 3], [AutomationRun::whereNotNull('report_path')->count(), AutomationRun::count()]);
        $this->assertSame([], Storage::disk('local')->allFiles('reports'));
    }
}
