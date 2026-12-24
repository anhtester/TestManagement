<?php

namespace Tests\Feature\Projects;

use App\Models\Module;
use App\Models\Project;
use App\Models\TestCase as TestCaseModel;
use App\Models\User;
use App\Models\WorkItem;
use App\Support\AuditTrail;
use App\WorkItems\BugDefaults;
use App\WorkItems\WorkItemService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Bug mới tự có người nhận và priority (người dùng yêu cầu 25-12-2026): người, AI, nhập file và đồng bộ cùng một luật. */
class BugDefaultsTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private Project $project;

    private Module $login;

    private Module $cart;

    private User $pm;

    private User $lan;

    private User $minh;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = $this->project();
        $this->pm = $this->member($this->project, ['project_manager']);
        [$this->lan, $this->minh] = [$this->member($this->project, ['developer']), $this->member($this->project, ['developer'])];
        $this->login = $this->project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập']);
        $this->cart = $this->project->modules()->create(['prefix' => 'CART', 'name' => 'Giỏ hàng']);
        (new TestCaseModel(['project_id' => $this->project->id, 'module_id' => $this->login->id]))
            ->applyVersioned(['tc_id' => 'CRM_LOGIN_TC_001', 'platform' => 'web', 'scenario' => 'Mở trang', 'priority' => 'high'], 'upload');
    }

    /** @param  array<string, mixed>  $data */
    private function bug(array $data = []): WorkItem
    {
        return app(WorkItemService::class)->create($this->project->refresh(), $this->pm, ['type' => 'bug', 'title' => 'Trang trắng', ...$data]);
    }

    /** @param  array<int, int|null>  $assignees */
    private function save(array $assignees, ?string $priority = null, bool $auto = false): void
    {
        $this->actingAs($this->pm)->patch('/projects/CRM/bug-defaults', ['priority' => $priority, 'auto_assign' => $auto, 'assignees' => $assignees])->assertSessionHasNoErrors();
    }

    public function test_bugs_of_a_module_go_to_its_person_unless_the_opener_says_otherwise()
    {
        $this->save([$this->login->id => $this->lan->id, $this->cart->id => null], 'critical');
        $case = TestCaseModel::query()->sole();

        $bug = $this->bug(['test_case_id' => $case->id]);
        $this->assertSame([$this->lan->id, 'critical'], [$bug->assignee_id, $bug->priority?->value]);
        $this->assertSame('assigned', $this->lan->notifications()->sole()->data['kind']);

        $this->assertSame($this->minh->id, $this->bug(['module_id' => $this->login->id, 'assignee_id' => $this->minh->id])->assignee_id);
        $empty = $this->bug(['module_id' => $this->login->id, 'assignee_id' => null, 'priority' => null]);
        $this->assertSame([null, null], [$empty->assignee_id, $empty->priority]);
        $this->assertNull($this->bug(['module_id' => $this->cart->id])->assignee_id);
        $this->assertNull($this->bug(['module_id' => $this->login->id, 'status' => 'done'])->assignee_id); // bug cũ đã xong thì không giao nữa

        $task = app(WorkItemService::class)->create($this->project, $this->pm, ['type' => 'task', 'title' => 'Việc', 'module_id' => $this->login->id]);
        $this->assertSame([null, null], [$task->assignee_id, $task->priority]);
    }

    public function test_without_a_project_priority_the_test_case_decides()
    {
        $this->assertSame('high', $this->bug(['test_case_id' => TestCaseModel::query()->sole()->id])->priority?->value);
        $this->assertNull($this->bug()->priority);
    }

    public function test_bugs_opened_by_ai_follow_the_same_rule_and_agents_can_read_it()
    {
        $this->save([$this->login->id => $this->lan->id], 'high');
        $token = (string) $this->postJson('/projects/CRM/tokens', ['name' => 'Agent', 'agent' => 'claude-code', 'write' => true, 'days' => 30])->json('token');
        $this->app['auth']->forgetGuards();
        $result = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'tm_create_bug', 'arguments' => [
            'title' => 'Lỗi', 'severity' => 'major', 'tc_id' => 'CRM_LOGIN_TC_001', 'steps' => '1. Mở', 'expected' => 'Vào', 'actual' => 'Trắng',
        ]]], ['Accept' => 'application/json, text/event-stream', 'Authorization' => "Bearer {$token}"])->assertOk()->json('result');
        $this->assertFalse($result['isError'] ?? false, json_encode($result) ?: '');
        $bug = WorkItem::query()->sole();
        $this->assertSame(['ai', $this->lan->id, 'high'], [$bug->source, $bug->assignee_id, $bug->priority?->value]);

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/projects/CRM/modules', ['Authorization' => "Bearer {$token}"])->assertOk()
            ->assertJsonFragment(['prefix' => 'LOGIN', 'bug_assignee' => $this->lan->name])->assertJsonFragment(['prefix' => 'CART', 'bug_assignee' => null]);
    }

    public function test_automatic_choice_picks_who_gets_most_bugs_of_the_module()
    {
        foreach ([$this->minh, $this->minh, $this->lan] as $who) {
            $this->bug(['module_id' => $this->login->id, 'assignee_id' => $who->id]);
        }

        $this->assertNull($this->bug(['module_id' => $this->login->id])->assignee_id); // chưa bật
        $this->save([], auto: true);
        $this->assertSame($this->minh->id, $this->bug(['module_id' => $this->login->id])->assignee_id);
        $this->assertNull($this->bug(['module_id' => $this->cart->id])->assignee_id);

        // người được chọn sẵn thắng; người bị khoá thì bỏ qua
        $this->save([$this->login->id => $this->lan->id], auto: true);
        $this->assertSame($this->lan->id, $this->bug(['module_id' => $this->login->id])->assignee_id);
        $this->lan->forceFill(['disabled_at' => now()])->save();
        $this->assertSame($this->minh->id, (new BugDefaults($this->project->refresh()))->assignee($this->login->id));
    }

    public function test_only_project_managers_change_it_and_the_log_shows_names()
    {
        $outsider = User::factory()->create();
        $this->actingAs($this->pm)->patch('/projects/CRM/bug-defaults', ['auto_assign' => false, 'assignees' => [$this->login->id => $outsider->id]])->assertSessionHasErrors("assignees.{$this->login->id}");
        $other = $this->project('BK')->modules()->create(['prefix' => 'LOGIN', 'name' => 'Khác']);
        $this->save([$this->login->id => $this->lan->id, $other->id => $this->lan->id]);
        $this->assertNull($other->fresh()?->bug_assignee_id);

        $log = AuditTrail::query($this->project)->where('log_name', 'module')->where('event', 'updated')->sole();
        $this->assertSame($this->lan->name, AuditTrail::readableChanges([$log])[$log->id]['attributes']['bug_assignee_id'] ?? null);

        $this->actingAs($this->lan)->patch('/projects/CRM/bug-defaults', ['auto_assign' => true, 'assignees' => []])->assertForbidden();
        $this->get('/projects/CRM')->assertInertia(fn ($p) => $p->where('bugDefaults', null));
    }

    /** File BUG_*.md của repo skills: lần đầu tạo bug có người nhận, đẩy lại y nguyên thì không đổi gì, người sửa tay được giữ */
    public function test_imported_bug_files_get_a_person_once_and_syncing_again_changes_nothing()
    {
        $this->save([$this->login->id => $this->lan->id], 'high');
        $file = ['files' => [['path' => 'docs/bugs/login/web/BUG_login_1787226513_TC001.md', 'content' => "# [BUG] Login — Trang trắng\n\n## Thông tin chung\n- **ID:** BUG_login_1787226513_TC001\n- **Severity:** Major\n- **Test case liên quan:** `CRM_LOGIN_TC_001`\n\n## Steps to Reproduce\n1. Mở\n\n## Expected Result\nVào\n\n## Actual Result\nTrắng\n"]]];
        $this->post('/projects/CRM/imports', $file)->assertRedirect();
        $bug = WorkItem::query()->sole();
        $this->assertSame(['import', $this->lan->id, 'high'], [$bug->source, $bug->assignee_id, $bug->priority?->value]);

        app(WorkItemService::class)->update($bug, $this->pm, ['assignee_id' => $this->minh->id, 'priority' => 'low']);
        $again = $this->postJson('/projects/CRM/imports/preview', $file)->assertOk()->json('files');
        $this->assertSame([0, 0], [array_sum(array_column(array_column($again, 'stats'), 'created')), array_sum(array_column(array_column($again, 'stats'), 'updated'))]);
        $this->post('/projects/CRM/imports', $file);
        $this->assertSame([$this->minh->id, 'low'], [$bug->refresh()->assignee_id, $bug->priority?->value]);
        $this->assertSame(1, WorkItem::query()->count());
    }
}
