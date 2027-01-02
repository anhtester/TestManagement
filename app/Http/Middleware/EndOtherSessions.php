<?php

namespace App\Http\Middleware;

use Illuminate\Contracts\Auth\Guard;
use Illuminate\Session\Middleware\AuthenticateSession;

/** Đổi hay đặt lại mật khẩu thì mọi thiết bị khác phải đăng nhập lại, kể cả thiết bị đã tích Ghi nhớ đăng nhập. Chỉ xét phiên web, không đụng token API. */
class EndOtherSessions extends AuthenticateSession
{
    protected function guard(): Guard
    {
        return $this->auth->guard('web');
    }
}
