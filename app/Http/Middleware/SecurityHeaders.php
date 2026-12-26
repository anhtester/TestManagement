<?php

namespace App\Http\Middleware;

use App\Auth\Recaptcha;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Header bảo mật cho mọi phản hồi (rule bao-mat):
 * - nosniff: trình duyệt không đoán loại file (file tải lên không bị chạy như HTML / script);
 * - chống nhúng trang vào iframe của site khác (clickjacking);
 * - không gửi đường dẫn đầy đủ sang site khác; tắt camera, micro, vị trí.
 * - CSP cho trang: chỉ chạy script của app (đúng nonce), nên nội dung Markdown có lọt HTML lạ cũng không chạy được.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        // Vite chạy hot (npm run dev) lấy script từ cổng khác và chèn script nội tuyến: chỉ khi phát triển mới bỏ CSP
        $nonce = Vite::isRunningHot() ? null : Vite::useCspNonce();
        $response = $next($request);

        // phản hồi tự khai CSP (report automation trong khung cách ly, trình xem trace) thì giữ nguyên
        if ($nonce !== null && $this->isPage($response) && ! $response->headers->has('Content-Security-Policy')) {
            // chỉ trang đăng nhập, Quên mật khẩu (khi bật) và trang Admin thử khoá mới được nạp script của Google
            $captcha = $request->routeIs('admin.sso.index') || ($request->routeIs('login', 'password.request') && Recaptcha::siteKey() !== null);
            $google = $captcha ? ' https://www.google.com/recaptcha/ https://www.gstatic.com/recaptcha/' : '';
            $response->headers->set('Content-Security-Policy', implode('; ', [
                "default-src 'self'",
                "script-src 'self' 'nonce-{$nonce}'{$google}",
                "style-src 'self' 'unsafe-inline'", // React và Radix đặt style trên phần tử
                "img-src 'self' data: blob:",
                "font-src 'self' data:",
                "connect-src 'self'{$google}",
                ...($captcha ? ["frame-src 'self' https://www.google.com/recaptcha/ https://recaptcha.google.com/recaptcha/"] : []),
                "object-src 'none'",
                "base-uri 'self'",
                "form-action 'self'",
                "frame-ancestors 'self'",
            ]));
        }

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');

        return $response;
    }

    /** Trang HTML của app. Trang báo lỗi chi tiết của Laravel (chỉ có khi APP_DEBUG) dùng script nội tuyến nên chừa ra. */
    private function isPage(Response $response): bool
    {
        return str_contains((string) $response->headers->get('Content-Type'), 'text/html')
            && ! ($response->isServerError() && config('app.debug'));
    }
}
