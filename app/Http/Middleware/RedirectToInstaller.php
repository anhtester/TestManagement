<?php

namespace App\Http\Middleware;

use App\Support\Installer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Chưa cài (APP_INSTALLER=true trong .env, gói cài đặt cPanel tạo sẵn): mọi trang chuyển về /install. Đã cài: /install
 * không còn tồn tại.
 */
class RedirectToInstaller
{
    /** @param  Closure(Request): (Response)  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $installing = $request->is('install', 'install/*');

        // đổi ngôn ngữ, sáng tối ở trang cài đặt: khách chỉ lưu cookie, không cần cơ sở dữ liệu
        if (Installer::active() && ! $installing && ! $request->is('preferences')) {
            return redirect('/install');
        }

        if (! Installer::active() && $installing) {
            abort(404);
        }

        return $next($request);
    }
}
