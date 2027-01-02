<?php

namespace App\Http\Controllers\Settings;

use App\Enums\ProjectRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Ingest\PushService;
use App\Models\IngestBatch;
use App\Models\Project;
use App\Models\Runner;
use App\Models\User;
use App\Runners\RunnerService;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Throwable;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/profile', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
            'twoFactorEnabled' => $request->user()->hasEnabledTwoFactorAuthentication(),
            'avatarMaxKb' => (int) config('uploads.avatar_max_kb'),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user()->fill($request->validated());
        $newEmail = $user->isDirty('email');

        // Admin tự chịu trách nhiệm với email của mình: bắt xác minh lại mà máy chủ chưa gửi được mail là khoá luôn người duy nhất
        // sửa được máy chủ mail
        if (! $newEmail || $user->is_admin) {
            $user->save();
        } else {
            $this->changeEmail($user);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('profile.edit');
    }

    /**
     * Email mới phải xác minh mới vào được hệ thống, nên chỉ đổi khi thư xác minh gửi đi được: không gửi được mà vẫn đổi là tự
     * khoá mình ở ngoài.
     */
    private function changeEmail(User $user): void
    {
        try {
            throw_if(config('mail.default') === 'log', new RuntimeException('Chưa cấu hình máy chủ gửi mail.'));
            DB::transaction(function () use ($user): void {
                $user->forceFill(['email_verified_at' => null])->save();
                $user->notify(new VerifyEmail);
            });
        } catch (Throwable $e) {
            report($e);

            throw ValidationException::withMessages(['email' => __('settings.profile.email_needs_mail')]);
        }
    }

    /**
     * Delete the user's profile.
     */
    public function destroy(ProfileDeleteRequest $request, RunnerService $runners, PushService $push): RedirectResponse
    {
        $user = $request->user();
        $problem = $this->lastKeeper($user);

        if ($problem !== null) {
            throw ValidationException::withMessages(['account' => __(...$problem)]);
        }

        Auth::logout();

        // gỡ runner trước: máy của người đã rời đi không nhận việc nữa, job đang dở báo hỏng cho người giao, lịch sử job còn nguyên
        DB::transaction(function () use ($user, $runners, $push): void {
            Runner::query()->where('user_id', $user->id)->whereNull('revoked_at')->get()->each(fn (Runner $r) => $runners->revoke($r, $user));
            // lô chờ duyệt ghi dưới tên người gửi: không còn người thì không duyệt được nữa
            IngestBatch::query()->where('user_id', $user->id)->where('status', 'pending_review')->get()->each(fn (IngestBatch $b) => $push->reject($b, $user));
            $user->delete();
        });

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }

    /**
     * Admin cuối cùng, hoặc Project Manager duy nhất của một dự án, thì không tự xoá được: không còn ai cấp lại quyền.
     *
     * @return array{0: string, 1: array<string, string>}|null khoá ngôn ngữ của lý do
     */
    private function lastKeeper(User $user): ?array
    {
        if ($user->is_admin && User::activeAdmins()->whereKeyNot($user->id)->doesntExist()) {
            return ['settings.delete.last_admin', []];
        }

        $managers = fn (Project $project) => $project->members()->where('roles.name', ProjectRole::ProjectManager->value);
        // người bị khoá, người chưa nhận lời mời không quản lý được gì: không tính là còn người
        $alone = Project::query()->orderBy('code')->get()
            ->filter(fn (Project $p) => $managers($p)->where('users.id', $user->id)->exists() && $managers($p)->where('users.id', '!=', $user->id)->whereNull('users.disabled_at')
                ->where(fn ($q) => $q->whereNull('users.invited_at')->orWhereNotNull('users.invitation_accepted_at'))->doesntExist());

        return $alone->isEmpty() ? null : ['settings.delete.last_manager', ['projects' => $alone->pluck('code')->implode(', ')]];
    }
}
