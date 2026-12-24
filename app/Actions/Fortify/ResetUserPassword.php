<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

class ResetUserPassword implements ResetsUserPasswords
{
    use PasswordValidationRules;

    /**
     * Validate and reset the user's forgotten password.
     *
     * @param  array<string, string>  $input
     */
    public function reset(User $user, array $input): void
    {
        Validator::make($input, [
            'password' => $this->passwordRules(),
        ])->validate();

        $user->forceFill([
            'password' => $input['password'],
            // mở được link trong hộp thư là đúng người được mời: coi như đã nhận lời mời, không thì đặt xong vẫn không vào được
            ...($user->invited_at !== null && $user->invitation_accepted_at === null ? ['invitation_accepted_at' => now(), 'email_verified_at' => $user->email_verified_at ?? now()] : []),
        ])->save();
    }
}
