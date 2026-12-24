<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Trình cài đặt web cho cPanel (docs/INSTALL.md): gói zip có sẵn vendor/ và asset, người cài chỉ trỏ tên miền vào public/
 * rồi mở trang /install. Chỉ chạy khi .env có APP_INSTALLER=true (gói cài đặt tạo sẵn); cài xong thì tự tắt.
 *
 * @phpstan-type Check array{key: string, ok: bool, value: string, required: bool}
 */
class Installer
{
    public const PHP_MIN = '8.4.0';

    /** Extension bắt buộc => để làm gì (khoá dịch install.ext.*) */
    public const EXTENSIONS = ['pdo_mysql', 'mbstring', 'openssl', 'fileinfo', 'zip', 'gd', 'dom', 'simplexml', 'ctype', 'tokenizer'];

    public static function active(): bool
    {
        return (bool) config('app.installer');
    }

    /** Cài bằng install.bat hoặc Docker: cơ sở dữ liệu đã dựng sẵn, chỉ còn tạo Admin */
    public static function local(): bool
    {
        return (bool) config('app.local_setup');
    }

    /**
     * Địa chỉ và cơ sở dữ liệu install.bat (Docker: docker/setup.php) đã ghi vào .env, theo đúng tên trường của form cài đặt.
     *
     * @return array{app_url: string, db_host: string, db_port: string, db_database: string, db_username: string, db_password: string}
     */
    public function localSettings(): array
    {
        $db = (array) config('database.connections.mysql');

        return [
            'app_url' => (string) config('app.url'),
            'db_host' => (string) $db['host'], 'db_port' => (string) $db['port'], 'db_database' => (string) $db['database'],
            'db_username' => (string) $db['username'], 'db_password' => (string) $db['password'],
        ];
    }

    /** @return list<Check> */
    public function checks(): array
    {
        $checks = [['key' => 'php', 'ok' => version_compare(PHP_VERSION, self::PHP_MIN, '>='), 'value' => PHP_VERSION, 'required' => true]];

        foreach (self::EXTENSIONS as $ext) {
            $checks[] = ['key' => "ext:{$ext}", 'ok' => extension_loaded($ext), 'value' => $ext, 'required' => true];
        }

        // mật khẩu băm Argon2id (docs/PLAN.md mục 9): PHP phải được build kèm libargon2
        $checks[] = ['key' => 'argon2id', 'ok' => defined('PASSWORD_ARGON2ID'), 'value' => 'PASSWORD_ARGON2ID', 'required' => true];

        foreach (['storage', 'bootstrap/cache'] as $dir) {
            $checks[] = ['key' => "writable:{$dir}", 'ok' => is_writable(base_path($dir)), 'value' => $dir, 'required' => true];
        }

        $env = app()->environmentFilePath();
        $checks[] = ['key' => 'writable:.env', 'ok' => is_file($env) ? is_writable($env) : is_writable(dirname($env)), 'value' => '.env', 'required' => true];

        // thấp hơn vẫn cài được vì file gửi theo từng khúc; trang cài đặt chỉ chỗ sửa php.ini
        foreach ((array) config('uploads.php_ini') as $name => $min) {
            $value = (string) ini_get($name);
            $bytes = self::bytes($value);
            // memory_limit = -1, post_max_size = 0: không giới hạn
            $checks[] = ['key' => "ini:{$name}", 'ok' => $bytes <= 0 || $bytes >= self::bytes($min), 'value' => $value, 'required' => false];
        }

        return $checks;
    }

    /**
     * Chỗ sửa và các dòng cần có để PHP nhận file lớn; null nếu máy chủ đã đủ.
     *
     * @return array{file: string|null, lines: string}|null
     */
    public function phpIni(): ?array
    {
        $low = array_filter($this->checks(), fn (array $c): bool => str_starts_with($c['key'], 'ini:') && ! $c['ok']);

        if ($low === []) {
            return null;
        }

        $names = array_map(fn (array $c): string => substr($c['key'], 4), $low);

        return [
            'file' => php_ini_loaded_file() ?: null,
            'lines' => implode("\n", array_map(fn (string $n): string => "{$n} = ".config("uploads.php_ini.{$n}"), array_values($names))),
        ];
    }

    public function ready(): bool
    {
        return array_filter($this->checks(), fn (array $c) => $c['required'] && ! $c['ok']) === [];
    }

