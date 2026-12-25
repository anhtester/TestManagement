<?php

/**
 * Service "setup" của compose.yaml: lần đầu tạo .env từ .env.install với khoá và mật khẩu cơ sở dữ liệu ngẫu nhiên, các lần
 * sau giữ nguyên. Trang cài đặt chỉ còn hỏi tài khoản Admin (APP_LOCAL_SETUP), như bộ cài Windows.
 */

require __DIR__.'/../app/Support/EnvFile.php';

use App\Support\EnvFile;

[$env, $secret] = ['/config/.env', '/secrets/db_password'];
$url = 'http://localhost:'.((int) getenv('TM_PORT') ?: 8000);

if (! is_file($env)) {
    copy(__DIR__.'/../.env.install', $env);
    EnvFile::set($env, [
        'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
        'APP_URL' => $url,
        'APP_LOCAL_SETUP' => 'true',
        'DB_HOST' => 'db', 'DB_PORT' => '3306', 'DB_DATABASE' => 'testmanagement', 'DB_USERNAME' => 'testmanagement',
        'DB_PASSWORD' => bin2hex(random_bytes(24)),
    ]);
}

$text = (string) file_get_contents($env);

// Trước 26-12-2026 MariaDB chạy giờ UTC và app theo giờ đó. Nay container chạy giờ địa phương (TZ trong compose.yaml): ghim kết nối
// của app ở UTC, trước khi db khởi động lại, để mốc giờ đã lưu không nhảy theo
if (! preg_match('/^DB_TIMEZONE=/m', $text)) {
    EnvFile::set($env, ['DB_TIMEZONE' => '+00:00']);
    $text = (string) file_get_contents($env);
}

// đổi TM_PORT thì địa chỉ đổi theo; tên miền do người dùng tự đặt thì để nguyên
if (preg_match('~^APP_URL=(http://localhost:\d+)$~m', $text, $m) && $m[1] !== $url) {
    EnvFile::set($env, ['APP_URL' => $url]);
}

preg_match('/^DB_PASSWORD=(\w+)$/m', $text, $m);
file_put_contents($secret, $m[1] ?? '');

chown('/config', 'www-data');
chown($env, 'www-data');
chmod($env, 0600);
chmod($secret, 0444); // tiến trình của MariaDB phải đọc được; volume này chỉ nối vào setup và db

echo "TestManagement: {$url}\n";
