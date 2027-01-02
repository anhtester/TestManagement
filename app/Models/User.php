<?php

namespace App\Models;

use App\Enums\ProjectRole;
use App\Support\SecureUpload;
use Carbon\CarbonInterface;
use Database\Factories\UserFactory;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Attributes\Appends;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;
use Spatie\Permission\PermissionRegistrar;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property string|null $job_title
 * @property string|null $department
 * @property string|null $bio
 * @property string|null $avatar_path
 * @property-read string|null $avatar
 * @property bool $is_admin
 * @property bool $can_view_all xem mọi dự án, không ghi được gì ngoài dự án mình tham gia
 * @property CarbonInterface|null $disabled_at
 * @property CarbonInterface|null $invited_at
 * @property CarbonInterface|null $invitation_accepted_at
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property array<string, string>|null $preferences
 * @property list<string>|null $muted_notifications loại thông báo đã tắt
 * @property array{seen?: array<string, string>}|null $onboarding tour đã xem
 * @property array<string, array{on?: bool, kinds?: list<string>}>|null $channel_prefs kênh nhận thông báo ngoài app
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password', 'phone', 'job_title', 'department', 'bio'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token', 'avatar_path'])]
#[Appends(['avatar'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** Loại thông báo trong app. Thêm loại mới thì thêm chữ settings.notifications.* */
    public const NOTIFICATION_KINDS = ['assigned', 'mentioned', 'commented', 'status', 'retested', 'run_assigned', 'job_finished', 'note_assigned', 'batch_waiting', 'automation_failed', 'chat_finished', 'token_expiring'];

    /**
     * @use HasApiTokens<ApiToken>
     * @use HasFactory<UserFactory>
     */
    use HasApiTokens, HasFactory, HasRoles, LogsActivity, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Ảnh đại diện lưu ngoài webroot (disk "local"), phục vụ qua URL ký có hạn (rule bao-mat).
     * Hạn đặt tới cuối ngày mai để URL giữ nguyên trong ngày, trình duyệt cache được.
     *
     * @return Attribute<string|null, never>
     */
    protected function avatar(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->avatar_path
            ? SecureUpload::url($this->avatar_path, now()->addDay()->endOfDay())
            : null);
    }

    /**
     * Khoá 2 lớp mã hoá bằng APP_KEY khác (khôi phục bản sao lưu của máy chủ khác) thì không kiểm mã được: báo rõ ở màn nhập mã
     * thay vì lỗi 500. Không bao giờ cho qua bước này.
     *
     * @return Attribute<string|null, never>
     */
    protected function twoFactorSecret(): Attribute
    {
        return Attribute::get(fn (?string $value): ?string => $value !== null && request()->routeIs('two-factor.login.store') ? self::readable($value, 'code') : $value);
    }

    /** @return list<string> */
    public function recoveryCodes(): array
    {
        $codes = $this->two_factor_recovery_codes;

        return $codes === null ? [] : array_values(array_map(strval(...), (array) json_decode((string) Crypt::decrypt(self::readable($codes, 'recovery_code')), true)));
    }

    private static function readable(string $encrypted, string $field): string
    {
        try {
            Crypt::decrypt($encrypted);
        } catch (DecryptException) {
            throw ValidationException::withMessages([$field => __('auth.two_factor_unreadable')]);
        }

        return $encrypted;
    }

    /** Nhật ký thay đổi tài khoản; không ghi mật khẩu, khoá 2FA, cài đặt giao diện. */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'email', 'phone', 'job_title', 'department', 'avatar_path', 'is_admin', 'can_view_all', 'disabled_at'])
            ->logOnlyDirty()->dontLogEmptyChanges()->useLogName('user');
    }

    /**
     * Có quyền $permission trong project không. Thứ tự (docs/PLAN.md mục 9.1): Admin → được hết; người xem mọi dự án → được các quyền xem;
     * quyền bị PM tắt riêng → không; quyền được bật riêng → được; còn lại theo vai trò.
     */
    public function canInProject(Project|int $project, string $permission): bool
    {
        if ($this->is_admin) {
            return true;
        }

        if ($this->disabled_at !== null) {
            return false;
        }

        if ($this->can_view_all && in_array($permission, ProjectRole::VIEW, true)) {
            return true;
        }

        $projectId = $project instanceof Project ? $project->id : $project;

        if (! in_array($permission, ProjectRole::VIEW, true)
            && DB::table('member_permission_denials')
                ->where(['project_id' => $projectId, 'user_id' => $this->id, 'permission' => $permission])->exists()) {
            return false;
        }

        $registrar = app(PermissionRegistrar::class);
        $previous = $registrar->getPermissionsTeamId();
        $registrar->setPermissionsTeamId($projectId);
        $this->unsetRelation('roles')->unsetRelation('permissions');

        try {
            return $this->hasPermissionTo($permission);
        } catch (PermissionDoesNotExist) {
            return false;
        } finally {
            $registrar->setPermissionsTeamId($previous);
            $this->unsetRelation('roles')->unsetRelation('permissions');
        }
    }

    /** Mở được project: thành viên, hoặc người có quyền xem mọi dự án. Ghi thì phải là thành viên (isMemberOf). */
    public function canView(Project|int $project): bool
    {
        return $this->is_admin || $this->can_view_all || $this->isMemberOf($project);
    }

    public function isMemberOf(Project|int $project): bool
    {
        return $this->rolesInProject($project) !== [];
    }

    /**
     * Các vai trò trong project (một người có thể nhiều vai trò, quyền cộng dồn).
     *
     * @return list<string>
     */
    public function rolesInProject(Project|int $project): array
    {
        $projectId = $project instanceof Project ? $project->id : $project;

        return array_values(DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_type', self::class)
            ->where('model_has_roles.model_id', $this->id)
            ->where('model_has_roles.project_id', $projectId)
            ->orderBy('roles.name')->pluck('roles.name')
            ->map(fn ($name): string => (string) $name)->all());
    }

    /**
     * Project user được vào: Admin và người có quyền xem mọi dự án thấy tất cả.
     *
     * @return Builder<Project>
     */
    public function accessibleProjects(): Builder
    {
        if ($this->is_admin || $this->can_view_all) {
            return Project::query();
        }

        return Project::query()->whereIn('id', DB::table('model_has_roles')
            ->where('model_type', self::class)->where('model_id', $this->id)->select('project_id'));
    }

    /**
     * Admin đăng nhập được: không bị khoá, và đã nhận lời mời.
     *
     * @return Builder<User>
     */
    public static function activeAdmins(): Builder
    {
        return self::query()->where('is_admin', true)->whereNull('disabled_at')
            ->where(fn (Builder $q) => $q->whereNull('invited_at')->orWhereNotNull('invitation_accepted_at'));
    }

    /** Được mời mà chưa đặt mật khẩu: chưa vào được hệ thống */
    public function awaitsInvitation(): bool
    {
        return $this->invited_at !== null && $this->invitation_accepted_at === null;
    }

    public function isDisabled(): bool
    {
        return $this->disabled_at !== null;
    }

    protected static function booted(): void
    {
        // Xoá tài khoản thì xoá luôn file ảnh đại diện
        static::deleted(function (User $user): void {
            SecureUpload::delete($user->avatar_path);
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'preferences' => 'array',
            'onboarding' => 'array',
            'muted_notifications' => 'array',
            'channel_prefs' => 'array',
            'is_admin' => 'boolean',
            'can_view_all' => 'boolean',
            'disabled_at' => 'datetime',
            'invited_at' => 'datetime',
            'invitation_accepted_at' => 'datetime',
        ];
    }

    /**
     * Nơi nhận thông báo ngoài app: chat Telegram, Slack webhook
     *
     * @return HasMany<UserChannel, $this>
     */
    public function channels(): HasMany
    {
        return $this->hasMany(UserChannel::class);
    }

    /**
     * Tài khoản Google / GitHub đã nối để đăng nhập
     *
     * @return HasMany<SocialAccount, $this>
     */
    public function socialAccounts(): HasMany
    {
        return $this->hasMany(SocialAccount::class);
    }

    /** Người này có nhận loại thông báo đó không (Cài đặt → Thông báo) */
    public function wantsNotification(string $kind): bool
    {
        return ! in_array($kind, $this->muted_notifications ?? [], true);
    }

    /** Nút Gửi lại ở trang xác minh email: mail hỏng thì không văng lỗi 500 */
    public function sendEmailVerificationNotification(): void
    {
        rescue(fn () => $this->notify(new VerifyEmail));
    }

    /** Mail hỏng thì không văng lỗi 500 (lỗi 500 cũng làm lộ email nào có tài khoản); lý do nằm trong Nhật ký hoạt động */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        rescue(fn () => $this->notify(new ResetPassword($token)));
    }
}
