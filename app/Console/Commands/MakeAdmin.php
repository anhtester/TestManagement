<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Tạo Admin hệ thống đầu tiên khi cài trên server (không có trang đăng ký công khai, người dùng vào bằng lời mời),
 * hoặc nâng một tài khoản đã có lên Admin. Mật khẩu sinh ngẫu nhiên, in ra một lần; đăng nhập xong nên đổi ngay.
 */
class MakeAdmin extends Command
{
    protected $signature = 'tm:admin {email : Email đăng nhập} {name? : Tên hiển thị, mặc định là phần trước @ của email}';

    protected $description = 'Tạo Admin hệ thống đầu tiên, hoặc nâng một tài khoản lên Admin';

    public function handle(): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Email không hợp lệ, ví dụ: admin@congty.vn');

            return self::FAILURE;
        }

        $user = User::query()->where('email', $email)->first();

        if ($user !== null) {
            $user->forceFill(['is_admin' => true, 'can_view_all' => false])->save();
            $this->info("Đã nâng {$email} lên Admin hệ thống. Mật khẩu giữ nguyên.");

            return self::SUCCESS;
        }

        $password = Str::password(20);
        User::query()->forceCreate([
            'email' => $email, 'name' => (string) ($this->argument('name') ?? Str::before($email, '@')),
            'password' => $password, 'is_admin' => true, 'email_verified_at' => now(),
        ]);
        $this->info("Đã tạo Admin hệ thống {$email}.");
        $this->line("Mật khẩu tạm (chỉ hiện lần này): {$password}");
        $this->line('Đăng nhập rồi đổi mật khẩu ở Cài đặt → Bảo mật.');

        return self::SUCCESS;
    }
}
