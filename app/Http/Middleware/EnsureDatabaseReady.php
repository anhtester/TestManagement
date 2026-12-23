<?php

namespace App\Http\Middleware;

use App\Backup\DatabaseRestore;
use App\Backup\DatabaseUpgrade;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Chạy trước mọi thứ đọc database (web, REST API, MCP):
 * - Đang khôi phục bản sao lưu: mọi yêu cầu nhận trang chờ.
 * - Mã mới, database cũ: mọi trang về /upgrade, API báo 503. Chỉ mở đường đăng nhập cho Admin vào bấm Nâng cấp.
 */
class EnsureDatabaseReady
{
    /** Vẫn dùng được khi database chưa nâng cấp */
    private const OPEN = [
        'up', 'upgrade', 'preferences', 'login', 'logout', 'two-factor-challenge', 'passkeys/*', 'auth/*/redirect', 'auth/*/callback',
        'forgot-password', 'reset-password', 'reset-password/*',
    ];

    public function __construct(private readonly DatabaseRestore $restore) {}

    /** @param  Closure(Request): (Response)  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $api = $request->is('api/*', 'mcp') || $request->expectsJson();

        if (DatabaseRestore::running() && ! $this->restore->resume()) {
            $wait = ['Retry-After' => '10', 'Cache-Control' => 'no-store'];
            $stuck = DatabaseRestore::stuck();

            return $api
                ? response()->json(['message' => __($stuck === null ? 'admin.restore.wait.help' : 'admin.restore.stuck.api')], 503, $wait)
                : response()->view('errors.restoring', ['stuck' => $stuck], 503, $wait);
        }

        if ($request->is(...self::OPEN) || DatabaseUpgrade::pending() === []) {
            return $next($request);
        }

        return $api
            ? response()->json(['message' => __('upgrade.api')], 503, ['Retry-After' => '60'])
            : redirect('/upgrade', 303);
    }
}
