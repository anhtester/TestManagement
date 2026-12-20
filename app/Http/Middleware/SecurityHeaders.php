<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Header bảo mật cho mọi phản hồi (rule bao-mat):
 * - nosniff: trình duyệt không đoán loại file (file tải lên không bị chạy như HTML / script);
 * - chống nhúng trang vào iframe của site khác (clickjacking);
 * - không gửi đường dẫn đầy đủ sang site khác; tắt camera, micro, vị trí.
 * CSP cho trang (chặn script lạ) bật khi làm phần hiển thị Markdown của test case.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');

        return $response;
    }
}
