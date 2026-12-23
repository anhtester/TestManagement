<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PDO;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Sao lưu cơ sở dữ liệu: chỉ Admin, file phục hồi được, không lộ phiên đăng nhập. */
class BackupTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_only_admin_reaches_backups()
    {
        $pm = $this->member($this->project(), ['project_manager']);
        $name = 'backup_x_2026-12-21_101010.sql';
        Storage::disk('local')->put("backups/{$name}", 'x');

        $this->get('/admin/backups')->assertRedirect('/login');
        $this->actingAs($pm)->get('/admin/backups')->assertForbidden();
        $this->post('/admin/backups')->assertForbidden();
        $this->get("/admin/backups/{$name}")->assertForbidden();
        $this->delete("/admin/backups/{$name}")->assertForbidden();
        Storage::disk('local')->assertExists("backups/{$name}");
    }

    public function test_admin_creates_downloads_and_deletes_a_backup_that_restores()
    {
        $admin = $this->admin();
        $project = $this->project();
        $project->update(['name' => "Tên có 'nháy' \"kép\" \\ và\nxuống dòng 🐞"]);

        $this->actingAs($admin)->post('/admin/backups')->assertRedirect();
        $files = $this->get('/admin/backups')->assertOk()->viewData('page')['props']['backups'];
        $this->assertCount(1, $files);
        $name = $files[0]['name'];
        $this->assertMatchesRegularExpression('/^backup_\w+_\d{4}-\d{2}-\d{2}_\d{6}\.sql$/', $name);
        $this->assertSame(["backups/{$name}"], Storage::disk('local')->files('backups')); // không còn file ghi dở

        // nạp vào một cơ sở dữ liệu trống: dữ liệu giống hệt
        $sql = $this->get("/admin/backups/{$name}")->assertOk()->assertDownload($name)->streamedContent();
        $copy = $this->restore($sql);
        $this->assertSame($project->name, $copy->query('select name from projects')->fetchColumn());
        $this->assertSame(User::count(), $copy->query('select count(*) from users')->fetchColumn());
        $this->assertSame(0, $copy->query('select count(*) from sessions')->fetchColumn());

        $this->delete("/admin/backups/{$name}")->assertRedirect();
        $this->assertSame([], Storage::disk('local')->files('backups'));
        $this->assertSame(['backup_created', 'backup_downloaded', 'backup_deleted'], AuditLog::where('log_name', 'backup')->orderBy('id')->pluck('event')->all());
        $this->get("/admin/backups/{$name}")->assertNotFound();
    }

    /** Nạp file sao lưu vào một cơ sở dữ liệu trống, cùng loại với cơ sở dữ liệu đang test */
    private function restore(string $sql): PDO
    {
        if (DB::getDriverName() !== 'mysql') {
            $copy = new PDO('sqlite::memory:');
            $copy->exec($sql);

            return $copy;
        }

        // kết nối riêng: CREATE DATABASE trên kết nối đang test sẽ chốt luôn giao dịch của RefreshDatabase
        $db = config('database.connections.mysql');
        $name = "{$db['database']}_restore";
        $copy = new PDO("mysql:host={$db['host']};port={$db['port']};charset=utf8mb4", $db['username'], $db['password'], [PDO::ATTR_STRINGIFY_FETCHES => false]);
        $copy->exec("DROP DATABASE IF EXISTS `{$name}`; CREATE DATABASE `{$name}` CHARACTER SET utf8mb4; USE `{$name}`");
        $this->beforeApplicationDestroyed(fn () => $copy->exec("DROP DATABASE IF EXISTS `{$name}`"));
        $all = $copy->query($sql);

        while ($all->nextRowset()) { // câu nào lỗi thì PDO ném ở đây
        }

        return $copy;
    }

    public function test_odd_names_are_refused_and_two_backups_never_run_together()
    {
        Storage::disk('local')->put('secret.sql', 'x');
        $this->actingAs($this->admin());

        foreach (['secret.sql', '..%2Fsecret.sql', 'backup_x_2026-12-21_101010.sql.partial', '.gitignore'] as $name) {
            $this->get("/admin/backups/{$name}")->assertNotFound();
            $this->delete("/admin/backups/{$name}")->assertNotFound();
        }

        Cache::lock('database-backup', 60)->get();
        $this->post('/admin/backups')->assertRedirect();
        $this->assertSame([], Storage::disk('local')->files('backups'));
    }
}
