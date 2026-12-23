<?php

namespace Tests\Feature\Admin;

use App\Backup\BackupStore;
use App\Backup\DatabaseUpgrade;
use App\Models\AuditLog;
use App\Models\Project;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\ProjectFixtures;
use Tests\Concerns\RebuildsDatabase;
use Tests\TestCase;

/** Chép bản mới lên máy chủ rồi Admin bấm Nâng cấp trên web, không phải gõ lệnh migrate. */
class UpgradeTest extends TestCase
{
    use ProjectFixtures, RebuildsDatabase;

    private string $dir;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->dir = sys_get_temp_dir().'/tm-upgrade-'.uniqid();
        File::ensureDirectoryExists($this->dir);
        $this->admin = $this->admin();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    /** Bản mới mang theo một migration: tạo bảng rồi chạy thêm $then */
    private function newVersion(string $then = ''): void
    {
        File::put("{$this->dir}/2027_01_01_000010_create_bang_moi.php", <<<PHP
            <?php
            return new class extends Illuminate\Database\Migrations\Migration {
                public function up(): void
                {
                    Illuminate\Support\Facades\Schema::create('bang_moi', fn (\$t) => \$t->id());
                    {$then}
                }
            };
            PHP);
        app('migrator')->path($this->dir);
    }

    public function test_nothing_changes_when_the_database_is_up_to_date()
    {
        $this->assertSame([], DatabaseUpgrade::pending());
        $this->get('/upgrade')->assertRedirect('/dashboard');
        $this->actingAs($this->admin)->post('/upgrade')->assertRedirect('/upgrade');
        $this->assertSame([], app(BackupStore::class)->all());
    }

    public function test_the_system_waits_for_the_admin_after_new_code_arrives()
    {
        $pm = $this->member($this->project(), ['project_manager']);
        $this->newVersion();

        $this->get('/projects/CRM/tickets')->assertRedirect('/upgrade');
        $this->getJson('/api/v1/me')->assertStatus(503)->assertHeader('Retry-After');
        $this->postJson('/mcp')->assertStatus(503);
        $this->postJson('/background/run')->assertStatus(503);
        $this->get('/up')->assertOk();
        $this->get('/login')->assertOk();
        $this->get('/upgrade')->assertInertia(fn (Assert $p) => $p->component('auth/upgrade')->where('role', 'guest')->where('count', null));
        $this->post('/upgrade')->assertForbidden();
        $this->actingAs($pm)->get('/upgrade')->assertInertia(fn (Assert $p) => $p->where('role', 'member')->where('count', null));
        $this->post('/upgrade')->assertForbidden();
        $this->assertFalse(Schema::hasTable('bang_moi'));

        // cron cũng đứng yên: mã mới không chạy trên database cũ
        $events = collect(app(Schedule::class)->events())->filter(fn ($e) => str_contains((string) $e->command, 'trash:purge'));
        $this->assertCount(1, $events);
        $this->assertFalse($events->first()->filtersPass($this->app));
    }

    public function test_admin_logs_in_and_upgrades_with_one_click()
    {
        $this->newVersion();
        $this->post('/login', ['email' => $this->admin->email, 'password' => 'password'])->assertRedirect();
        $this->assertAuthenticatedAs($this->admin);
        $this->get('/upgrade')->assertInertia(fn (Assert $p) => $p->where('role', 'admin')->where('count', 1)->where('failure', null));

        $this->post('/upgrade')->assertRedirect('/dashboard');

        $this->assertTrue(Schema::hasTable('bang_moi'));
        $this->get('/dashboard')->assertOk();
        $backup = app(BackupStore::class)->all()[0]['name'];
        $log = AuditLog::query()->where('event', 'database_upgraded')->sole();
        $this->assertSame([$backup, 1], [$log->properties['file'], $log->properties['count']]);
        $this->assertTrue($log->causer->is($this->admin));
    }

    public function test_a_failed_upgrade_puts_everything_back_and_can_be_retried()
    {
        $this->project();
        $this->newVersion("throw new RuntimeException('thiếu quyền ALTER');");
        $this->actingAs($this->admin)->post('/upgrade')->assertRedirect('/upgrade');

        $this->assertFalse(Schema::hasTable('bang_moi')); // bảng tạo dở đã mất, bấm lại không vướng "đã có bảng"
        $this->assertSame(['CRM'], Project::query()->pluck('code')->all());
        $this->get('/upgrade')->assertInertia(fn (Assert $p) => $p->where('role', 'admin')->where('failure.reason', 'thiếu quyền ALTER')
            ->where('failure.backup', app(BackupStore::class)->all()[0]['name']));
        $this->assertSame(1, AuditLog::query()->where('event', 'database_upgrade_failed')->count());
        $this->assertSame(0, AuditLog::query()->whereIn('event', ['backup_restored', 'backup_restore_failed'])->count());
    }

    public function test_restoring_a_backup_of_an_older_version_leads_to_the_upgrade_page()
    {
        $name = (string) app(BackupStore::class)->create();
        $this->newVersion();
        $this->actingAs($this->admin)->post('/upgrade')->assertRedirect('/dashboard');
        $this->post("/admin/backups/{$name}/restore", ['confirm' => 'KHOI PHUC'])->assertRedirect('/login');

        $this->assertFalse(Schema::hasTable('bang_moi'));
        $this->get('/login')->assertOk();
        $this->actingAs($this->admin)->get('/dashboard')->assertRedirect('/upgrade');
        $this->post('/upgrade')->assertRedirect('/dashboard');
        $this->assertTrue(Schema::hasTable('bang_moi'));
    }
}
