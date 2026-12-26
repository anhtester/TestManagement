<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Support\Preferences;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Cookie;
use Inertia\Inertia;
use Inertia\Response;

class PreferencesController extends Controller
{
    /**
     * Trang Cài đặt giao diện.
     */
    public function edit(): Response
    {
        return Inertia::render('settings/appearance');
    }

    /**
     * Lưu cài đặt. Dùng chung cho khách (đổi ngôn ngữ ở trang đăng nhập) và người đã đăng nhập.
     * Đã đăng nhập: lưu vào tài khoản. Luôn ghi cookie để trang khách và lần tải đầu cũng đúng.
     */
    public function update(Request $request): RedirectResponse|HttpResponse
    {
        $validated = $request->validate(Preferences::rules());

        $current = Preferences::resolve($request);
        $merged = Preferences::merge($current, Preferences::sanitize($validated));

        if ($user = $request->user()) {
            $user->forceFill(['preferences' => $merged])->save();
        }

        Cookie::queue(Preferences::COOKIE, Preferences::toCookie($merged), 60 * 24 * 365);

        // tuỳ chỉnh cột lưu ngầm (hooks/use-column-layout.ts), trang không cần tải lại gì
        return $request->wantsJson() ? response()->noContent() : back();
    }
}
