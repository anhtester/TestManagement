<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Tài khoản test dùng ở máy local. Mật khẩu chung yếu có chủ ý, chỉ để thử:
     * không bao giờ seed ở production. Vai trò (Admin, Lead, Tester) gán khi làm phần phân quyền.
     */
    public const TEST_PASSWORD = '123456';

    public const TEST_USERS = [
        ['email' => 'admin@example.com', 'name' => 'Admin'],
        ['email' => 'pm@example.com', 'name' => 'PM'],
        ['email' => 'qa@example.com', 'name' => 'QA'],
    ];

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->warn('Bỏ qua tài khoản test: đang ở môi trường production.');

            return;
        }

        foreach (self::TEST_USERS as $user) {
            User::firstOrNew(['email' => $user['email']])
                ->forceFill([
                    'name' => $user['name'],
                    'password' => self::TEST_PASSWORD,
                    'email_verified_at' => now(),
                ])
                ->save();
        }
    }
}