    /**
     * Dùng CSDL này cho phần còn lại của lần gọi và thử kết nối. Trả câu lỗi của MySQL, null nếu được.
     *
     * @param  array{host: string, port: int|string, database: string, username: string, password: string|null}  $db
     */
    public function connect(array $db): ?string
    {
        config([
            'database.default' => 'mysql',
            'database.connections.mysql.host' => $db['host'],
            'database.connections.mysql.port' => (string) $db['port'],
            'database.connections.mysql.database' => $db['database'],
            'database.connections.mysql.username' => $db['username'],
            'database.connections.mysql.password' => (string) $db['password'],
        ]);
        DB::purge('mysql');

        try {
            DB::connection('mysql')->getPdo();

            return null;
        } catch (Throwable $e) {
            // câu của PDO có thể kèm tên người dùng, không bao giờ kèm mật khẩu
            return Str::limit(trim((string) preg_replace('/\s*\(Connection: .*$/s', '', $e->getMessage())), 300);
        }
    }

    /** Bảng của hệ thống đã có trong CSDL này: không cài đè lên dữ liệu cũ */
    public function databaseInUse(): bool
    {
        return DB::connection()->getSchemaBuilder()->hasTable('users') && DB::table('users')->exists();
    }

    /**
     * Ghi .env, tạo bảng, tạo Admin, tắt trình cài đặt.
     *
     * @param  array<string, mixed>  $data  app_url, db_*, mail_*, admin_*
     */
    public function install(array $data): User
    {
        set_time_limit(300);
        $mail = ($data['mail_host'] ?? null) !== null;

        EnvFile::set(app()->environmentFilePath(), [
            'APP_URL' => rtrim((string) $data['app_url'], '/'),
            'DB_CONNECTION' => 'mysql',
            'DB_HOST' => (string) $data['db_host'],
            'DB_PORT' => (string) $data['db_port'],
            'DB_DATABASE' => (string) $data['db_database'],
            'DB_USERNAME' => (string) $data['db_username'],
            'DB_PASSWORD' => (string) ($data['db_password'] ?? ''),
            ...($mail ? [
                'MAIL_MAILER' => 'smtp',
                'MAIL_HOST' => (string) $data['mail_host'],
                'MAIL_PORT' => (string) ($data['mail_port'] ?? 587),
                'MAIL_USERNAME' => (string) ($data['mail_username'] ?? ''),
                'MAIL_PASSWORD' => (string) ($data['mail_password'] ?? ''),
                'MAIL_FROM_ADDRESS' => (string) ($data['mail_from'] ?? $data['admin_email']),
            ] : []),
        ]);

        Artisan::call('migrate', ['--force' => true]);

        $admin = User::query()->firstOrNew(['email' => Str::lower((string) $data['admin_email'])]);
        $admin->forceFill([
            'name' => (string) $data['admin_name'], 'password' => (string) $data['admin_password'],
            'is_admin' => true, 'email_verified_at' => now(),
        ])->save();

        // cuối cùng mới tắt: lỗi giữa chừng thì mở lại /install làm tiếp được
        EnvFile::set(app()->environmentFilePath(), ['APP_INSTALLER' => 'false']);
        config(['app.installer' => false]);

        return $admin;
    }

    /** Lệnh cron cho ô Command của cPanel (lịch Once Per Minute chọn riêng). Hiện ở Quản trị → Chạy nền */
    public static function cron(): string
    {
        return self::phpBinary().' '.base_path('artisan').' schedule:run >> /dev/null 2>&1';
    }

    public const HEARTBEAT = 'schedule:heartbeat';

    /** Lịch nền vừa chạy (routes/console.php, mỗi phút) */
    public static function beat(): void
    {
        Cache::forever(self::HEARTBEAT, now()->getTimestamp());
    }

    /** Máy chủ chưa có cron: Tổng quan gợi ý Admin thêm. Chỉ ở production: máy dev và bản cài bằng install.bat không chạy cron. */
    public static function cronMissing(): bool
    {
        return app()->isProduction() && ! self::local() && ! self::cronRunning();
    }

    /** Cron có chạy trong 15 phút qua không, ở mọi môi trường. Không có thì trình duyệt chạy việc nền thay (BackgroundTasks) */
    public static function cronRunning(): bool
    {
        $last = Cache::get(self::HEARTBEAT);

        return is_int($last) && $last >= now()->subMinutes(15)->getTimestamp();
    }

    private static function phpBinary(): string
    {
        // cPanel có nhiều bản PHP, `php` trong cron thường là bản cũ: lấy đúng bản đang chạy web. open_basedir có thể chặn is_file
        $cli = PHP_BINDIR.'/php';

        if (PHP_OS_FAMILY !== 'Windows' && @is_file($cli)) {
            return $cli;
        }

        $name = basename(PHP_BINARY); // có máy PHP_BINARY để trống

        // PHP chạy dạng FPM / LiteSpeed thì PHP_BINARY là trình chạy web, không gọi được từ cron
        return $name === '' || preg_match('/(fpm|lsphp|httpd|apache)/i', $name) ? 'php' : PHP_BINARY;
    }

    private static function bytes(string $size): int
    {
        $number = (int) $size;

        return match (strtolower(substr(trim($size), -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }
}
