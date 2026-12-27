<?php

namespace App\Models;

use App\Background\BackgroundTasks;
use Illuminate\Http\Request;
use LogicException;
use Spatie\Activitylog\Models\Activity;

/**
 * Audit log (bảng activity_log của spatie/laravel-activitylog) - KHÔNG sửa được (rule bao-mat).
 * - Chặn update / delete ở tầng model. Chỉ một chỗ xoá được: Admin bấm Xoá theo ngày, Xoá tất cả ở trang Nhật ký hoạt động
 *   (AuditTrail::clear, người dùng yêu cầu 28-12-2026); API, MCP và Project Manager không xoá được.
 * - Mỗi bản ghi tự kèm IP và trình duyệt của người thao tác.
 * - Không chạy lệnh activitylog:clean: không tự xoá, chỉ mất khi Admin bấm.
 */
class AuditLog extends Activity
{
    protected $table = 'activity_log';

    protected static function booted(): void
    {
        static::creating(function (AuditLog $log): void {
            if (BackgroundTasks::running() || (app()->runningInConsole() && ! app()->runningUnitTests())) {
                $log->properties = $log->properties->merge(['via' => 'console']);

                return;
            }

            $request = request();
            $token = $request->user()?->currentAccessToken();

            if ($token instanceof ApiToken) {
                $log->properties = $log->properties->merge(['via' => $request->is('mcp') ? 'mcp' : 'api', 'token' => $token->name]);
            }

            $log->properties = $log->properties->merge([
                'method' => $request->method(),
                'path' => self::path($request),
                'ip' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
            ]);
        });

        static::updating(fn () => throw new LogicException('Audit log không được sửa.'));
        static::deleting(fn () => throw new LogicException('Audit log không được xoá.'));
    }

    /** Đường dẫn đã gọi, không kèm tham số. Mã trong link mời, link đặt lại mật khẩu là bí mật nên được che. */
    private static function path(Request $request): string
    {
        $path = '/'.ltrim($request->path(), '/');
        $token = $request->route('token');

        return mb_substr(is_string($token) && $token !== '' ? str_replace($token, '•••', $path) : $path, 0, 255);
    }
}
