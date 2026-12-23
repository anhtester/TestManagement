<?php

/**
 * Phần PHP của bộ cài Windows (tools/windows/tm.ps1). Chạy trước khi có vendor/ nên không dùng Laravel.
 * Mỗi lệnh in một dòng JSON. Mật khẩu CSDL nhận qua biến môi trường TM_DB_PASSWORD, không đặt trên dòng lệnh.
 *
 *   php helper.php check
 *   php helper.php db-probe  <host> <port> <user>
 *   php helper.php db-create <host> <port> <user> <tên muốn dùng>
 *   php helper.php env-get   <file .env>
 *   php helper.php env-set   <file .env>        (đọc JSON {"KEY":"giá trị"} từ stdin)
 */

require __DIR__.'/../../app/Support/EnvFile.php';

use App\Support\EnvFile;

const EXTENSIONS = ['pdo_mysql', 'mbstring', 'openssl', 'fileinfo', 'zip', 'gd', 'dom', 'simplexml', 'ctype', 'tokenizer', 'curl', 'sodium', 'intl'];

function out(array $data): never
{
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), "\n";
    exit(0);
}

function connect(array $args): PDO
{
    return new PDO("mysql:host={$args[0]};port={$args[1]};charset=utf8mb4", $args[2], (string) getenv('TM_DB_PASSWORD'), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5,
    ]);
}

/** MySQL 8 hoặc MariaDB 10.6 trở lên (docs/PLAN.md mục 7) */
function supported(string $version): bool
{
    if (stripos($version, 'mariadb') !== false) {
        // MariaDB cũ báo "5.5.5-10.6.12-MariaDB"
        preg_match('/(\d+\.\d+\.\d+)-mariadb/i', $version, $m);

        return version_compare($m[1] ?? '0', '10.6.0', '>=');
    }

    return version_compare($version, '8.0.0', '>=');
}

$args = array_slice($argv, 2);

try {
    switch ($argv[1] ?? '') {
        case 'check':
            out([
                'version' => PHP_VERSION,
                'bits' => PHP_INT_SIZE * 8,
                'missing' => array_values(array_filter(EXTENSIONS, fn (string $e): bool => ! extension_loaded($e))),
                'argon2id' => defined('PASSWORD_ARGON2ID'),
                'cainfo' => (string) (ini_get('curl.cainfo') ?: ini_get('openssl.cafile')),
            ]);

        case 'db-probe':
            $version = (string) connect($args)->query('SELECT VERSION()')->fetchColumn();
            out(['ok' => supported($version), 'version' => $version]);

        case 'db-create':
            $pdo = connect($args);
            $exists = $pdo->prepare('SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name = ?');

            // tên đã có trên máy (kể cả đang trống) là của việc khác: lấy tên kế tiếp, không bao giờ ghi vào
            for ($i = 1, $name = $args[3]; $i < 100; $name = $args[3].'_'.(++$i)) {
                $exists->execute([$name]);

                if ((int) $exists->fetchColumn() === 0) {
                    $pdo->exec("CREATE DATABASE `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                    out(['ok' => true, 'database' => $name]);
                }
            }

            out(['ok' => false, 'error' => 'Không tìm được tên database còn trống']);

        case 'env-get':
            $values = [];

            foreach (preg_split('/\R/', (string) file_get_contents($args[0])) ?: [] as $line) {
                if (preg_match('/^\s*([A-Z][A-Z0-9_]*)\s*=\s*(.*?)\s*$/', $line, $m)) {
                    $values[$m[1]] = preg_match('/^"(.*)"$/', $m[2], $q) ? stripslashes($q[1]) : $m[2];
                }
            }

            out($values);

        case 'env-set':
            // PowerShell có thể gửi kèm BOM ở đầu stdin
            $json = (string) preg_replace('/^\xEF\xBB\xBF/', '', (string) stream_get_contents(STDIN));
            EnvFile::set($args[0], json_decode($json, true, 8, JSON_THROW_ON_ERROR));
            out(['ok' => true]);

        default:
            out(['ok' => false, 'error' => 'Lệnh không có']);
    }
} catch (Throwable $e) {
    out(['ok' => false, 'error' => $e->getMessage()]);
}
