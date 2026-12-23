<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserInvitation;
use App\Notifications\InvitationNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Email mời đặt mật khẩu (docs/PLAN.md mục 9.1), dùng khi Admin không đặt sẵn mật khẩu: người được mời tự đặt mật khẩu,
 * mật khẩu không qua tay Admin. Link có hạn 48 giờ, dùng một lần, chỉ lưu bản băm; gửi lại thì link cũ hết hiệu lực.
 */
class InvitationService
{
    public function send(User $user, ?User $by): bool
    {
        $token = Str::random(64);

        $invitation = DB::transaction(function () use ($user, $by, $token) {
            UserInvitation::query()->where('user_id', $user->id)
                ->whereNull('accepted_at')->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            $user->forceFill(['invited_at' => now()])->saveQuietly();

            return UserInvitation::create([
                'user_id' => $user->id,
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addHours(UserInvitation::VALID_HOURS),
                'sent_by' => $by?->id,
            ]);
        });

        try {
            $user->notify((new InvitationNotification($token, $by))->locale($user->preferences['lang'] ?? config('app.locale')));
        } catch (Throwable $e) {
            // đã ghi nhật ký (mail_failed); tài khoản vẫn còn, Admin sửa máy chủ mail rồi bấm Gửi lại
            report($e);

            return false;
        }

        activity('user')->causedBy($by)->performedOn($user)->event('invited')
            ->withProperties(['email' => $user->email, 'expires_at' => $invitation->expires_at->toIso8601String()])
            ->log('invited');

        return true;
    }

    public function find(string $token): ?UserInvitation
    {
        return UserInvitation::query()->with('user')->where('token_hash', hash('sha256', $token))->first();
    }

    public function accept(UserInvitation $invitation, string $password): User
    {
        $user = User::query()->findOrFail($invitation->user_id);

        DB::transaction(function () use ($invitation, $user, $password): void {
            $invitation->forceFill(['accepted_at' => now()])->save();
            $user->forceFill([
                'password' => $password,
                'email_verified_at' => $user->email_verified_at ?? now(), // email nhận được thư mời là email thật
                'invitation_accepted_at' => now(),
            ])->save();
        });

        activity('user')->causedBy($user)->performedOn($user)->event('invitation_accepted')->log('invitation_accepted');

        return $user;
    }
}
