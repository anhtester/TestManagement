<?php

namespace App\Console\Commands;

use App\Backup\SqlFile;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use ZipArchive;

/**
 * Gói cài đặt cho cPanel (docs/INSTALL.md): một file zip có sẵn vendor/ (không gói dev) và giao diện đã build, để server
 * chỉ cần PHP + MySQL, không cần cron, Composer, Node hay SSH. Chạy trên máy dev:
 *
 *   npm run build
 *   php artisan tm:package --composer="php C:/composer/composer.phar"
 *   php artisan tm:package --desktop      gói cho người dùng tự cài trên máy Windows, Mac
 *
 * Chỉ lấy file git theo dõi hoặc file mới chưa bị .gitignore loại (không bao giờ lẫn .env, file thử của máy dev), trong
 * danh sách INCLUDE.
 */
class Package extends Command
{
    protected $signature = 'tm:package {--composer=composer : Lệnh gọi Composer} {--out=dist : Thư mục để file zip} {--desktop : Gói cài trên máy cá nhân Windows, Mac thay cho gói cPanel}';

    protected $description = 'Đóng gói zip: cài trên cPanel (kèm vendor/ và asset), hoặc trên máy cá nhân Windows, Mac (--desktop)';

    /** Thư mục và file cần để chạy; còn lại (test, mã nguồn giao diện, công cụ, ngữ cảnh Claude) không vào gói */
    public const INCLUDE = [
        'app/', 'bootstrap/', 'config/', 'database/', 'lang/', 'public/', 'resources/views/', 'resources/templates/', 'resources/trace-viewer/', 'routes/', 'storage/',
        'docs/API.md', 'docs/openapi.json', 'docs/CLI.md', 'docs/MCP.md', 'docs/RUNNER.md', 'docs/AI-CHAT.md', 'docs/INSTALL.md', 'docs/en/', 'artisan', 'composer.json', 'composer.lock', '.env.install',
    ];

    /**
     * Gói máy cá nhân: đủ mã nguồn để install.bat (Windows) và install.command (Mac, Docker) tự dựng. Chỉ thêm đúng thứ cần:
     * ghi chú làm việc, kế hoạch, lộ trình, danh sách lỗi, test không được lọt ra ngoài
     */
    public const DESKTOP = [
        'app/', 'bootstrap/', 'config/', 'database/', 'lang/', 'public/', 'resources/', 'routes/', 'storage/', 'design/ui-kit/',
        'docs/API.md', 'docs/openapi.json', 'docs/CLI.md', 'docs/MCP.md', 'docs/RUNNER.md', 'docs/AI-CHAT.md', 'docs/en/',
        'docs/INSTALL.md', 'docs/INSTALL-WINDOWS.md', 'docs/INSTALL-DOCKER.md',
        'artisan', 'composer.json', 'composer.lock', 'package.json', 'package-lock.json', '.npmrc', 'vite.config.ts', 'tsconfig.json', 'components.json', '.env.install',
        'install.bat', 'start.bat', 'stop.bat', 'tools/windows/',
        'install.command', 'start.command', 'stop.command', 'tools/mac/tm.sh', 'Dockerfile', 'compose.yaml', '.dockerignore', 'docker/entrypoint.sh', 'docker/php.ini', 'docker/setup.php',
    ];

    public function handle(): int
    {
        if ($this->option('desktop')) {
            return $this->desktop();
        }

        if (! is_file(public_path('build/manifest.json'))) {
            $this->error('Chưa có public/build: chạy npm run build trước.');

            return self::FAILURE;
        }

        $stale = collect(File::allFiles(resource_path('js')))->first(fn ($f) => $f->getMTime() > filemtime(public_path('build/manifest.json')));

        if ($stale !== null) {
            $this->error("public/build cũ hơn {$stale->getRelativePathname()}: chạy npm run build lại.");

            return self::FAILURE;
        }

        $name = 'testmanagement-'.$this->version();
        $stage = storage_path("app/private/package/{$name}");
        File::deleteDirectory($stage);
        File::ensureDirectoryExists($stage);

        // 1. file đang theo dõi trong git, đúng danh sách cần chạy
        $count = 0;

        foreach ($this->files(self::INCLUDE) as $path) {
            File::ensureDirectoryExists(dirname("{$stage}/{$path}"));
            copy(base_path($path), "{$stage}/{$path}");
            $count++;
        }

        file_put_contents("{$stage}/database/".SqlFile::MANIFEST, $this->migrations());

        // 2. giao diện đã build (không nằm trong git), .htaccess cho trường hợp giải nén thẳng vào public_html
        File::copyDirectory(public_path('build'), "{$stage}/public/build");
        copy(base_path('deploy/cpanel/.htaccess'), "{$stage}/.htaccess");
        copy(base_path('docs/INSTALL.md'), "{$stage}/CAI-DAT.md");

        // 3. vendor không có gói dev; package:discover ghi bootstrap/cache để server khỏi phải chạy Composer
        $this->line('Cài vendor/ (không gói dev)…');
        $this->exec([...$this->composer(), 'install', '--no-dev', '--optimize-autoloader', '--no-interaction', '--no-progress', '--no-scripts', '--prefer-dist'], $stage, 900);
        $this->exec([PHP_BINARY, 'artisan', 'package:discover'], $stage, 120, ['APP_ENV' => 'production', 'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)), 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:']);
        File::delete(glob("{$stage}/bootstrap/cache/config.php") ?: []);

        // 4. nén
        [$zip, $zipPath] = $this->openZip($name);

        if ($zip === null) {
            return self::FAILURE;
        }

        foreach (File::allFiles($stage, true) as $file) {
            $entry = str_replace('\\', '/', $file->getRelativePathname());
            $zip->addFile($file->getPathname(), $entry);
            // Linux giữ quyền: thư mục ghi được, artisan chạy được
            $zip->setExternalAttributesName($entry, ZipArchive::OPSYS_UNIX, ($entry === 'artisan' ? 0755 : 0644) << 16);
        }

        $zip->close();
        File::deleteDirectory($stage);

        $this->info(sprintf('Đã tạo %s (%s file mã nguồn, %.1f MB).', $zipPath, $count, filesize($zipPath) / 1024 / 1024));
        $this->line('Cài: tải lên cPanel, giải nén, trỏ tên miền vào public/, mở trang web và làm theo trình cài đặt (CAI-DAT.md).');

        return self::SUCCESS;
    }

