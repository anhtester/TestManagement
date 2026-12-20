<?php

namespace Database\Seeders;

use App\Enums\ProjectRole;
use App\Models\Project;
use App\Models\User;
use App\Services\MembershipService;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Tài khoản test dùng ở máy local. Mật khẩu chung yếu có chủ ý, chỉ để thử:
     * không bao giờ seed ở production.
     */
    public const TEST_PASSWORD = '123456';

    /** email, tên, Admin hệ thống?, vai trò trong project mẫu CRM */
    public const TEST_USERS = [
        ['email' => 'admin@example.com', 'name' => 'Admin', 'admin' => true, 'roles' => []],
        ['email' => 'pm@example.com', 'name' => 'PM', 'admin' => false, 'roles' => [ProjectRole::ProjectManager]],
        ['email' => 'qa@example.com', 'name' => 'QA', 'admin' => false, 'roles' => [ProjectRole::Qa]],
    ];

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->warn('Bỏ qua tài khoản test: đang ở môi trường production.');

            return;
        }

        $project = Project::query()->firstOrCreate(['code' => 'CRM'], [
            'name' => 'Perfex CRM',
            'description' => 'Project mẫu ứng với các module LOGIN, CUSTOMERS, PROJECTS của repo skills.',
        ]);
        $project->modules()->firstOrCreate(['prefix' => 'LOGIN'], ['name' => 'Đăng nhập', 'folder' => 'login']);

        $members = app(MembershipService::class);

        foreach (self::TEST_USERS as $data) {
            $user = User::firstOrNew(['email' => $data['email']]);
            $user->forceFill([
                'name' => $data['name'],
                'password' => self::TEST_PASSWORD,
                'email_verified_at' => now(),
                'is_admin' => $data['admin'],
            ])->save();

            if ($data['roles'] !== []) {
                $members->setRoles($project, $user, array_map(fn ($r) => $r->value, $data['roles']), null);
            }
        }
    }
}
