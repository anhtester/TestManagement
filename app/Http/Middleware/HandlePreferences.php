<?php

namespace App\Http\Middleware;

use App\Support\Preferences;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Đặt ngôn ngữ và chia sẻ cài đặt giao diện cho Blade (thuộc tính trên <html>, tránh nháy màu khi tải)
 * và cho Inertia (qua HandleInertiaRequests). Thay cho HandleAppearance của starter kit.
 */
class HandlePreferences
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $preferences = Preferences::resolve($request);

        App::setLocale($preferences['lang']);
        $request->attributes->set('preferences', $preferences);
        View::share('preferences', $preferences);

        return $next($request);
    }
}
