<?php

namespace Tests\Feature;

use App\Models\User;
use App\WorkItems\WorkItemService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Trang xem tất cả thông báo (người dùng yêu cầu 22-12-2026) */
class NotificationPageTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    public function test_lists_every_notice_and_filters_unread()
    {
        $project = $this->project();
        $pm = $this->member($project, ['project_manager']);
        $qa = $this->member($project, ['qa']);
        $tickets = app(WorkItemService::class);

        foreach (range(1, 3) as $i) {
            $tickets->create($project, $pm, ['type' => 'task', 'title' => "Việc {$i}", 'assignee_id' => $qa->id]);
        }

        $this->actingAs($qa)->get('/notifications/all')->assertOk()->assertInertia(fn ($p) => $p->component('notifications')
            ->where('unreadCount', 3)->has('notices.data', 3)
            ->where('notices.data', fn ($rows) => collect($rows)->pluck('url')->sort()->values()->all() === ['/projects/CRM/ticket/CRM-1', '/projects/CRM/ticket/CRM-2', '/projects/CRM/ticket/CRM-3']));

        $first = $qa->notifications()->latest()->firstOrFail();
        $this->postJson('/notifications/read', ['id' => $first->id])->assertOk()->assertJsonPath('data.unread', 2);
        $this->get('/notifications/all?filter=unread')->assertInertia(fn ($p) => $p->where('filter', 'unread')->has('notices.data', 2));
        $this->get('/notifications/all?filter=khac')->assertSessionHasErrors('filter');

        // người khác không thấy thông báo của QA
        $this->actingAs(User::factory()->create())->get('/notifications/all')->assertInertia(fn ($p) => $p->has('notices.data', 0));
    }

    public function test_opening_the_ticket_marks_its_notices_read_and_deleted_items_do_not_count()
    {
        $project = $this->project();
        $pm = $this->member($project, ['project_manager']);
        $qa = $this->member($project, ['qa']);
        $tickets = app(WorkItemService::class);
        $one = $tickets->create($project, $pm, ['type' => 'task', 'title' => 'Một', 'assignee_id' => $qa->id]);
        $two = $tickets->create($project, $pm, ['type' => 'task', 'title' => 'Hai', 'assignee_id' => $qa->id]);

        $this->actingAs($qa)->getJson('/notifications')->assertJsonPath('data.unread', 2);

        // mở thẳng trang ticket (từ link trong Telegram / email): thông báo của ticket đó thành đã đọc
        $this->get("/projects/CRM/ticket/CRM-{$one->number}")->assertOk()->assertInertia(fn ($p) => $p->where('unread', 1));

        // ticket còn lại bị xoá: chuông không báo số mà mở ra trống
        $two->trashWithSubtasks($pm);
        $this->getJson('/notifications')->assertJsonPath('data.unread', 0)->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.key', "CRM-{$one->number}")->assertJsonPath('data.items.0.read', true);
        $this->assertSame(0, $qa->unreadNotifications()->count());
    }
}
