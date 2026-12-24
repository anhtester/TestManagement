<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Trang và service worker của trình xem trace Playwright (phần tĩnh còn lại ở public/trace-viewer). Trình xem chạy cùng địa chỉ
 * với app nên phải đi qua đây: chỉ mở trace lưu trong hệ thống, và CSP chặn nó tải bất cứ thứ gì từ nơi khác.
 */
class TraceViewerController extends Controller
{
    public function __invoke(Request $request, string $file): BinaryFileResponse
    {
        $trace = $request->query('trace');
        $own = '~^'.preg_quote($request->getSchemeAndHttpHost(), '~').'/projects/[A-Za-z0-9_-]+/attachments/\d+\?[^#]*$~';
        abort_unless($trace === null || (is_string($trace) && preg_match($own, $trace) === 1), 404);

        $path = resource_path("trace-viewer/{$file}");
        $isScript = str_ends_with($file, '.js');
        // script nội tuyến có sẵn trong trang: cho đúng nội dung đó
        preg_match_all('~<script>(.*?)</script>~s', $isScript ? '' : (string) file_get_contents($path), $inline);
        $hashes = array_map(fn (string $code): string => "'sha256-".base64_encode(hash('sha256', $code, true))."'", $inline[1]);

        return response()->file($path, [
            'Content-Type' => $isScript ? 'text/javascript; charset=utf-8' : 'text/html; charset=utf-8',
            'Cache-Control' => 'private, no-cache',
            'Content-Security-Policy' => implode('; ', [
                "default-src 'self'", implode(' ', ["script-src 'self'", ...$hashes]), "style-src 'self' 'unsafe-inline'",
                "img-src 'self' data: blob:", "media-src 'self' data: blob:", "font-src 'self' data:", "connect-src 'self' data: blob:",
                "frame-src 'self' data: blob:", "object-src 'none'", "base-uri 'self'", "form-action 'none'", "frame-ancestors 'self'",
            ]),
        ]);
    }
}
