<?php

namespace App\Http\Middleware;

use App\Support\ItemKey;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Mở trang ticket, lần chạy, automation, job bằng số (link cũ, thông báo cũ): chuyển hẳn sang địa chỉ có mã. File tải về, feed thì không. */
class CanonicalItemKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();

        if ($request->isMethod('GET') && $route !== null && str_ends_with($route->uri(), '{number}') && ($family = ItemKey::family($route)) !== null && ($code = ItemKey::project($route)) !== null) {
            $raw = (string) $route->originalParameter('number');

            if (ctype_digit($raw)) {
                $path = (string) preg_replace("#/{$family}/{$raw}(?=/|$)#", "/{$family}/".ItemKey::key($code, $family, (int) $raw), $request->getPathInfo(), 1);
                $query = $request->getQueryString();

                return redirect($path.($query ? "?{$query}" : ''), 301);
            }
        }

        return $next($request);
    }
}
