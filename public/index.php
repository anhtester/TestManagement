<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

// Gói cài đặt cPanel (docs/INSTALL.md): chưa có .env thì tạo từ .env.install với APP_KEY sinh riêng cho máy chủ này,
// rồi trình cài đặt /install làm nốt. Đã có .env (máy dev, server đã cài) thì không làm gì.
if (! file_exists($env = __DIR__.'/../.env') && file_exists($template = __DIR__.'/../.env.install')) {
    $key = 'base64:'.base64_encode(random_bytes(32));
    file_put_contents($env, preg_replace('/^APP_KEY=.*$/m', 'APP_KEY='.$key, (string) file_get_contents($template)), LOCK_EX);
}

// Register the Composer autoloader...
require __DIR__.'/../vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
