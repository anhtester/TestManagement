<?php

namespace App\Http\Controllers;

use App\Concerns\PasswordValidationRules;
use App\Services\InvitationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/** Nhận lời mời: người được Admin tạo tài khoản tự đặt mật khẩu lần đầu qua link trong email. */
class InvitationController extends Controller
{
    use PasswordValidationRules;

    public function __construct(private InvitationService $invitations) {}

    public function show(string $token): Response
    {
        $invitation = $this->invitations->find($token);

        return Inertia::render('auth/accept-invitation', [
            'token' => $token,
            'valid' => $invitation?->isUsable() ?? false,
            'name' => $invitation?->isUsable() ? $invitation->user->name : null,
            'email' => $invitation?->isUsable() ? $invitation->user->email : null,
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    public function store(Request $request, string $token): RedirectResponse
    {
        $invitation = $this->invitations->find($token);
        abort_unless($invitation?->isUsable(), 410);

        $validated = $request->validate(['password' => $this->passwordRules()]);
        $user = $this->invitations->accept($invitation, $validated['password']);

        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        Inertia::flash('toast', ['type' => 'success', 'message' => __('invitation.accepted')]);

        return redirect()->route('dashboard');
    }
}
