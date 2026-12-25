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
 *
 * Chỉ lấy file git theo dõi hoặc file mới chưa bị .gitignore loại (không bao giờ lẫn .env, file thử của máy dev), trong
 * danh sách INCLUDE.
 */
class Package extends Command
{
    protected $signature = 'tm:package {--composer=composer : Lệnh gọi Composer} {--out=dist : Thư mục để file zip}';

    protected $description = 'Đóng gói zip cài trên cPanel: kèm vendor/ và asset, có trình cài đặt web';

    /** Thư mục và file cần để chạy; còn lại (test, mã nguồn giao diện, công cụ, ngữ cảnh Claude) không vào gói */
    public const INCLUDE = [
        'app/', 'bootstrap/', 'config/', 'database/', 'lang/', 'public/', 'resources/views/', 'resources/templates/', 'resources/trace-viewer/', 'routes/', 'storage/',
        'docs/API.md', 'docs/openapi.json', 'docs/CLI.md', 'docs/MCP.md', 'docs/RUNNER.md', 'docs/AI-CHAT.md', 'docs/INSTALL.md', 'docs/en/', 'artisan', 'composer.json', 'composer.lock', '.env.install',
    ];

    public function handle(): int
    {
        if (! is_file(public_path('build/manifest.json'))) {
            $this->error('Chưa có public/build: chạy npm run build trước.');

            return self::FAILURE;
        }

        $stale = collect(File::allFiles(resource_path('js')))->first(fn ($f) => $f->getMTime() > filemtime(public_path('build/manifest.json')));

        if ($stale !== null) {
            $this->error("public/build cũ hơn {$stale->getRelativePathname()}: chạy npm run build lại.");

            return self::FAILURE;
        }

        $version = trim((string) $this->exec(['git', 'describe', '--tags', '--always', '--dirty'], base_path())) ?: now()->format('Ymd');
        $name = 'testmanagement-'.now()->format('Ymd').'-'.$version;
        $stage = storage_path("app/private/package/{$name}");
        File::deleteDirectory($stage);
        File::ensureDirectoryExists($stage);

        // 1. file đang theo dõi trong git, đúng danh sách cần chạy
        $tracked = preg_split('/\R/', trim((string) $this->exec(['git', 'ls-files', '--cached', '--others', '--exclude-standard'], base_path()))) ?: [];
        $count = 0;

        foreach ($tracked as $path) {
            if (! $this->wanted($path) || ! is_file(base_path($path))) {
                continue;
            }

            File::ensureDirectoryExists(dirname("{$stage}/{$path}"));
            copy(base_path($path), "{$stage}/{$path}");
            $count++;
        }

        // migration của gói này: giải nén gói cũ đè lên bản mới thì biết file nào là của bản mới (SqlFile::known)
        $migrations = array_map(fn (string $f): string => basename($f, '.php'), glob("{$stage}/database/migrations/*.php") ?: []);
        file_put_contents("{$stage}/database/".SqlFile::MANIFEST, json_encode($migrations, JSON_PRETTY_PRINT));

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
        File::ensureDirectoryExists(base_path((string) $this->option('out')));
        $zipPath = base_path((string) $this->option('out')."/{$name}.zip");
        @unlink($zipPath);
        $zip = new ZipArchive;

        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            $this->error("Không tạo được {$zipPath}");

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

    private function wanted(string $path): bool
    {
        foreach (self::INCLUDE as $prefix) {
            if ($path === $prefix || (str_ends_with($prefix, '/') && str_starts_with($path, $prefix))) {
                return true;
            }
        }

        return false;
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
