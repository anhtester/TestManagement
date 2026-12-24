<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\User;
use App\Support\Installer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Trình cài đặt web cho cPanel (docs/INSTALL.md) */
class InstallerTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/tm-install-'.uniqid();
        File::ensureDirectoryExists($this->dir);
        File::put("{$this->dir}/.env", (string) preg_replace('/^APP_KEY=.*$/m', 'APP_KEY=base64:'.base64_encode(random_bytes(32)), (string) file_get_contents(base_path('.env.install'))));
        $this->app->useEnvironmentPath($this->dir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    /**
     * MySQL thật không có trong test: kết nối luôn được (hoặc trả câu lỗi cho trước), giữ nguyên CSDL của test.
     * Router giữ controller giữa các lần gọi nên đổi câu lỗi trên chính đối tượng này.
     */
    private function fakeDatabase(?string $error = null): object
    {
        $fake = new class extends Installer
        {
            public ?string $error = null;

            public function connect(array $db): ?string
            {
                return $this->error;
            }
        };
        $fake->error = $error;
        $this->app->instance(Installer::class, $fake);

        return $fake;
    }

    /** @return array<string, mixed> */
    private function form(array $extra = []): array
    {
        return [
            'app_url' => 'https://tm.congty.vn/', 'db_host' => 'localhost', 'db_port' => 3306, 'db_database' => 'cpuser_tm',
            'db_username' => 'cpuser_tm', 'db_password' => 'mat khau #1 "la"', 'admin_name' => 'Quản trị',
            'admin_email' => 'Admin@CongTy.vn', 'admin_password' => 'Rat-kho-doan-2026!', 'admin_password_confirmation' => 'Rat-kho-doan-2026!', ...$extra,
        ];
    }

    public function test_installer_is_closed_on_an_installed_system()
    {
        $this->get('/install')->assertNotFound();
        $this->post('/install', $this->form())->assertNotFound();
    }

    public function test_every_page_goes_to_the_installer_until_installed()
    {
        config(['app.installer' => true]);

        $this->get('/dashboard')->assertRedirect('/install');
        $this->get('/login')->assertRedirect('/install');
        // nút VI / EN, sáng tối của trang cài đặt vẫn dùng được
        $prefs = $this->patch('/preferences', ['lang' => 'en', 'theme' => 'dark'])->assertRedirect()->getCookie('tm_prefs', true);
        $this->assertSame('en', json_decode((string) $prefs?->getValue(), true)['lang'] ?? null);
        $this->get('/install')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('auth/install')
            ->where('defaults.app_url', url('/'))
            ->has('checks', fn (Assert $checks) => $checks->each(fn (Assert $c) => $c->hasAll(['key', 'ok', 'value', 'required']))));
    }

    public function test_installer_says_which_php_limits_to_raise_and_where()
    {
        config(['app.installer' => true, 'uploads.php_ini' => ['upload_max_filesize' => '900G', 'memory_limit' => '1K']]);
        $this->get('/install')->assertInertia(fn (Assert $page) => $page->where('ready', true)
            ->where('phpIni.lines', 'upload_max_filesize = 900G')->where('phpIni.file', php_ini_loaded_file() ?: null));

        config(['uploads.php_ini' => ['memory_limit' => '1K']]);
        $this->get('/install')->assertInertia(fn (Assert $page) => $page->where('phpIni', null));
    }

    /** Gói cài đặt khai sẵn đúng mức mà trình cài đặt đòi */
    public function test_shipped_php_settings_match_the_installer()
    {
        $files = array_map(fn (string $f): string => (string) file_get_contents(base_path($f)), ['public/.user.ini', 'public/.htaccess', 'tools/windows/tm.ps1', 'docker/php.ini']);

        foreach (config('uploads.php_ini') as $name => $value) {
            foreach ($files as $content) {
                $this->assertMatchesRegularExpression("/{$name}( = |=| )".preg_quote($value, '/').'/', $content);
            }
        }
    }

    public function test_install_writes_env_creates_the_admin_and_turns_itself_off()
    {
        config(['app.installer' => true]);
        $this->fakeDatabase();

        $this->post('/install', $this->form(['mail_host' => 'mail.congty.vn', 'mail_port' => 465, 'mail_from' => 'no-reply@congty.vn']))
            ->assertSessionHasNoErrors()->assertRedirect('/login');
        $this->assertSame('success', session('inertia.flash_data.toast.type'));
        $this->assertStringContainsString('admin@congty.vn', (string) session('inertia.flash_data.toast.message'));

        $env = (string) file_get_contents("{$this->dir}/.env");
        $this->assertStringContainsString("APP_URL=https://tm.congty.vn\n", $env);
        $this->assertStringContainsString("DB_DATABASE=cpuser_tm\n", $env);
        $this->assertStringContainsString('DB_PASSWORD="mat khau #1 \\"la\\""', $env); // ký tự lạ được bọc nháy, dotenv đọc đúng
        foreach (["MAIL_MAILER=smtp\n", "MAIL_HOST=mail.congty.vn\n", "MAIL_PORT=465\n", "MAIL_FROM_ADDRESS=no-reply@congty.vn\n"] as $line) {
            $this->assertStringContainsString($line, $env);
        }
        $this->assertStringContainsString("APP_INSTALLER=false\n", $env);
        $this->assertMatchesRegularExpression('/^APP_KEY=base64:.{40,}$/m', $env);

        $this->assertSame(0, Project::count()); // không tích thì không có dữ liệu mẫu
        $admin = User::query()->sole();
        $this->assertSame(['admin@congty.vn', true], [$admin->email, $admin->is_admin]);
        $this->assertGuest(); // cài xong về trang đăng nhập, người cài tự đăng nhập bằng Admin vừa tạo

        // trình cài đặt không còn; trang đăng nhập mở được
        $this->get('/install')->assertNotFound();
        $this->get('/login')->assertOk();
    }

    public function test_sample_data_is_installed_only_when_asked()
    {
        config(['app.installer' => true]);
        $this->fakeDatabase();

        $this->post('/install', $this->form(['demo' => '1']))->assertSessionHasNoErrors()->assertRedirect('/login');
        $this->assertSame('success', session('inertia.flash_data.toast.type'));
        $this->assertSame('DEMO', Project::query()->sole()->code);
        $this->assertSame(1, User::count());
        $this->assertGuest();
    }

    public function test_wrong_database_or_database_in_use_is_refused()
    {
        config(['app.installer' => true]);
        $fake = $this->fakeDatabase("SQLSTATE[HY000] [1045] Access denied for user 'cpuser_tm'@'localhost'");

        $this->post('/install', $this->form())->assertSessionHasErrors('db_host');
        $this->assertSame(0, User::count());
        $this->assertStringContainsString('APP_INSTALLER=true', (string) file_get_contents("{$this->dir}/.env"));

        // database đã có người dùng: không cài đè
        $fake->error = null;
        User::factory()->create();
        $this->post('/install', $this->form())->assertSessionHasErrors('db_database');

        // mật khẩu yếu, không khớp
        $this->post('/install', $this->form(['admin_password' => '123', 'admin_password_confirmation' => '456']))->assertSessionHasErrors('admin_password');
    }

    public function test_windows_setup_only_asks_for_the_admin()
    {
        config([
            'app.installer' => true, 'app.local_setup' => true, 'app.url' => 'http://127.0.0.1:8001',
            'database.connections.mysql.host' => '127.0.0.1', 'database.connections.mysql.port' => '3307',
            'database.connections.mysql.database' => 'testmanagement', 'database.connections.mysql.username' => 'root',
            'database.connections.mysql.password' => 'gia-tri-gia',
        ]);
        $this->fakeDatabase();

        $this->get('/install')->assertOk()->assertInertia(fn (Assert $page) => $page->where('local', true))->assertDontSee('gia-tri-gia');

        // form gửi kèm database khác cũng không đổi được cái install.bat đã dựng
        $this->post('/install', ['db_host' => 'evil.example.com', 'app_url' => 'https://evil.example.com', 'admin_name' => 'Quản trị',
            'admin_email' => 'admin@congty.vn', 'admin_password' => 'Rat-kho-doan-2026!', 'admin_password_confirmation' => 'Rat-kho-doan-2026!'])
            ->assertSessionHasNoErrors()->assertRedirect('/login');

        $env = (string) file_get_contents("{$this->dir}/.env");
        foreach (["APP_URL=http://127.0.0.1:8001\n", "DB_HOST=127.0.0.1\n", "DB_PORT=3307\n", "DB_DATABASE=testmanagement\n", "DB_PASSWORD=gia-tri-gia\n", "APP_INSTALLER=false\n"] as $line) {
            $this->assertStringContainsString($line, $env);
        }
        $this->assertStringNotContainsString('evil', $env);

        // việc nền chạy khi có người mở hệ thống: không nhắc thêm cron
        $this->app['env'] = 'production';
        $this->assertFalse(Installer::cronMissing());
    }

    public function test_dashboard_suggests_cron_to_admins_until_it_runs()
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $member = User::factory()->create();
        $this->app['env'] = 'production';

        $this->actingAs($admin)->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('cron', true));
        $this->get('/admin/background')->assertInertia(fn (Assert $page) => $page
            ->where('cron', fn (string $cron) => ! str_starts_with($cron, '*') && str_contains($cron, 'artisan schedule:run')));
        $this->actingAs($member)->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('cron', false));

        // lịch nền chạy (cron đã thêm): khung nhắc tự ẩn
        Installer::beat();
        $this->actingAs($admin)->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('cron', false));

        // máy dev không chạy cron: không nhắc
        $this->app['env'] = 'local';
        Cache::forget(Installer::HEARTBEAT);
        $this->actingAs($admin)->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('cron', false));
    }
}
