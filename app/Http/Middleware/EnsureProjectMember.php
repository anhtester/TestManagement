<?php

namespace App\Http\Middleware;

use App\Models\Project;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Người có quyền xem mọi dự án thì chỉ xem: chặn mọi yêu cầu ghi trong dự án họ không tham gia ngay tại một chỗ, kể cả thao tác
 * chỉ cần "xem được dự án" (theo dõi ticket, đổi trạng thái ticket từng được giao, xoá file từng tải lên).
 */
class EnsureProjectMember
{
    /** Bộ lọc đã lưu là của riêng từng người, không phải dữ liệu của dự án */
    private const PERSONAL = ['projects.saved-filters.store', 'projects.saved-filters.destroy'];

    public function handle(Request $request, Closure $next): Response
    {
        $project = $request->route('project');

        if (! $request->isMethodSafe() && $project instanceof Project && $request->user() !== null && ! $request->routeIs(...self::PERSONAL)) {
            abort_unless($request->user()->can('participate', $project), 403);
        }

        return $next($request);
    }
}
