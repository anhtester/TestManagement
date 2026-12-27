<?php

namespace App\Providers;

use App\Auth\GitLabLogin;
use App\Auth\MicrosoftLogin;
use App\Models\ApiToken;
use App\Models\SystemSetting;
use App\Models\User;
use App\Notifications\InvitationNotification;
use App\Notify\Channels;
use App\Notify\DeliverNotice;
use App\Notify\MailLook;
use App\Notify\MailServer;
use App\Settings\GeneralSettings;
use App\Support\Database\MergedBlueprint;
use App\Support\FailureLog;
use App\Support\ItemKey;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Markdown;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Events\NotificationFailed;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Sanctum\Sanctum;
use Laravel\Socialite\Contracts\Factory as SocialiteFactory;
use Laravel\Socialite\SocialiteManager;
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
        $this->app->bind(Blueprint::class, MergedBlueprint::class);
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
        $this->configureGeneralSettings();
        $this->callAfterResolving(SocialiteFactory::class, function (SocialiteManager $socialite): void {
            $socialite->extend('gitlab', function () use ($socialite) {
                $login = $socialite->buildProvider(GitLabLogin::class, (array) config('services.gitlab'));

                return $login instanceof GitLabLogin ? $login->setHost(config('services.gitlab.host')) : $login;
            });
            $socialite->extend('microsoft', function () use ($socialite) {
                $login = $socialite->buildProvider(MicrosoftLogin::class, (array) config('services.microsoft'));

                return $login instanceof MicrosoftLogin ? $login->setTenant((string) config('services.microsoft.tenant')) : $login;
            });
        });
    }

    /** Lệnh chạy nền và worker cũng theo Cài đặt chung của Admin; chưa có cơ sở dữ liệu thì dùng .env */
    protected function configureGeneralSettings(): void
    {
        Event::listen(CommandStarting::class, function (CommandStarting $event): void {
            if (preg_match('/^(tm|schedule|queue|automation|issues|chat|repo|jobs|telegram|trash):/', (string) $event->command) === 1) {
                rescue(fn () => GeneralSettings::apply(), report: false);
            }
        });
        Event::listen(JobProcessing::class, function (JobProcessing $event): void {
            if ($event->connectionName !== 'sync') {
                SystemSetting::forget();
                GeneralSettings::apply();
            }
        });
    }

    /** Worker chạy lâu (VPS) giữ mailer cũ: trước mỗi job đọc lại cấu hình Admin vừa đổi */
    protected function configureMail(): void
    {
        // tên ticket, tên dự án do người dùng gõ không được thành link, ảnh trong thư
        Markdown::withSecuredEncoding();
        // màu theo người nhận, logo nhúng thẳng vào thư: một chỗ cho mọi loại email
        Event::listen(NotificationSending::class, function (NotificationSending $event): void {
            if ($event->channel === 'mail') {
                MailLook::for($event->notifiable);
            }
        });
        Event::listen(MessageSending::class, fn (MessageSending $event) => MailLook::embed($event->message));

        // mọi email gửi hỏng (thử, thông báo, lời mời, đặt lại mật khẩu) đều vào Nhật ký hoạt động
        Event::listen(NotificationFailed::class, function (NotificationFailed $event): void {
            $error = $event->data['exception'] ?? null;

            if ($event->channel !== 'mail' || ! $error instanceof Throwable) {
                return;
            }

            FailureLog::record('notify', 'mail_failed', [
                'recipient' => match (true) {
                    $event->notifiable instanceof User => $event->notifiable->email,
                    $event->notifiable instanceof AnonymousNotifiable => $event->notifiable->routeNotificationFor('mail'),
                    default => null,
                },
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
