<?php

namespace Tests\Feature\Projects;

use App\Models\IngestBatch;
use App\Models\Project;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\TestCase as TestCaseModel;
use App\Models\User;
use App\Models\WorkItem;
use App\Notifications\AddedToProjectNotification;
use App\Notifications\BatchWaitingNotification;
use App\Notifications\InvitationNotification;
use App\Services\RolePermissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Quyền, tài khoản, lời mời, lô chờ duyệt: lỗi tìm thấy khi rà lần hai ngày 03-01-2027 (docs/BUGS.md) đã sửa thì không quay lại */
class RightsReviewTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private Project $project;

    private User $pm;

    protected function setUp(): void
    {
        parent::setUp();
        SystemSetting::forget();
        $this->project = $this->project();
        $this->pm = $this->member($this->project, ['project_manager']);
        $module = $this->project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập', 'folder' => 'login']);

        foreach ([1, 2] as $n) {
            $case = new TestCaseModel(['project_id' => $this->project->id, 'module_id' => $module->id]);
            $case->applyVersioned(['tc_id' => "CRM_LOGIN_TC_00{$n}", 'platform' => 'web', 'scenario' => "Kịch bản {$n}"], 'upload');
        }
    }

    /** @param list<string> $permissions */
    private function custom(string $label, array $permissions): User
    {
        $roles = app(RolePermissionService::class);
        $role = $roles->create($label, null, null, $this->pm);
        $roles->update($role, $permissions, $this->pm);

        return $this->member($this->project, [$role->name]);
    }

    private function token(User $user): string
    {
        return (string) $this->actingAs($user)->postJson('/projects/CRM/tokens', ['name' => 'Agent', 'agent' => 'claude-code', 'write' => true, 'days' => 30])->assertCreated()->json('token');
    }

    private function mcp(string $method, array $params, string $token): array
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params],
            ['Accept' => 'application/json, text/event-stream', 'Authorization' => "Bearer {$token}"])->assertOk()->json('result');
    }

    public function test_developer_can_undo_the_batch_of_own_token(): void
    {
        $dev = $this->member($this->project, ['developer']);
        $token = $this->token($dev);
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => "Bearer {$token}"])->postJson('/api/v1/projects/CRM/work-items', ['items' => [['type' => 'task', 'title' => 'AI tạo nhầm']]])->assertOk();
        $this->flushHeaders();
        $batch = IngestBatch::query()->sole();
        $this->assertSame($dev->id, $batch->user_id);

        $this->app['auth']->forgetGuards();
        $this->actingAs($dev)->get("/projects/CRM/imports/{$batch->code}")->assertOk();
        $this->post("/projects/CRM/imports/{$batch->code}/revert")->assertRedirect();
        $this->assertSame(0, WorkItem::query()->count());
    }

    public function test_undo_button_after_a_bulk_edit_works_for_a_role_with_edit_only(): void
    {
        $editor = $this->custom('Người sửa', ['test_case.edit', 'test_case.view']);
        $ids = TestCaseModel::query()->pluck('id')->all();
        $this->actingAs($editor)->post('/projects/CRM/test-cases/bulk', ['action' => 'priority', 'value' => 'high', 'ids' => $ids, 'keys' => ['CRM_LOGIN_TC_001', 'CRM_LOGIN_TC_002'], 'priority' => 'high']);
        $undo = session('inertia.flash_data.toast.undo.url');
        $this->assertNotNull($undo, json_encode([session('errors')?->all(), session('inertia.flash_data')]));
        $this->post($undo)->assertRedirect();
    }

    public function test_invitation_email_uses_the_default_language_not_the_admins(): void
    {
        Notification::fake();
        SystemSetting::put('general.look', json_encode(['lang' => 'en']));
        $admin = $this->admin();
        $admin->forceFill(['preferences' => ['lang' => 'vi']])->save();
        $this->actingAs($admin)->post('/admin/users', ['name' => 'John', 'email' => 'john@example.com'])->assertSessionHasNoErrors();
        $new = User::query()->where('email', 'john@example.com')->sole();
        Notification::assertSentTo($new, InvitationNotification::class, function ($n) {
            $this->assertSame('en', $n->locale);

            return true;
        });
    }

    public function test_invitation_email_language_when_admin_uses_english(): void
    {
        Notification::fake();
        config(['app.default_locale' => 'vi']);
        $known = User::factory()->create(['email' => 'minh@example.com']);
        $admin = $this->admin();
        $admin->forceFill(['preferences' => ['lang' => 'en']])->save();
        $this->actingAs($admin)->post('/projects/CRM/members/invite', ['emails' => 'minh@example.com', 'roles' => ['qa']])->assertSessionHasNoErrors();
        Notification::assertSentTo($known, AddedToProjectNotification::class, function ($n) {
            $this->assertSame('vi', $n->locale);

            return true;
        });
    }

    public function test_last_usable_manager_cannot_delete_own_account(): void
    {
        $other = $this->member($this->project, ['project_manager']);
        $other->forceFill(['disabled_at' => now()])->save();
        $this->actingAs($this->pm)->delete('/settings/profile', ['password' => 'password'])->assertSessionHasErrors('account');
        $this->assertNotNull($this->pm->fresh());
    }

    public function test_waiting_batch_reaches_someone_when_the_only_manager_has_not_accepted_the_invitation(): void
    {
        $admin = $this->admin();
        $this->pm->forceFill(['invited_at' => now(), 'invitation_accepted_at' => null, 'email_verified_at' => null])->save();
        $qa = $this->member($this->project, ['qa']);
        $batch = IngestBatch::create(['project_id' => $this->project->id, 'user_id' => $qa->id, 'kind' => 'trash', 'source' => 'api', 'status' => 'pending_review', 'row_count' => 1]);
        BatchWaitingNotification::send($batch->setRelation('project', $this->project)->setRelation('user', $qa));
        $this->assertSame(1, $admin->notifications()->count());
    }

    public function test_bug_only_role_can_push_bug_files_over_mcp_like_rest_and_web(): void
    {
        $user = $this->custom('Người nhập bug', ['bug.create', 'bug.edit', 'token.create']);
        $this->actingAs($user)->get('/projects/CRM/imports/new')->assertOk();
        $names = [];
        $token = $this->token($user);
        $cursor = null;
        do {
            $r = $this->mcp('tools/list', array_filter(['cursor' => $cursor]), $token);
            $names = [...$names, ...array_column($r['tools'], 'name')];
            $cursor = $r['nextCursor'] ?? null;
        } while ($cursor);
        $this->assertContains('tm_push_files', $names, implode(',', $names));
    }

    public function test_granting_edit_to_a_member_also_lets_him_open_the_page(): void
    {
        $roles = app(RolePermissionService::class);
        $dev = Role::query()->where('name', 'developer')->sole();
        $roles->update($dev, array_values(array_diff($roles->current()['developer'], ['test_case.view'])), $this->pm);
        $user = $this->member($this->project, ['developer']);
        $this->actingAs($this->pm)->post("/projects/CRM/members/{$user->id}/permission", ['permission' => 'test_case.edit', 'allowed' => true])->assertRedirect();
        $this->assertTrue($user->fresh()->can('editTestCases', $this->project));
        $this->actingAs($user->fresh())->get('/projects/CRM/test-cases')->assertOk();
    }

    public function test_custom_role_of_a_deleted_account_can_be_deleted(): void
    {
        $user = $this->custom('Tạm', ['task.create']);
        $role = Role::query()->where('label', 'Tạm')->sole();
        $this->actingAs($user)->delete('/settings/profile', ['password' => 'password'])->assertSessionHasNoErrors();
        $this->assertNull(User::find($user->id));
        $this->actingAs($this->admin())->delete("/admin/roles/{$role->id}")->assertRedirect();
        $this->assertNull(Role::find($role->id));
    }

    public function test_pending_batch_of_a_deleted_account(): void
    {
        $qa = $this->member($this->project, ['qa']);
        $token = $this->token($qa);
        $this->app['auth']->forgetGuards();
        $this->mcp('tools/call', ['name' => 'tm_trash_items', 'arguments' => ['ids' => ['CRM_LOGIN_TC_001']]], $token);
        $batch = IngestBatch::query()->first();
        $this->assertNotNull($batch);
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web'); // gọi MCP ở trên đổi guard mặc định của tiến trình test
        $this->actingAs($qa->fresh())->delete('/settings/profile', ['password' => 'password'])->assertSessionHasNoErrors();
        $this->assertNull(User::find($qa->id));
        $this->assertSame('rejected', $batch->refresh()->status);

        // lô cũ, gửi trước khi có bước này: không có nút Duyệt, gọi thẳng thì được nói lý do
        $batch->forceFill(['status' => 'pending_review', 'payload' => ['trash' => ['CRM_LOGIN_TC_001']]])->save();
        $this->app['auth']->forgetGuards();
        $page = $this->actingAs($this->pm)->get("/projects/CRM/imports/{$batch->code}")->assertOk();
        $this->assertTrue($page->inertiaProps('batch.orphan'));
        $this->post("/projects/CRM/imports/{$batch->code}/reject")->assertRedirect();
    }

    /** đối chứng: QA làm được đúng việc đó, nên chỉ vai trò không có quyền nhập mới hỏng */
    public function test_control_qa_can_undo_both(): void
    {
        $qa = $this->member($this->project, ['qa']);
        $ids = TestCaseModel::query()->pluck('id')->all();
        $this->actingAs($qa)->post('/projects/CRM/test-cases/bulk', ['action' => 'priority', 'value' => 'high', 'ids' => $ids, 'keys' => ['CRM_LOGIN_TC_001', 'CRM_LOGIN_TC_002'], 'priority' => 'high']);
        $this->post(session('inertia.flash_data.toast.undo.url'))->assertRedirect();
        $this->assertSame('reverted', IngestBatch::query()->sole()->status);
    }

    public function test_developer_undo_of_a_comment_written_by_own_agent(): void
    {
        $dev = $this->member($this->project, ['developer']);
        $this->actingAs($dev)->post('/projects/CRM/tickets', ['type' => 'task', 'title' => 'Việc']);
        $token = $this->token($dev);
        $this->mcp('tools/call', ['name' => 'tm_add_comment', 'arguments' => ['key' => 'CRM-1', 'body' => 'nhầm']], $token);
        $batch = IngestBatch::query()->sole();
        $this->app['auth']->forgetGuards();
        $this->actingAs($dev)->post("/projects/CRM/imports/{$batch->code}/revert")->assertRedirect();
    }
}
