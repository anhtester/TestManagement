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

    public function test_duplicates_get_new_ids_in_one_batch_that_undoes_as_a_whole()
    {
        $this->case('002')->update(['tags' => ['@Smoke', '@Deprecated'], 'is_deprecated' => true, 'steps' => '1. Mở<br>2. Nhìn', 'extra' => ['Note' => 'riêng']]);
        $this->bulk(['keys' => ['CRM_LOGIN_TC_001', 'CRM_LOGIN_TC_002'], 'action' => 'duplicate'])->assertSessionHasNoErrors();
        $undo = (string) session('inertia.flash_data.toast.undo.url');

        $this->assertSame(5, TestCaseModel::count());
        $copy = $this->case('005');
        $this->assertSame(
            ['Bản sao: Kịch bản 002', '1. Mở<br>2. Nhìn', ['@Smoke'], false, ['Note' => 'riêng'], 'low', 'draft'],
            [$copy->scenario, $copy->steps, $copy->tags, $copy->is_deprecated, $copy->extra, $copy->priority->value, $copy->review_status->value],
        );
        $this->assertSame('Kịch bản 002', $this->case('002')->scenario);

        $this->post($undo)->assertRedirect();
        $this->assertSame(3, TestCaseModel::count());
        $this->bulk(['keys' => ['CRM_LOGIN_TC_001'], 'action' => 'duplicate'], $this->member($this->project, ['developer']))->assertForbidden();
    }

    public function test_the_list_says_whether_anyone_records_automation()
    {
        $this->actingAs($this->qa)->get('/projects/CRM/test-cases')->assertInertia(fn ($p) => $p->where('usesAutomation', false));
        $this->case('001')->update(['automation' => 'no']);
        $this->get('/projects/CRM/test-cases')->assertInertia(fn ($p) => $p->where('usesAutomation', true));
    }

    public function test_a_tag_can_change_its_letter_case()
    {
        $form = fn (array $tags) => ['platform' => 'web', 'scenario' => 'Kịch bản 001', 'tags' => $tags];
        $this->actingAs($this->qa)->patch('/projects/CRM/test-cases/CRM_LOGIN_TC_001', $form(['@smoke']))->assertSessionHasNoErrors();
        $this->assertSame(['@smoke'], $this->case('001')->tags);
        $this->patch('/projects/CRM/test-cases/CRM_LOGIN_TC_001', $form(['@Smoke']))->assertSessionHasNoErrors();
        $this->assertSame(['@Smoke'], $this->case('001')->tags);

        // gõ thường cũng là gỡ test case, giống nút Deprecated
        $this->patch('/projects/CRM/test-cases/CRM_LOGIN_TC_001', $form(['@deprecated']))->assertSessionHasNoErrors();
        $this->assertTrue($this->case('001')->is_deprecated);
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
