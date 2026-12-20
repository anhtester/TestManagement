<?php

namespace App\Policies;

use App\Models\User;

/** Quản lý tài khoản: chỉ Admin hệ thống (Gate::before); người khác không được gì. */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return false;
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, User $model): bool
    {
        return false;
    }
}
