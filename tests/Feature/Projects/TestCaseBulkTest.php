<?php

namespace Tests\Feature\Projects;

use App\Ingest\AssetEditor;
use App\Models\Project;
use App\Models\TestCase as TestCaseModel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Sửa hàng loạt test case (đợt 4): một lô, hoàn tác được cả lô */
class TestCaseBulkTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private Project $project;

    private User $qa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = $this->project();
        $this->qa = $this->member($this->project, ['qa']);
        $module = $this->project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập']);

        // tạo qua cổng ghi như trên web: có phiên bản đầu để hoàn tác về
        foreach (['001', '002', '003'] as $n) {
            app(AssetEditor::class)->create($this->project, $this->qa, $module, 'test_case', ['platform' => 'web', 'scenario' => "Kịch bản {$n}", 'priority' => 'low', 'tags' => ['@Smoke']]);
        }
    }

    /** @param  array<string, mixed>  $data */
    private function bulk(array $data, ?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? $this->qa)->post('/projects/CRM/test-cases/bulk', $data);
    }

    private function case(string $n): TestCaseModel
    {
        return TestCaseModel::withTrashed()->where('tc_id', "CRM_LOGIN_TC_{$n}")->sole();
    }

    public function test_priority_and_tags_change_in_one_batch_that_undoes_as_a_whole()
    {
        $keys = ['CRM_LOGIN_TC_001', 'CRM_LOGIN_TC_002'];
        $response = $this->bulk(['keys' => $keys, 'action' => 'priority', 'value' => 'high'])->assertSessionHasNoErrors();
        $undo = session('inertia.flash_data.toast.undo.url');
        $this->assertMatchesRegularExpression('#^/projects/CRM/imports/[^/]+/revert$#', (string) $undo);
        $this->assertSame(['high', 'high', 'low'], [$this->case('001')->priority->value, $this->case('002')->priority->value, $this->case('003')->priority->value]);
        $this->assertSame(2, $this->case('001')->version);

        // hoàn tác cả lô
        $this->post((string) $undo)->assertRedirect();
        $this->assertSame(['low', 'low'], [$this->case('001')->priority->value, $this->case('002')->priority->value]);

        $this->bulk(['keys' => $keys, 'action' => 'add_tag', 'value' => '@Regression'])->assertSessionHasNoErrors();
        $this->assertSame(['@Smoke', '@Regression'], $this->case('002')->tags);
        $this->bulk(['keys' => $keys, 'action' => 'remove_tag', 'value' => '@Smoke']);
        $this->assertSame(['@Regression'], $this->case('001')->tags);
        $this->assertSame(['@Smoke'], $this->case('003')->tags);

        // tag sai dạng: câu lỗi nói rõ dạng đúng
        $this->bulk(['keys' => $keys, 'action' => 'add_tag', 'value' => 'Regression'])->assertSessionHasErrors(['tags.0' => 'Mỗi tag phải bắt đầu bằng `@`, sau đó chỉ gồm chữ, số, `_` và `-`, không có khoảng trắng. VD `@Smoke`.']);
    }

    public function test_deprecate_review_and_trash_follow_permissions()
    {
        $this->bulk(['keys' => ['CRM_LOGIN_TC_001', 'CRM_LOGIN_TC_002'], 'action' => 'deprecate'])->assertSessionHasNoErrors();
        $this->assertTrue($this->case('001')->is_deprecated);
        $this->bulk(['keys' => ['CRM_LOGIN_TC_001'], 'action' => 'restore']);
        $this->assertSame([false, true], [$this->case('001')->is_deprecated, $this->case('002')->is_deprecated]);

        $pm = $this->member($this->project, ['project_manager']);
        $this->bulk(['keys' => ['CRM_LOGIN_TC_001', 'CRM_LOGIN_TC_003'], 'action' => 'review', 'value' => 'approved'], $pm)->assertSessionHasNoErrors();
        $this->assertSame('approved', $this->case('003')->review_status->value);

        $this->bulk(['keys' => ['CRM_LOGIN_TC_002', 'CRM_LOGIN_TC_003'], 'action' => 'delete'], $pm)->assertSessionHasNoErrors();
        $this->assertTrue($this->case('002')->trashed());
        $this->post((string) session('inertia.flash_data.toast.undo.url'))->assertRedirect();
        $this->assertFalse($this->case('002')->trashed());

        // Developer không sửa test case được
        $this->bulk(['keys' => ['CRM_LOGIN_TC_001'], 'action' => 'priority', 'value' => 'high'], $this->member($this->project, ['developer']))->assertForbidden();
        $this->bulk(['keys' => [], 'action' => 'priority', 'value' => 'high'])->assertSessionHasErrors('keys');
    }
}
