<?php

namespace Tests\Feature\Projects;

use App\Models\Project;
use App\Models\TicketStatus;
use App\Models\User;
use App\Models\WorkItem;
use App\Queries\ProgressQuery;
use App\WorkItems\Statuses;
use App\WorkItems\WorkItemService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Cột Kanban riêng từng dự án: thêm, đổi tên, màu, nhóm, thứ tự, xoá; nghiệp vụ đi theo nhóm (người dùng yêu cầu 22-12-2026). */
class TicketStatusTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private Project $project;

    private User $pm;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = $this->project();
        $this->pm = $this->member($this->project, ['project_manager']);
    }

    /** @param  array<string, mixed>  $data */
    private function ticket(string $type = 'task', array $data = []): WorkItem
    {
        return app(WorkItemService::class)->create($this->project, $this->pm, ['type' => $type, 'title' => "Ticket {$type}", ...$data]);
    }

    private function column(string $key): TicketStatus
    {
        return TicketStatus::query()->where('project_id', $this->project->id)->where('key', $key)->sole();
    }

    /** @return list<string> */
    private function keys(): array
    {
        return Statuses::for($this->project->fresh())->keys();
    }

    public function test_new_project_starts_with_the_default_columns()
    {
        $this->assertSame(['todo', 'in_progress', 'in_review', 'testing', 'done', 'blocked'], $this->keys());
        $this->actingAs($this->pm)->get('/projects/CRM/tickets')->assertInertia(fn ($page) => $page
            ->where('columns.0.status', 'todo')
            ->where('statuses.4', ['id' => $this->column('done')->id, 'key' => 'done', 'name' => null, 'color' => 'teal', 'category' => 'done', 'count' => 0]));
    }

    public function test_manager_adds_renames_and_reorders_columns()
    {
        $this->actingAs($this->pm);
        $this->post('/projects/CRM/ticket-statuses', ['name' => 'Chờ deploy', 'color' => '#1e88e5', 'category' => 'doing'])->assertSessionHasNoErrors();
        $this->post('/projects/CRM/ticket-statuses', ['name' => 'chờ DEPLOY', 'color' => 'blue', 'category' => 'doing'])->assertSessionHasErrors('name');
        $this->post('/projects/CRM/ticket-statuses', ['name' => 'Testing', 'color' => 'blue', 'category' => 'doing'])->assertSessionHasErrors('name');
        $this->assertSame(['todo', 'in_progress', 'in_review', 'testing', 'done', 'blocked', 'cho_deploy'], $this->keys());
        $this->assertSame('#1E88E5', $this->column('cho_deploy')->color);

        $this->patch("/projects/CRM/ticket-statuses/{$this->column('done')->id}", ['name' => 'Hoàn tất', 'color' => 'green', 'category' => 'done'])->assertSessionHasNoErrors();
        $this->assertSame(['Hoàn tất', 'green'], [$this->column('done')->name, $this->column('done')->color]);
        // đặt lại đúng tên mặc định thì quay về tên theo ngôn ngữ
        $this->patch("/projects/CRM/ticket-statuses/{$this->column('done')->id}", ['name' => 'Done', 'color' => 'teal', 'category' => 'done']);
        $this->assertNull($this->column('done')->name);

        $ids = TicketStatus::query()->orderByDesc('id')->pluck('id')->all();
        $this->put('/projects/CRM/ticket-statuses/order', ['ids' => $ids])->assertSessionHasNoErrors();
        $this->assertSame(['cho_deploy', 'blocked', 'done', 'testing', 'in_review', 'in_progress', 'todo'], $this->keys());
        $this->put('/projects/CRM/ticket-statuses/order', ['ids' => array_slice($ids, 1)])->assertStatus(422);

        // ticket mới vào cột Chưa làm đầu tiên, kéo vào cột mới được
        $task = $this->ticket();
        $this->assertSame('todo', $task->status);
        $this->post("/projects/CRM/tickets/CRM-{$task->number}/move", ['status' => 'cho_deploy'])->assertSessionHasNoErrors();
        $this->assertSame('cho_deploy', $task->refresh()->status);
        $this->post("/projects/CRM/tickets/CRM-{$task->number}/move", ['status' => 'khong_co'])->assertSessionHasErrors('status');
        $this->get('/projects/CRM/tickets')->assertInertia(fn ($page) => $page->where('columns.0.status', 'cho_deploy')->where('columns.0.total', 1));
    }

    public function test_only_people_who_manage_modules_change_columns()
    {
        $dev = $this->member($this->project, ['developer']);
        $this->actingAs($dev)->post('/projects/CRM/ticket-statuses', ['name' => 'X', 'color' => 'blue', 'category' => 'doing'])->assertForbidden();
        $this->actingAs($dev)->delete("/projects/CRM/ticket-statuses/{$this->column('blocked')->id}")->assertForbidden();
        $other = $this->project('BK');
        $this->actingAs($this->pm)->patch('/projects/CRM/ticket-statuses/'.Statuses::for($other)->get('todo')?->id, ['name' => 'X', 'color' => 'blue', 'category' => 'todo'])->assertNotFound();
    }

    public function test_deleting_a_column_moves_its_tickets_and_keeps_one_todo_and_one_done()
    {
        $this->actingAs($this->pm);
        $bug = $this->ticket('bug', ['status' => 'testing']);
        $trashed = $this->ticket('task', ['status' => 'testing']);
        $trashed->trashWithSubtasks($this->pm);

        $this->delete("/projects/CRM/ticket-statuses/{$this->column('testing')->id}")->assertSessionHasErrors('move_to');
        $this->delete("/projects/CRM/ticket-statuses/{$this->column('testing')->id}", ['move_to' => 'testing'])->assertSessionHasErrors('move_to');
        $this->delete("/projects/CRM/ticket-statuses/{$this->column('testing')->id}", ['move_to' => 'done'])->assertSessionHasNoErrors();
        $this->assertSame(['done', 'done'], [$bug->refresh()->status, WorkItem::onlyTrashed()->sole()->status]);
        $this->assertNotNull($bug->resolved_at);
        $this->assertSame(0, ProgressQuery::openBugs($this->project)['total']);

        $this->delete("/projects/CRM/ticket-statuses/{$this->column('done')->id}", ['move_to' => 'todo'])->assertSessionHasErrors('status');
        $this->patch("/projects/CRM/ticket-statuses/{$this->column('todo')->id}", ['name' => 'To Do', 'color' => 'gray', 'category' => 'doing'])->assertSessionHasErrors('category');
        $this->delete("/projects/CRM/ticket-statuses/{$this->column('blocked')->id}")->assertSessionHasNoErrors();
        $this->assertSame(['todo', 'in_progress', 'in_review', 'done'], $this->keys());
    }

    public function test_group_decides_open_and_closed_even_for_new_columns()
    {
        $this->actingAs($this->pm)->post('/projects/CRM/ticket-statuses', ['name' => 'Đã phát hành', 'color' => 'green', 'category' => 'done']);
        $dev = $this->member($this->project, ['developer']);
        $bug = $this->ticket('bug', ['assignee_id' => $dev->id]);

        // đóng bug ở bất kỳ cột nhóm Xong nào cũng cần quyền đóng bug
        $this->actingAs($dev)->post("/projects/CRM/tickets/CRM-{$bug->number}/move", ['status' => 'da_phat_hanh'])->assertForbidden();
        $this->actingAs($this->pm)->post("/projects/CRM/tickets/CRM-{$bug->number}/move", ['status' => 'da_phat_hanh'])->assertSessionHasNoErrors();
        $resolved = $bug->refresh()->resolved_at;
        $this->assertTrue($bug->isClosed());
        $this->assertNotNull($resolved);
        $this->assertSame(0, ProgressQuery::openBugs($this->project)['total']);
        $this->assertSame(0, WorkItem::query()->open()->count());

        // chuyển giữa hai cột Xong giữ ngày xong; mở lại thì xoá kết luận
        $this->travel(1)->days();
        $this->actingAs($this->pm)->patch("/projects/CRM/tickets/CRM-{$bug->number}", ['status' => 'done', 'resolution' => 'fixed']);
        $this->assertEquals($resolved, $bug->refresh()->resolved_at);
        $this->actingAs($this->pm)->patch("/projects/CRM/tickets/CRM-{$bug->number}", ['status' => 'in_progress']);
        $this->assertSame([null, null], [$bug->refresh()->resolved_at, $bug->bug->resolution]);

        // đổi nhóm của cột đang có ticket: ngày xong đi theo nhóm mới
        $this->actingAs($this->pm)->patch("/projects/CRM/ticket-statuses/{$this->column('in_progress')->id}", ['name' => 'In Progress', 'color' => 'blue', 'category' => 'done']);
        $this->assertNotNull($bug->refresh()->resolved_at);
    }

    public function test_default_keys_still_work_after_the_project_removes_them()
    {
        $this->actingAs($this->pm)->delete("/projects/CRM/ticket-statuses/{$this->column('testing')->id}");
        $this->actingAs($this->pm)->patch("/projects/CRM/ticket-statuses/{$this->column('in_review')->id}", ['name' => 'Code review', 'color' => 'purple', 'category' => 'doing']);
        $statuses = Statuses::for($this->project->fresh());

        $this->assertSame(['in_progress', 'in_review', 'in_review', 'done', null], [
            $statuses->resolve('testing'), $statuses->resolve('Code Review'), $statuses->resolve('in_review'), $statuses->resolve('done'), $statuses->resolve('khong_co'),
        ]);
        $this->assertSame('in_progress', $this->ticket('task', ['status' => 'testing'])->status);
        $this->expectException(ValidationException::class);
        $this->ticket('task', ['status' => 'khong_co']);
    }
}
