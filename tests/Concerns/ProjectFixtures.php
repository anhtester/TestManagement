<?php

namespace Tests\Concerns;

use App\Models\Project;
use App\Models\User;
use App\Services\MembershipService;

/** Dựng nhanh project và thành viên cho test phân quyền. */
trait ProjectFixtures
{
    protected function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    protected function project(string $code = 'CRM'): Project
    {
        return Project::create(['code' => $code, 'name' => "Project {$code}"]);
    }

    /** @param  list<string>  $roles */
    protected function member(Project $project, array $roles): User
    {
        $user = User::factory()->create();
        app(MembershipService::class)->setRoles($project, $user, $roles, null);

        return $user;
    }
}
