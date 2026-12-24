<?php

namespace Tests\Feature\Api;

use App\Models\IngestBatch;
use App\Models\Label;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkItem;
use App\Models\WorkItemComment;
use App\WorkItems\WorkItemService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Cổng AI cho ticket, qua MCP và REST: quyền của người sở hữu token, lô hoàn tác được, xoá phải chờ duyệt. */
class TicketApiTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private Project $project;

    private User $pm;

    private User $dev;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = $this->project();
        $this->pm = $this->member($this->project, ['project_manager']);
        $this->dev = $this->member($this->project, ['developer']);
        $this->project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập']);
    }

    private function token(User $user): string
    {
        return (string) $this->actingAs($user)->postJson('/projects/CRM/tokens', ['name' => 'Agent', 'agent' => 'claude-code', 'write' => true, 'days' => 30])->assertCreated()->json('token');
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function use(string $tool, array $arguments, string $token): array
    {
        $this->app['auth']->forgetGuards();
        $result = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => $arguments]],
            ['Accept' => 'application/json, text/event-stream', 'Authorization' => "Bearer {$token}"])->assertOk()->json('result');

        return $result['isError'] ? ['error' => $result['content'][0]['text']] : json_decode($result['content'][0]['text'], true);
    }

    public function test_agent_creates_finds_updates_and_comments()
    {
        Label::create(['project_id' => $this->project->id, 'name' => 'Gấp', 'color' => 'red']);
        $token = $this->token($this->pm);
        $made = $this->use('tm_create_work_item', ['model' => 'claude-opus', 'items' => [
            ['type' => 'epic', 'title' => 'Đăng nhập'],
            ['type' => 'task', 'title' => 'Vẽ form', 'assignee' => $this->dev->email, 'module' => 'LOGIN', 'labels' => ['gấp'], 'priority' => 'high', 'due_date' => '2026-12-31'],
            ['type' => 'subtask', 'title' => 'Thiếu cha'],
            ['type' => 'task', 'title' => 'Lộ khoá', 'description' => 'AKIAABCDEFGHIJKLMNOP'],
            ['type' => 'task', 'title' => 'Trường lạ', 'owner' => 'x'],
            ['type' => 'task', 'title' => 'Người lạ', 'assignee' => 'Không Có Ai'],
        ]], $token);
        $this->assertSame([2, 4], [$made['stats']['created'], $made['stats']['blocked']]);
        $this->assertSame(['CRM-1', 'CRM-2'], array_column(array_slice($made['results'], 0, 2), 'key'));
        $this->assertStringContainsString($this->dev->name, $made['results'][5]['message']);
        $this->assertSame(2, WorkItem::max('number')); // dòng hỏng không để lại gì

        $task = WorkItem::where('number', 2)->sole();
        $this->assertSame(['ai', $this->pm->id, $this->dev->id], [$task->source, $task->created_by, $task->assignee_id]);
        $this->assertSame('assigned', $this->dev->notifications()->sole()->data['kind']);

        $this->assertSame('unchanged', $this->use('tm_update_work_item', ['key' => 'CRM-2', 'priority' => 'high'], $token)['status']);
        $this->assertSame('applied', $this->use('tm_update_work_item', ['key' => 'CRM-2', 'parent' => 'CRM-1', 'status' => 'in_progress', 'due_date' => null], $token)['status']);
        $this->assertSame('applied', $this->use('tm_add_comment', ['key' => 'CRM-2', 'body' => 'Đã vẽ xong', 'idempotency_key' => 'c1'], $token)['status']);
        $this->assertTrue($this->use('tm_add_comment', ['key' => 'CRM-2', 'body' => 'Đã vẽ xong', 'idempotency_key' => 'c1'], $token)['replayed']);
        $this->assertSame('claude-code', WorkItemComment::sole()->agent);

        $found = $this->use('tm_search_work_items', ['q' => 've form', 'status' => 'in_progress'], $token);
        $this->assertSame(['CRM-2', 'CRM-1', ['Gấp'], null], [$found['items'][0]['key'], $found['items'][0]['parent'], $found['items'][0]['labels'], $found['items'][0]['due_date']]);
        $detail = $this->use('tm_get_work_item', ['key' => 'CRM-2'], $token);
        $this->assertSame(['Đã vẽ xong', 'claude-code'], [$detail['comments'][0]['body'], $detail['comments'][0]['agent']]);
        $this->assertSame('CRM-2', $this->use('tm_get_work_item', ['key' => 'CRM-1'], $token)['children'][0]['key']);
        $this->assertArrayHasKey('error', $this->use('tm_get_work_item', ['key' => 'CRM-99'], $token));
    }

    public function test_token_has_the_same_limits_as_its_owner()
    {
        $story = app(WorkItemService::class)->create($this->project, $this->pm, ['type' => 'story', 'title' => 'Của PM']);
        $token = $this->token($this->dev);
        $made = $this->use('tm_create_work_item', ['items' => [['type' => 'story', 'title' => 'x'], ['type' => 'bug', 'title' => 'Lỗi nút']]], $token);
        $this->assertSame(['blocked', 'created'], array_column($made['results'], 'result'));
        $this->assertSame('blocked', $this->use('tm_update_work_item', ['key' => 'CRM-1', 'title' => 'x'], $token)['status']);
        $this->assertSame('blocked', $this->use('tm_update_work_item', ['key' => 'CRM-1', 'status' => 'done'], $token)['status']);
        $this->assertSame('blocked', $this->use('tm_update_work_item', ['key' => 'CRM-2', 'status' => 'done'], $token)['status']); // đóng bug cần quyền riêng
        $this->assertSame('applied', $this->use('tm_update_work_item', ['key' => 'CRM-2', 'status' => 'testing'], $token)['status']);
        $this->assertSame('Của PM', $story->refresh()->title);
    }

    public function test_batches_can_be_undone_and_trash_waits_for_approval()
    {
        $token = $this->token($this->pm);
        $this->use('tm_create_work_item', ['items' => [['type' => 'task', 'title' => 'A'], ['type' => 'task', 'title' => 'B']]], $token);
        $this->use('tm_update_work_item', ['key' => 'CRM-1', 'title' => 'A2', 'assignee' => $this->dev->name], $token);
        $this->use('tm_update_work_item', ['key' => 'CRM-2', 'title' => 'B2'], $token);
        $this->use('tm_add_comment', ['key' => 'CRM-1', 'body' => 'x'], $token);
        [$create, $first, $second, $comment] = IngestBatch::orderBy('id')->get()->all();
        $revert = fn (IngestBatch $b) => $this->actingAs($this->pm)->post("/projects/CRM/imports/{$b->code}/revert")->assertRedirect();
        $results = fn (IngestBatch $b) => $b->items()->orderBy('id')->pluck('result')->all();

        $this->get('/projects/CRM/imports')->assertOk();
        $this->get("/projects/CRM/imports/{$create->code}")->assertOk();
        $revert($first);
        $this->assertSame(['A', null], [WorkItem::where('number', 1)->value('title'), WorkItem::where('number', 1)->value('assignee_id')]);

        // người sửa tiếp rồi thì giữ nguyên
        $this->patch('/projects/CRM/ticket/CRM-2', ['title' => 'Người sửa']);
        $revert($second);
        $this->assertSame([['revert_skipped'], 'Người sửa'], [$results($second), WorkItem::where('number', 2)->value('title')]);

        $revert($comment);
        $this->assertSame(0, WorkItemComment::count());
        $revert($create);
        $this->assertSame(['reverted', 'revert_skipped'], $results($create));
        $this->assertSame([2], WorkItem::pluck('number')->all());

        // xoá qua MCP luôn chờ duyệt, phục hồi được trên web
        $trash = $this->use('tm_trash_items', ['ids' => ['CRM-2', 'CRM-99']], $token);
        $this->assertSame('pending_review', $trash['status']);
        $this->assertSame(1, WorkItem::count());
        $this->actingAs($this->pm)->post("/projects/CRM/imports/{$trash['batch']}/approve")->assertRedirect();
        $this->assertSame(0, WorkItem::count());
        $revert(IngestBatch::where('code', $trash['batch'])->sole());
        $this->assertSame(1, WorkItem::count());
    }

    public function test_rest_api_mirrors_the_tools()
    {
        $headers = ['Authorization' => 'Bearer '.$this->token($this->pm)];
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/projects/CRM/work-items', ['items' => [['type' => 'story', 'title' => 'Đăng nhập']]], [...$headers, 'Idempotency-Key' => 'k1'])
            ->assertOk()->assertJsonPath('data.results.0.key', 'CRM-1');
        $this->postJson('/api/v1/projects/CRM/work-items', ['items' => [['type' => 'story', 'title' => 'Đăng nhập']]], [...$headers, 'Idempotency-Key' => 'k1'])->assertJsonPath('meta.replayed', true);
        $this->postJson('/api/v1/projects/CRM/work-items', ['items' => []], $headers)->assertUnprocessable();
        $this->patchJson('/api/v1/projects/CRM/work-items/CRM-1', ['status' => 'testing'], $headers)->assertOk()->assertJsonPath('data.status', 'applied');
        $this->postJson('/api/v1/projects/CRM/work-items/CRM-1/comments', ['body' => 'Chào'], $headers)->assertOk();
        $this->getJson('/api/v1/projects/CRM/work-items?type=story', $headers)->assertOk()->assertJsonPath('data.0.status', 'testing')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/projects/CRM/work-items/CRM-1', $headers)->assertOk()->assertJsonPath('data.comments.0.body', 'Chào');
        $this->getJson('/api/v1/projects/CRM/work-items/CRM-9', $headers)->assertNotFound();
    }

    public function test_a_bug_cannot_be_created_already_closed_without_the_right_to_close()
    {
        $items = ['items' => [['type' => 'bug', 'title' => 'Lỗi nút', 'status' => 'done'], ['type' => 'bug', 'title' => 'Lỗi chữ', 'status' => 'in_progress']]];
        $this->assertSame(['blocked', 'created'], array_column($this->use('tm_create_work_item', $items, $this->token($this->dev))['results'], 'result'));
        $this->assertSame(['created', 'created'], array_column($this->use('tm_create_work_item', $items, $this->token($this->pm))['results'], 'result'));
    }

    public function test_unknown_type_is_matched_added_or_falls_back_to_task()
    {
        $token = $this->token($this->pm);
        $made = $this->use('tm_create_work_item', ['items' => [
            ['type' => 'Cải tiến', 'title' => 'Tìm nhanh hơn'],
            ['type' => 'cai tien', 'title' => 'Lọc nhanh hơn'],
            ['type' => 'User Story', 'title' => 'Khách xem đơn'],
            ['type' => 'Lỗi', 'title' => 'Sai tổng tiền', 'severity' => 'major'],
        ]], $token);
        $this->assertSame(['created', 'created', 'created', 'created'], array_column($made['results'], 'result'));
        $this->assertSame(['cai_tien', 'cai_tien', 'story', 'bug'], WorkItem::query()->orderBy('number')->get()->map(fn (WorkItem $w) => $w->typeKey())->all());
        $this->assertStringContainsString('Cải tiến', $made['results'][0]['message']);
        $this->assertNull($made['results'][1]['message']);
        $this->assertContains(['key' => 'cai_tien', 'name' => 'Cải tiến'], $this->use('tm_list_modules', [], $token)['ticket_types']);
        $this->assertCount(2, $this->use('tm_search_work_items', ['type' => 'Cải tiến'], $token)['items']);

        // người không quản lý module: ticket là Task kèm lời báo; sửa loại qua API chỉ trong nhóm Task
        $dev = $this->token($this->dev);
        $row = $this->use('tm_create_work_item', ['items' => [['type' => 'Thiết kế', 'title' => 'Vẽ màn hình']]], $dev)['results'][0];
        $this->assertSame('created', $row['result']);
        $this->assertStringContainsString('Task', $row['message']);
        $task = WorkItem::query()->where('title', 'Vẽ màn hình')->sole();
        $this->assertSame('task', $task->typeKey());
        $this->app['auth']->forgetGuards();
        $this->patchJson("/api/v1/projects/CRM/work-items/{$task->key()}", ['type' => 'cai_tien'], ['Authorization' => "Bearer {$token}"])->assertOk();
        $this->assertSame('cai_tien', $task->fresh()->typeKey());
        $this->patchJson("/api/v1/projects/CRM/work-items/{$task->key()}", ['type' => 'bug'], ['Authorization' => "Bearer {$token}"]);
        $this->assertSame('cai_tien', $task->fresh()->typeKey());
    }
}
