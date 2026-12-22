<?php

namespace Tests\Feature\Projects;

use App\Ingest\IdAllocator;
use App\Models\Module;
use App\Models\ModuleNote;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\TestCase as TestCaseModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Mã mới khi tạo tay: không lấp số trống, tính cả mục đã xoá, dạng theo mã đang có của module. */
class IdAllocatorTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private Project $project;

    private Module $module;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = $this->project();
        $this->module = $this->project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập']);
    }

    private function test_case(string $id, string $platform = 'web'): TestCaseModel
    {
        return TestCaseModel::create(['project_id' => $this->project->id, 'module_id' => $this->module->id, 'tc_id' => $id, 'platform' => $platform, 'scenario' => $id]);
    }

    private function requirement(string $id): Requirement
    {
        return Requirement::create(['project_id' => $this->project->id, 'module_id' => $this->module->id, 'req_id' => $id, 'title' => $id, 'status' => 'active']);
    }

    public function test_empty_module_starts_at_one_in_the_project_style()
    {
        $this->assertSame([
            'requirement' => 'REQ-LOGIN-01', 'test_case' => 'CRM_LOGIN_TC_001', 'ambiguity' => 'AMB-LOGIN-01', 'risk' => 'RISK-LOGIN-01',
        ], IdAllocator::all($this->module));

        $this->project->update(['namespace' => '_crm']);
        $this->assertSame('REQ-CRM-LOGIN-01', IdAllocator::next($this->module->fresh(), 'requirement'));
    }

    public function test_numbers_never_come_back_and_are_shared_by_platforms()
    {
        $this->testCase('CRM_LOGIN_TC_001');
        $this->testCase('CRM_LOGIN_TC_007', 'mobile');
        $this->testCase('CRM_LOGIN_TC_009', 'api')->moveToTrash(null);
        $this->assertSame('CRM_LOGIN_TC_010', IdAllocator::next($this->module, 'test_case'));

        $this->requirement('REQ-LOGIN-01');
        $this->requirement('REQ-LOGIN-12')->delete();
        $this->assertSame('REQ-LOGIN-13', IdAllocator::next($this->module, 'requirement'));

        ModuleNote::create(['project_id' => $this->project->id, 'module_id' => $this->module->id, 'kind' => 'risk', 'code' => 'RISK-LOGIN-03']);
        $this->assertSame(['AMB-LOGIN-01', 'RISK-LOGIN-04'], [IdAllocator::next($this->module, 'ambiguity'), IdAllocator::next($this->module, 'risk')]);
    }

    public function test_keeps_the_style_and_width_of_existing_ids()
    {
        $this->requirement('REQ-LOGIN-05');
        $this->requirement('REQ-CRM-LOGIN-06');
        $this->assertSame('REQ-CRM-LOGIN-07', IdAllocator::next($this->module, 'requirement'));

        $this->testCase('CRM_LOGIN_TC_0999');
        $this->assertSame('CRM_LOGIN_TC_1000', IdAllocator::next($this->module, 'test_case'));
    }
}
