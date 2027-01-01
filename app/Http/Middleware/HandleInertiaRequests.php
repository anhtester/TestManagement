<?php

namespace App\Http\Middleware;

use App\Notify\NoticePresenter;
use App\Services\RolePermissionService;
use App\Settings\GeneralSettings;
use App\Support\Preferences;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            // trang Cài đặt, Nâng cấp vẫn mở được khi chưa đọc được cơ sở dữ liệu
            'logo' => rescue(fn () => GeneralSettings::imageUrl(), report: false),
            'logoSquare' => rescue(fn () => GeneralSettings::squareUrl(), report: false),
            'logoName' => rescue(fn () => GeneralSettings::showName(), true, report: false),
            // nền, bố cục của trang đăng nhập; trang Cài đặt, Nâng cấp luôn giữ kiểu đơn giản
            'loginLook' => $request->is('install*', 'upgrade*') ? null : rescue(fn () => GeneralSettings::login(), report: false),
            'auth' => [
                'user' => $request->user(),
            ],
            // số thông báo chưa đọc trên chuông
            // (trang Nâng cấp không đọc: bảng có thể còn thiếu cột)
            'unread' => fn () => $request->user() && ! $request->is('upgrade') ? NoticePresenter::unreadCount($request->user()) : 0,
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'preferences' => $request->attributes->get('preferences') ?? Preferences::resolve($request),
            'locale' => app()->getLocale(),
            'locales' => Preferences::LOCALES,
            // Chữ giao diện không gửi theo trang: trình duyệt tải file riêng có cache (resources/js/lib/words.ts).
            // Ở đây chỉ có tên các vai trò Admin tự tạo (không dịch)
            'roleLabels' => fn () => (object) ($request->user() && ! $request->is('upgrade') ? app(RolePermissionService::class)->customLabels() : []),
        ];
    }
}