    private function desktop(): int
    {
        $name = 'testmanagement-windows-mac-'.$this->version();
        [$zip, $zipPath] = $this->openZip($name);

        if ($zip === null) {
            return self::FAILURE;
        }

        $files = $this->files(self::DESKTOP);
        // cả gói nằm trong một thư mục: giải nén ra không vương vãi, bản mới chép đè đúng chỗ bản cũ
        $add = function (string $path, string $content) use ($zip): void {
            $entry = "TestManagement/{$path}";
            $zip->addFromString($entry, $content);
            // Mac chỉ chạy được file bấm đúp có quyền thực thi
            $run = $path === 'artisan' || str_ends_with($path, '.command') || str_ends_with($path, '.sh');
            $zip->setExternalAttributesName($entry, ZipArchive::OPSYS_UNIX, ($run ? 0100755 : 0100644) << 16);
        };

        foreach ($files as $path) {
            $add($path, (string) file_get_contents(base_path($path)));
        }

        $add('database/'.SqlFile::MANIFEST, $this->migrations());
        // BOM và CRLF: Notepad và TextEdit đều đọc đúng tiếng Việt
        $guide = (string) file_get_contents(base_path('deploy/desktop/DOC-TRUOC.txt'));
        $add('DOC-TRUOC.txt', "\u{FEFF}".preg_replace('/\R/', "\r\n", $guide));

        if (! $zip->close()) {
            $this->error("Không ghi được {$zipPath}");

            return self::FAILURE;
        }

        $this->info(sprintf('Đã tạo %s (%s file, %.1f MB).', $zipPath, count($files) + 2, filesize($zipPath) / 1024 / 1024));
        $this->line('Cài: giải nén, đọc DOC-TRUOC.txt. Windows bấm đúp install.bat; Mac mở Docker Desktop rồi bấm đúp install.command.');

        return self::SUCCESS;
    }

    private function version(): string
    {
        $commit = trim($this->exec(['git', 'describe', '--tags', '--always', '--dirty'], base_path()));

        return now()->format('Ymd').'-'.($commit ?: 'x');
    }

    /** @return array{?ZipArchive, string} */
    private function openZip(string $name): array
    {
        $dir = (string) $this->option('out');
        $dir = preg_match('~^([A-Za-z]:)?[/\\\\]~', $dir) ? $dir : base_path($dir);
        File::ensureDirectoryExists($dir);
        $path = "{$dir}/{$name}.zip";
        @unlink($path);
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            $this->error("Không tạo được {$path}");

            return [null, $path];
        }

        return [$zip, $path];
    }

    /**
     * File git biết (đã theo dõi hoặc mới tạo, không bị bỏ qua) và nằm trong danh sách
     *
     * @param  list<string>  $include
     * @return list<string>
     */
    private function files(array $include): array
    {
        $known = preg_split('/\R/', trim($this->exec(['git', 'ls-files', '--cached', '--others', '--exclude-standard'], base_path()))) ?: [];
        $wanted = fn (string $path): bool => array_any($include, fn (string $prefix): bool => $path === $prefix || (str_ends_with($prefix, '/') && str_starts_with($path, $prefix)));

        return array_values(array_filter($known, fn (string $path): bool => $wanted($path) && is_file(base_path($path))));
    }

    /** Migration của gói này: giải nén gói cũ đè lên bản mới thì biết file nào là của bản mới (SqlFile::known) */
    private function migrations(): string
    {
        return (string) json_encode(array_map(fn (string $f): string => basename($f, '.php'), glob(database_path('migrations/*.php')) ?: []), JSON_PRETTY_PRINT);
    }

    /** @return list<string> */
    private function composer(): array
    {
        return preg_split('/\s+/', trim((string) $this->option('composer'))) ?: ['composer'];
    }

    /**
     * @param  list<string>  $command
     * @param  array<string, string>  $env
     */
    private function exec(array $command, string $cwd, int $timeout = 60, array $env = []): string
    {
        $process = new Process($command, $cwd, $env === [] ? null : [...getenv(), ...$env], null, $timeout);
        $process->mustRun();

        return $process->getOutput();
    }
}
