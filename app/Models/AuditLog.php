<?php

namespace App\Models;

use LogicException;
use Spatie\Activitylog\Models\Activity;

/**
 * Audit log (bảng activity_log của spatie/laravel-activitylog) — KHÔNG sửa, KHÔNG xoá được (rule bao-mat).
 * - Chặn update / delete ở tầng model; app không có route nào sửa hay xoá nhật ký.
 * - Mỗi bản ghi tự kèm IP và trình duyệt của người thao tác.
 * - Không chạy lệnh activitylog:clean: nhật ký giữ vĩnh viễn.
 */
class AuditLog extends Activity
{
    protected $table = 'activity_log';

    protected static function booted(): void
    {
        static::creating(function (AuditLog $log): void {
            if (app()->runningInConsole() && ! app()->runningUnitTests()) {
                $log->properties = $log->properties->merge(['via' => 'console']);

                return;
            }

            $request = request();
            $token = $request->user()?->currentAccessToken();

            if ($token instanceof ApiToken) {
                $log->properties = $log->properties->merge(['via' => $request->is('mcp') ? 'mcp' : 'api', 'token' => $token->name]);
            }

            $log->properties = $log->properties->merge([
                'ip' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
            ]);
        });

        static::updating(fn () => throw new LogicException('Audit log không được sửa.'));
        static::deleting(fn () => throw new LogicException('Audit log không được xoá.'));
    }
}
