<?php

namespace App\Providers;

use App\Models\AutomationRun;
use App\Models\ChangeRequest;
use App\Models\Checklist;
use App\Models\Milestone;
use App\Models\ModuleNote;
use App\Models\ProjectDocument;
use App\Models\Requirement;
use App\Models\TestCase;
use App\Models\TestRun;
use App\Models\TestSuite;
use App\Models\WorkItem;
use App\Policies\TrashPolicy;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Events\PasswordUpdatedViaController;
use Laravel\Fortify\Events\RecoveryCodeReplaced;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;

/**
 * Audit log cho đăng nhập và bảo mật tài khoản (rule bao-mat: audit log không sửa được),
 * và Admin hệ thống vượt mọi kiểm tra quyền.
 */
class AuditServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Admin: cao nhất toàn hệ thống (docs/PLAN.md mục 9.1)
        Gate::before(fn ($user) => $user?->is_admin ? true : null);

        // phục hồi thùng rác dùng chung một policy cho requirement, test case, ticket
        foreach ([Requirement::class, TestCase::class, WorkItem::class, ModuleNote::class, ProjectDocument::class, TestRun::class, AutomationRun::class, Milestone::class, TestSuite::class, Checklist::class, ChangeRequest::class] as $model) {
            Gate::policy($model, TrashPolicy::class);
        }

        $log = function (string $event, $user = null, array $props = []): void {
            $entry = activity('auth')->event($event)->withProperties($props);

            // đăng nhập sai với email không tồn tại: không có tài khoản làm đối tượng
            if ($user !== null) {
                $entry->causedBy($user)->performedOn($user);
            }

            $entry->log($event);
        };

        // vào bằng Google / GitHub thì ghi kèm nhà cung cấp (App\Http\Controllers\Auth\SsoController)
        Event::listen(Login::class, fn (Login $e) => $log('login', $e->user, ['remember' => $e->remember] + array_filter(['via' => request()->attributes->get('login_via')])));
        Event::listen(Logout::class, fn (Logout $e) => $log('logout', $e->user));
        // đăng nhập sai: chỉ ghi email đã nhập, không bao giờ ghi mật khẩu
        Event::listen(Failed::class, fn (Failed $e) => $log('login_failed', $e->user, ['email' => mb_substr((string) ($e->credentials['email'] ?? ''), 0, 255)]));
        Event::listen(Registered::class, fn (Registered $e) => $log('registered', $e->user));
        Event::listen(Verified::class, fn (Verified $e) => $log('email_verified', $e->user));
        Event::listen(PasswordReset::class, fn (PasswordReset $e) => $log('password_reset', $e->user));
        Event::listen(TwoFactorAuthenticationConfirmed::class, fn ($e) => $log('two_factor_enabled', $e->user));
        Event::listen(TwoFactorAuthenticationDisabled::class, fn ($e) => $log('two_factor_disabled', $e->user));
        Event::listen(RecoveryCodesGenerated::class, fn ($e) => $log('recovery_codes_generated', $e->user));
        Event::listen(RecoveryCodeReplaced::class, fn ($e) => $log('recovery_code_used', $e->user));
        Event::listen(TwoFactorAuthenticationFailed::class, fn ($e) => $log('two_factor_failed', $e->user));
        Event::listen(PasswordUpdatedViaController::class, fn ($e) => $log('password_changed', $e->user));
    }
}
