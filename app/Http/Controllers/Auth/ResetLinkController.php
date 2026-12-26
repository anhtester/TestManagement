<?php

namespace App\Http\Controllers\Auth;

use App\Auth\Recaptcha;
use Illuminate\Contracts\Support\Responsable;
use Laravel\Fortify\Http\Controllers\PasswordResetLinkController;
use Laravel\Fortify\Http\Requests\SendPasswordResetLinkRequest;

/** Gửi link đặt lại mật khẩu của Fortify, thêm bước reCAPTCHA. Email sai dạng thì báo trước, không tốn lần tick. */
class ResetLinkController extends PasswordResetLinkController
{
    public function store(SendPasswordResetLinkRequest $request): Responsable
    {
        Recaptcha::check($request);

        return parent::store($request);
    }
}
