<?php

namespace App\Http\Middleware;

use App\Support\ItemKey;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Mở trang ticket, lần chạy, automation, job bằng số hay địa chỉ số nhiều cũ (link cũ, thông báo cũ): chuyển hẳn sang /ticket/CRM-29. File tải về, feed thì không. */
class CanonicalItemKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();

        if ($request->isMethod('GET') && $route !== null && str_ends_with($route->uri(), '{number}') && ($family = ItemKey::family($route)) !== null && ($code = ItemKey::project($route)) !== null) {
            $raw = (string) $route->originalParameter('number');
            $segment = (string) ItemKey::segment($route);

            if (ctype_digit($raw) || $segment !== $family) {
                $key = ItemKey::key($code, $family, (int) ItemKey::number($raw, $route));
                $path = (string) preg_replace('#/'.$segment.'/'.preg_quote($raw, '#').'(?=/|$)#', "/{$family}/{$key}", $request->getPathInfo(), 1);
                $query = $request->getQueryString();

                return redirect($path.($query ? "?{$query}" : ''), 301);
            }
        }

        return $next($request);
    }
}
