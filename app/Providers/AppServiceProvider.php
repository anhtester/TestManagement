<?php

namespace App\Providers;

use App\Models\ApiToken;
use App\Models\SystemSetting;
use App\Models\User;
use App\Notifications\InvitationNotification;
use App\Notify\Channels;
use App\Notify\DeliverNotice;
use App\Notify\MailServer;
use App\Support\FailureLog;
use App\Support\ItemKey;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Events\NotificationFailed;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Sanctum\Sanctum;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // máy chủ mail nhập trên web: đọc lúc cần gửi, không đụng database khi khởi động; chưa có bảng thì dùng .env
        $this->app->resolving('mail.manager', fn () => rescue(fn () => MailServer::apply(), report: false));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // {number} của ticket, lần chạy, automation, job: nhận cả mã (CRM-29, CRM-R4) lẫn số
        Route::bind('number', fn (string $value, RoutingRoute $route): int => ItemKey::number($value, $route) ?? abort(404));
        $this->configureDefaults();
        $this->configureApi();
        $this->configureNotifications();
        $this->configureMail();
    }

    /** Worker chạy lâu (VPS) giữ mailer cũ: trước mỗi job đọc lại cấu hình Admin vừa đổi */
    protected function configureMail(): void
    {
        // mọi email gửi hỏng (thử, thông báo, lời mời, đặt lại mật khẩu) đều vào Nhật ký hoạt động
        Event::listen(NotificationFailed::class, function (NotificationFailed $event): void {
            $error = $event->data['exception'] ?? null;

            if ($event->channel !== 'mail' || ! $error instanceof Throwable) {
                return;
            }

            FailureLog::record('notify', 'mail_failed', [
                'recipient' => $event->notifiable instanceof User ? $event->notifiable->email : null,
                'mail_kind' => match (true) {
                    $event->notification instanceof InvitationNotification => 'invitation',
                    $event->notification instanceof ResetPassword => 'password_reset',
                    default => 'notice',
                },
                'reason' => FailureLog::reason($error),
            ]);
        });

        Event::listen(JobProcessing::class, function (JobProcessing $event): void {
            if ($event->connectionName === 'sync' || ! $this->app->resolved('mail.manager')) {
                return;
            }

            SystemSetting::forget();
            MailServer::apply();
            Mail::forgetMailers();
        });
    }

    /**
     * Thông báo vừa vào chuông thì đưa tiếp ra email / Telegram / Slack nếu người nhận đã bật. Một chỗ cho mọi loại
     * thông báo, chạy trong hàng đợi sau khi giao dịch ghi xong.
     */
    protected function configureNotifications(): void
    {
        Event::listen(NotificationSent::class, function (NotificationSent $event): void {
            if ($event->channel !== 'database' || ! $event->notifiable instanceof User || ! $event->response instanceof DatabaseNotification) {
                return;
            }

            if (Channels::targets($event->notifiable, (string) ($event->response->data['kind'] ?? '')) !== []) {
                DeliverNotice::dispatch($event->response->id)->afterCommit();
            }
        });
    }

    /** Token của REST API / MCP: model riêng gắn với project; bị thu hồi hoặc chủ bị khoá thì hết tác dụng. */
    protected function configureApi(): void
    {
        Sanctum::usePersonalAccessTokenModel(ApiToken::class);
        Sanctum::authenticateAccessTokensUsing(fn (ApiToken $token, bool $valid): bool => $valid
            && $token->revoked_at === null
            && $token->tokenable instanceof User
            && ! $token->tokenable->isDisabled());

        // theo token và theo dự án; vượt thì trả 429 kèm Retry-After
        $token = fn (Request $request): string => (string) ($request->user()?->currentAccessToken()->id ?? $request->ip());
        // tải evidence từng khúc: cả nhóm test có thể chung một IP
        // trình cài đặt: bộ đếm riêng, không dùng chung với lần mở trang hay đổi ngôn ngữ
        RateLimiter::for('install', fn (Request $request) => Limit::perMinute(10)->by('install:'.$request->ip()));
        RateLimiter::for('uploads', fn (Request $request) => Limit::perMinute(1200)->by('upload:'.$request->ip()));
        RateLimiter::for('api-read', fn (Request $request) => Limit::perMinute(config('ingest.api.read_per_minute'))->by('read:'.$token($request)));
        RateLimiter::for('api-write', fn (Request $request) => [
            Limit::perMinute(config('ingest.api.write_per_minute'))->by('write:'.$token($request)),
            Limit::perMinute(config('ingest.api.project_write_per_minute'))->by('write-project:'.($request->user()?->currentAccessToken()->project_id ?? $request->ip())),
        ]);
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
