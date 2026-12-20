<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Không có đăng ký công khai: chỉ Admin tạo tài khoản và gửi email mời (docs/PLAN.md mục 9.1). */
class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_does_not_exist()
    {
        $this->get('/register')->assertNotFound();
    }

    public function test_nobody_can_register_themselves()
    {
        $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertNotFound();

        $this->assertGuest();
        $this->assertFalse(User::query()->where('email', 'test@example.com')->exists());
    }
}
