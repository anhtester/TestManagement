<?php

use App\Http\Middleware\ApplyGeneralSettings;
use App\Http\Middleware\AuthorizeApiToken;
use App\Http\Middleware\CanonicalItemKey;
use App\Http\Middleware\EndOtherSessions;
use App\Http\Middleware\EnsureDatabaseReady;
use App\Http\Middleware\EnsureProjectMember;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\HandlePreferences;
use App\Http\Middleware\ReadableJson;
use App\Http\Middleware\RedirectToInstaller;
use App\Http\Middleware\SecurityHeaders;
use App\Services\ApiTokenService;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['sidebar_state']);

        // tm sync pull trả lại nguyên file: cắt khoảng trắng đầu, cuối nội dung gửi lên là đổi file của người dùng
        $middleware->trimStrings(except: [fn (Request $request) => $request->is('api/v1/projects/*/pull')]);

        // header bảo mật cho mọi phản hồi, kể cả file phục vụ qua URL ký
        $middleware->append(SecurityHeaders::class);

        // đang khôi phục bản sao lưu, hoặc mã mới mà database chưa nâng cấp: giữ lại trước khi có ai đọc database
        $middleware->append(EnsureDatabaseReady::class);

        // tên, múi giờ, dung lượng tệp… Admin nhập trên web đè lên .env, cho cả web, API và MCP
        $middleware->append(ApplyGeneralSettings::class);

        $middleware->alias(['token' => AuthorizeApiToken::class]);

        $middleware->api(append: [ReadableJson::class]);

        // chưa cài: mọi trang về /install (gói cài đặt cPanel); đã cài: /install không còn
        $middleware->web(prepend: [RedirectToInstaller::class]);

        $middleware->web(append: [
            EndOtherSessions::class,
            CanonicalItemKey::class,
            EnsureUserIsActive::class,
            EnsureProjectMember::class,
            HandlePreferences::class,
            HandleInertiaRequests::class,
            // vài trang nạp hàng trăm file JS: header Link dài quá 16KB, nginx đứng trước trả lỗi 502; phần còn lại đã có trong <head>
            AddLinkHeadersForPreloadedAssets::using(15),
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*', 'mcp') || $request->expectsJson(),
        );
        // địa chỉ có bộ lọc không còn đúng (loại ticket vừa bị xoá, link cũ): mặc định Laravel quay về trang trước, mà trang trước lại là
        // chính nó nên trình duyệt chuyển vòng mãi. Bỏ bộ lọc và mở trang đó
        $exceptions->render(fn (ValidationException $e, Request $request) => $request->isMethod('GET') && ! $request->expectsJson()
            && $request->getQueryString() !== null && url()->previous() === $request->fullUrl() ? redirect($request->url()) : null);
        // token hết hạn, bị thu hồi hay sai: nói rõ để người dùng (và agent) biết phải làm gì
        $exceptions->render(fn (AuthenticationException $e, Request $request) => $request->is('api/*', 'mcp')
            ? response()->json(['message' => ApiTokenService::refusal($request->bearerToken())], 401, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : null);
    })->create();
