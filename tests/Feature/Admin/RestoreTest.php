<?php

namespace Tests\Feature\Admin;

use App\Backup\BackupStore;
use App\Backup\DatabaseRestore;
use App\Models\AuditLog;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ProjectFixtures;
use Tests\Concerns\RebuildsDatabase;
use Tests\TestCase;

/** Khôi phục bản sao lưu ngay trên web: đúng dữ liệu lúc đó, hỏng thì quay về như cũ, không bao giờ kẹt giữa chừng. */
class RestoreTest extends TestCase
{
    use ProjectFixtures, RebuildsDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = $this->admin();
    }

    private function backup(): string
    {
        return (string) app(BackupStore::class)->create();
    }

    private function restore(string $name, string $confirm = 'khôi phục')
    {
        return $this->actingAs($this->admin)->post("/admin/backups/{$name}/restore", ['confirm' => $confirm]);
    }

    private function path(string $name): string
    {
        return Storage::disk('local')->path($name);
    }

    public function test_everything_goes_back_to_the_backup_and_everyone_logs_in_again()
    {
        $odd = "Tên có 'nháy'; \"kép\" \\ và\nxuống dòng;\n-- 🐞 \\' ";
        $project = $this->project();
        $project->update(['name' => $odd]);
        $name = $this->backup();

        $project->update(['name' => 'Đã đổi']);
        $this->project('SAU');
        Schema::create('bang_moi_hon', fn ($t) => $t->id());

        $this->restore($name)->assertRedirect('/login');

        $this->assertGuest();
        $this->assertSame([$odd], Project::query()->pluck('name')->all());
        $this->assertFalse(Schema::hasTable('bang_moi_hon'));
        $this->assertFalse(DatabaseRestore::running());

        // dữ liệu ngay trước khi khôi phục nằm ở bản an toàn, và khôi phục ngược lại được
        $log = AuditLog::query()->where('event', 'backup_restored')->sole();
        $this->assertTrue($log->causer->is($this->admin));
        $this->assertSame($name, $log->properties['file']);
        $safety = $log->properties['safety_backup'];
        $this->assertNotSame($name, $safety);
        $this->restore($safety)->assertRedirect('/login');
        $this->assertSame(['CRM', 'SAU'], Project::query()->orderBy('code')->pluck('code')->all());
        $this->get('/login')->assertOk();
    }

    public function test_only_admin_and_only_with_the_phrase()
    {
        $name = $this->backup();
        $pm = $this->member($this->project(), ['project_manager']);

        $this->post("/admin/backups/{$name}/restore", ['confirm' => 'KHOI PHUC'])->assertRedirect('/login');
        $this->actingAs($pm)->post("/admin/backups/{$name}/restore", ['confirm' => 'KHOI PHUC'])->assertForbidden();
        $this->restore($name, 'xoa sach')->assertSessionHasErrors('confirm');
        $this->restore('backup_x_2026-01-01_101010.sql')->assertNotFound();
        $this->assertSame(1, Project::query()->count());
        $this->assertCount(1, app(BackupStore::class)->all()); // chưa làm gì, kể cả sao lưu
    }

    public function test_bad_files_are_refused_before_touching_the_data()
    {
        $name = $this->backup();
        $sql = (string) file_get_contents($this->path("backups/{$name}"));
        $this->project();
        $bad = [
            'foreign' => ["CREATE TABLE `wp_posts` (id int);\n", str_replace('DROP TABLE IF EXISTS `users`;', 'DELETE FROM `users`;', $sql)],
            'incomplete' => [substr($sql, 0, (int) (strlen($sql) / 2)), substr($sql, 0, strrpos($sql, "\n", -2) + 1)],
            'newer' => [str_replace('2026_12_23_000080_add_code_repos_and_web_sync_to_ai_chat', '2027_12_23_000080_add_something', $sql)],
        ];

        foreach ($bad as $problem => $files) {
            foreach ($files as $i => $content) {
                $file = 'backup_xau_2026-01-01_10101'.$i.'.sql';
                Storage::disk('local')->put("backups/{$file}", $content);
                $this->assertSame($problem, app(DatabaseRestore::class)->problem($file), "{$problem} {$i}");
                $this->restore($file)->assertRedirect();
                Storage::disk('local')->delete("backups/{$file}");
            }
        }

        $this->assertSame(1, Project::query()->count());
        $this->assertCount(1, app(BackupStore::class)->all());
    }

    public function test_a_failure_half_way_puts_the_current_data_back()
    {
        $name = $this->backup();
        $path = $this->path("backups/{$name}");
        // đọc thử thì hợp lệ, tới lúc nạp mới hỏng
        file_put_contents($path, str_replace('DROP TABLE IF EXISTS `users`;', "INSERT INTO `khong_co_bang_nay` (`a`) VALUES\n(1);\nDROP TABLE IF EXISTS `users`;", (string) file_get_contents($path)));
        $this->project();

        $this->restore($name)->assertRedirect();

        $this->assertSame(['CRM'], Project::query()->pluck('code')->all());
        $this->assertAuthenticatedAs($this->admin);
        $this->assertFalse(DatabaseRestore::running());
        $log = AuditLog::query()->where('event', 'backup_restore_failed')->sole();
        $this->assertSame($name, $log->properties['file']);
        $this->assertStringContainsString('khong_co_bang_nay', $log->properties['reason']);
        $this->assertSame(0, AuditLog::query()->where('event', 'backup_restored')->count());
    }

    /** MySQL chạy giờ khác nhau ở hai máy chủ; app luôn ghi giờ UTC */
    private function serverTimeZone(string $zone): void
    {
        config(['database.connections.'.config('database.default').'.timezone' => $zone]);
        DB::purge();
    }

    public function test_times_stay_the_same_on_a_server_in_another_time_zone()
    {
        if (DB::getDriverName() === 'sqlite') {
            $this->markTestSkipped('SQLite lưu giờ dạng chữ, không đổi theo múi giờ.');
        }

        $this->serverTimeZone('+07:00');
        $at = '2026-12-24 19:51:04';
        $project = $this->project();
        DB::table('projects')->where('id', $project->id)->update(['created_at' => $at, 'updated_at' => $at]);
        $name = $this->backup();

        foreach (['+00:00', '-05:00', '+07:00'] as $zone) {
            $this->serverTimeZone($zone);
            app(DatabaseRestore::class)->run($name, $name);
            $this->assertSame([$at, $at], array_values((array) DB::table('projects')->select('created_at', 'updated_at')->sole()), $zone);
        }
    }

    public function test_a_backup_made_before_the_time_zone_fix_still_restores_on_its_own_server()
    {
        if (DB::getDriverName() === 'sqlite') {
            $this->markTestSkipped('SQLite lưu giờ dạng chữ, không đổi theo múi giờ.');
        }

        $this->serverTimeZone('+07:00');
        $project = $this->project();
        DB::table('projects')->where('id', $project->id)->update(['created_at' => '2026-12-24 19:51:04']);
        $name = $this->backup();
        // file kiểu cũ: có câu SET time_zone, giờ đã đổi sang UTC theo giờ máy chủ (trừ 7 tiếng)
        $path = $this->path("backups/{$name}");
        $sql = (string) file_get_contents($path);
        $this->assertStringNotContainsString('time_zone', $sql);
        file_put_contents($path, str_replace(["'NO_AUTO_VALUE_ON_ZERO';\n", '2026-12-24 19:51:04'], ["'NO_AUTO_VALUE_ON_ZERO';\nSET time_zone = '+00:00';\n", '2026-12-24 12:51:04'], $sql));

        app(DatabaseRestore::class)->run($name, $name);
        $this->assertSame('2026-12-24 19:51:04', DB::table('projects')->value('created_at'));

        // bị hosting cắt ngang, yêu cầu sau làm tiếp từ giữa file: vẫn đúng múi giờ của file
        $offset = strpos((string) file_get_contents($path), 'DROP TABLE IF EXISTS `projects`;');
        Storage::disk('local')->put('restore.json', (string) json_encode(['file' => $name, 'safety' => $name, 'offset' => $offset, 'rollback' => true, 'by' => null, 'email' => null, 'done' => false, 'failed' => null]));
        $this->assertTrue(app(DatabaseRestore::class)->resume());
        $this->assertSame('2026-12-24 19:51:04', DB::table('projects')->value('created_at'));
    }

    public function test_a_restore_cut_off_by_the_host_is_finished_by_the_next_request()
    {
        $this->project();
        $name = $this->backup();
        $this->project('SAU');
        $safety = $this->backup();

        // hosting giết tiến trình khi đang nạp bảng projects: vài bảng đã mất, file đánh dấu còn lại
        $sql = (string) file_get_contents($this->path("backups/{$name}"));
        Schema::disableForeignKeyConstraints();
        Schema::drop('projects');
        Schema::enableForeignKeyConstraints();
        file_put_contents($this->path('restore.json'), json_encode([
            'file' => $name, 'safety' => $safety, 'offset' => strpos($sql, 'DROP TABLE IF EXISTS `projects`'), 'rollback' => false,
            'by' => $this->admin->id, 'email' => $this->admin->email, 'done' => false, 'failed' => null,
        ]));

        $this->get('/login')->assertOk();
        $this->assertFalse(DatabaseRestore::running());
        $this->assertSame(['CRM'], Project::query()->pluck('code')->all());
        $this->assertTrue(AuditLog::query()->where('event', 'backup_restored')->sole()->causer->is($this->admin));
    }

    public function test_others_wait_while_a_restore_is_running_and_learn_what_to_do_when_it_is_stuck()
    {
        $state = ['file' => 'a', 'safety' => 'backup_x_2026-01-01_101010.sql', 'offset' => 0, 'rollback' => false, 'by' => 1, 'email' => 'a', 'done' => false, 'failed' => null];
        file_put_contents($this->path('restore.json'), json_encode($state));
        $busy = fopen($this->path('restore.json'), 'r+');
        flock($busy, LOCK_EX);

        $this->get('/login')->assertStatus(503)->assertSee('Đang khôi phục dữ liệu')->assertSee('http-equiv="refresh"', false);
        $this->getJson('/api/v1/me')->assertStatus(503)->assertHeader('Retry-After')->assertJsonStructure(['message']);
        fclose($busy);

        file_put_contents($this->path('restore.json'), json_encode([...$state, 'failed' => 'hỏng']));
        $this->get('/dashboard')->assertStatus(503)->assertSee('phpMyAdmin')->assertSee($state['safety'])->assertDontSee('http-equiv="refresh"', false);
        $this->getJson('/api/v1/me')->assertStatus(503)->assertJsonPath('message', __('admin.restore.stuck.api'));
        $this->assertTrue(DatabaseRestore::running()); // chỉ người nhập tay xong mới mở lại
        $this->assertTrue(DB::table('users')->exists());
    }
}
