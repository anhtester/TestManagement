<?php

namespace App\Http\Middleware;

use App\Settings\GeneralSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Cài đặt chung Admin nhập trên web đè lên .env. Chưa cài hay cơ sở dữ liệu đang hỏng thì dùng .env. */
class ApplyGeneralSettings
{
    /** @param  Closure(Request): (Response)  $next */
    public function handle(Request $request, Closure $next): Response
    {
        rescue(fn () => GeneralSettings::apply(), report: false);

        return $next($request);
    }
}
