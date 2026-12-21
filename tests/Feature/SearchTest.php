<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\User;
use App\Services\MembershipService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Ctrl+K: chỉ thấy thứ mình được xem; mã gõ đúng đứng đầu, dự án đang mở đứng trước. */
class SearchTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private function seedProject(string $code): Project
    {
        $project = $this->project($code);
        $module = $project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập']);
        $base = ['project_id' => $project->id, 'module_id' => $module->id];

        foreach (range(1, 8) as $n) {
            $project->requirements()->create([...$base, 'req_id' => sprintf('REQ-LOGIN-%02d', $n), 'title' => "Đăng nhập {$n}"]);
        }

        $project->testCases()->create([...$base, 'tc_id' => "{$code}_LOGIN_TC_001", 'platform' => 'web', 'scenario' => 'Đăng nhập đúng']);
        $project->notes()->create([...$base, 'kind' => 'ambiguity', 'code' => 'AMB-LOGIN-01', 'title' => 'Đăng nhập sai mấy lần?']);

        return $project;
    }

    public function test_finds_across_projects_the_user_can_see()
    {
        $crm = $this->seedProject('CRM');
        $this->seedProject('BK');
        $this->seedProject('HID');
        $user = $this->member($crm, ['qa']);
        app(MembershipService::class)->setRoles(Project::where('code', 'BK')->sole(), $user, ['qa'], null);
        $this->actingAs($user);

        $data = $this->getJson('/search?q=dang nhap&project=CRM')->assertOk()->json('data');
        $this->assertSame([6, true], [count($data['requirement']['items']), $data['requirement']['more']]);
        $this->assertSame(['CRM'], array_values(array_unique(array_column($data['requirement']['items'], 'project'))));
        $this->assertSame(['CRM_LOGIN_TC_001', 'BK_LOGIN_TC_001'], array_column($data['test_case']['items'], 'key'));
        $this->assertSame('/projects/CRM/requirements/ambiguities?open=AMB-LOGIN-01', $data['ambiguity']['items'][0]['url']);

        $data = $this->getJson('/search?q=bk_login_tc_001&project=CRM')->json('data');
        $this->assertSame(['test_case'], array_keys($data));
        $this->assertSame('/projects/BK/test-cases?open=BK_LOGIN_TC_001', $data['test_case']['items'][0]['url']);
        $this->assertSame([], $this->getJson('/search?q=HID')->json('data'));
        $this->assertSame(['BK'], array_column($this->getJson('/search?q=project bk')->json('data.project.items'), 'key'));
        $this->getJson('/search?q=a')->assertStatus(422);
        $this->assertSame([], $this->getJson('/search?q=%25%25')->assertOk()->json('data'));
    }

    public function test_guest_and_outsider()
    {
        $this->seedProject('CRM');
        $this->getJson('/search?q=dang nhap')->assertUnauthorized();
        $this->actingAs(User::factory()->create())->getJson('/search?q=dang nhap')->assertOk()->assertExactJson(['data' => []]);
    }
}
