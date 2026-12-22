<?php

namespace Tests\Feature\Projects;

use App\Models\ModuleNote;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Tạo, sửa, xoá requirement, AMB, RISK trên web (người dùng yêu cầu 22-12-2026). */
class RequirementEditTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private Project $project;

    private User $ba;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = $this->project();
        $this->ba = $this->member($this->project, ['ba']);
        $this->project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập', 'folder' => 'login']);
    }

    public function test_requirement_create_edit_and_trash()
    {
        $this->actingAs($this->ba)->post('/projects/CRM/assets/requirement', [
            'module' => 'LOGIN', 'title' => 'Đăng nhập bằng email', 'acceptance_criteria' => "Đúng mật khẩu thì vào\nSai thì báo lỗi",
            'status' => 'active', 'platforms' => ['web', 'mobile'],
        ])->assertSessionHasNoErrors()->assertRedirect('/projects/CRM/requirements?module=LOGIN&open=REQ-LOGIN-01');

        $req = Requirement::sole();
        $this->assertSame(['Đúng mật khẩu thì vào<br>Sai thì báo lỗi', ['mobile', 'web'], 1], [$req->acceptance_criteria, $req->platforms, $req->version]);

        $this->actingAs($this->ba)->patch('/projects/CRM/assets/requirement/REQ-LOGIN-01', [
            'title' => 'Đăng nhập bằng email', 'acceptance_criteria' => '', 'status' => 'changed', 'status_note' => '22-12-2026', 'platforms' => ['web'],
        ])->assertSessionHasNoErrors();
        $this->assertSame(['changed', ['web'], null, 2], [$req->refresh()->status->value, $req->platforms, $req->acceptance_criteria, $req->version]);

        $this->actingAs($this->ba)->post('/projects/CRM/assets/requirement', ['module' => 'LOGIN', 'title' => '', 'status' => 'active'])->assertSessionHasErrors('title');
        $this->actingAs($this->ba)->delete('/projects/CRM/assets/requirement/REQ-LOGIN-01')->assertSessionHasNoErrors();
        $this->assertSame([0, 1], [Requirement::count(), Requirement::onlyTrashed()->count()]);
        $this->actingAs($this->ba)->post('/projects/CRM/assets/requirement', ['module' => 'LOGIN', 'title' => 'Mới', 'status' => 'active'])
            ->assertRedirect('/projects/CRM/requirements?module=LOGIN&open=REQ-LOGIN-02');
    }

    public function test_ambiguity_and_risk_get_their_own_numbers()
    {
        $this->actingAs($this->ba)->post('/projects/CRM/assets/ambiguity', [
            'module' => 'LOGIN', 'question' => 'Khoá tài khoản sau mấy lần sai?', 'level' => 'high', 'status' => 'open',
        ])->assertSessionHasNoErrors()->assertRedirect('/projects/CRM/requirements/ambiguities?module=LOGIN&open=AMB-LOGIN-01');
        $this->actingAs($this->ba)->post('/projects/CRM/assets/risk', ['module' => 'LOGIN', 'title' => 'Dữ liệu dùng chung', 'mitigation' => 'Tạo tài khoản riêng'])
            ->assertSessionHasNoErrors()->assertRedirect('/projects/CRM/requirements/risks?module=LOGIN&open=RISK-LOGIN-01');

        $this->actingAs($this->ba)->patch('/projects/CRM/assets/ambiguity/AMB-LOGIN-01', [
            'question' => 'Khoá tài khoản sau mấy lần sai?', 'status' => 'answered', 'conclusion' => '5 lần', 'level' => 'high',
        ])->assertSessionHasNoErrors();
        $amb = ModuleNote::query()->where('code', 'AMB-LOGIN-01')->sole();
        $this->assertSame(['answered', '5 lần', 2], [$amb->status?->value, $amb->conclusion, $amb->version]);

        $this->actingAs($this->ba)->delete('/projects/CRM/assets/risk/RISK-LOGIN-01')->assertSessionHasNoErrors();
        $this->assertSame(1, ModuleNote::count());
        $this->actingAs($this->ba)->patch('/projects/CRM/assets/risk/RISK-LOGIN-01', ['title' => 'x'])->assertNotFound();
    }

    public function test_people_without_permission_cannot_change_requirements()
    {
        $dev = $this->member($this->project, ['developer']);
        $this->actingAs($dev)->post('/projects/CRM/assets/requirement', ['module' => 'LOGIN', 'title' => 'x', 'status' => 'active'])->assertForbidden();
        $this->actingAs($dev)->post('/projects/CRM/assets/test_case', [])->assertNotFound();
    }
}
