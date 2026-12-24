<?php

namespace App\Support;

/**
 * Header cho HTML do người dùng, CI hay AI gửi lên (report automation, file .html đính kèm): file có script nên không được tin.
 * CSP "sandbox" không có allow-same-origin đặt nó ở origin rỗng, không đọc được cookie, trang ngoài hay localStorage của app,
 * kể cả khi mở thẳng địa chỉ file; connect-src, form-action chặn gửi dữ liệu ra ngoài.
 */
class HtmlSandbox
{
    private const CSP = [
        "default-src 'none'", "script-src 'unsafe-inline' 'unsafe-eval' data: blob:", "style-src 'unsafe-inline' data: blob:",
        'img-src data: blob:', 'media-src data: blob:', 'font-src data:', 'connect-src data: blob:', 'frame-src data: blob:',
        "base-uri 'none'", "form-action 'none'", "frame-ancestors 'self'", 'sandbox allow-scripts allow-popups allow-downloads',
    ];

    /** @return array<string, string> */
    public static function headers(): array
    {
        return ['Content-Type' => 'text/html; charset=utf-8', 'Content-Security-Policy' => implode('; ', self::CSP), 'Referrer-Policy' => 'no-referrer'];
    }
}
