<?php

namespace Tests\Feature\Projects;

use App\Models\Project;
use App\Models\TicketType;
use App\Models\User;
use App\Models\WorkItem;
use App\WorkItems\TicketTypes;
use App\WorkItems\WorkItemService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Loại ticket dự án tự thêm, và sửa nhanh từ menu của thẻ (người dùng yêu cầu 25-12-2026). */
class TicketTypeTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private const IDEA = ['name' => 'Cải tiến', 'description' => 'Làm tốt hơn thứ đang có', 'icon' => 'lightbulb', 'color' => 'amber'];

    private Project $project;

    private User $pm;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = $this->project();
        $this->pm = $this->member($this->project, ['project_manager']);
    }

    private function type(): TicketType
    {
        return TicketTypes::for($this->project)->add(self::IDEA, $this->pm);
    }

    /** @param  array<string, mixed>  $data */
    private function ticket(string $type, array $data = []): WorkItem
    {
        return app(WorkItemService::class)->create($this->project, $this->pm, ['type' => $type, 'title' => "Ticket {$type}", ...$data]);
    }

    public function test_manager_adds_edits_and_deletes_a_type()
    {
        $this->actingAs($this->pm);
        $this->post('/projects/CRM/ticket-types', self::IDEA)->assertSessionHasNoErrors();
        $type = TicketType::query()->sole();
        $this->assertSame('cai_tien', $type->key);

        // trùng tên, trùng tên gọi khác của loại sẵn có, icon lạ, tên không có chữ
        $this->post('/projects/CRM/ticket-types', [...self::IDEA, 'name' => 'cai tien'])->assertSessionHasErrors('name');
        $this->post('/projects/CRM/ticket-types', [...self::IDEA, 'name' => 'Công việc'])->assertSessionHasErrors('name');
        $this->post('/projects/CRM/ticket-types', [...self::IDEA, 'name' => 'Khác', 'icon' => 'nope'])->assertSessionHasErrors('icon');
        $this->post('/projects/CRM/ticket-types', [...self::IDEA, 'name' => '!!!'])->assertSessionHasErrors('name');

        $this->patch("/projects/CRM/ticket-types/{$type->id}", [...self::IDEA, 'name' => 'Nâng cấp', 'color' => '#1e88e5'])->assertSessionHasNoErrors();
        $this->assertSame(['cai_tien', 'Nâng cấp', '#1E88E5'], array_values($type->fresh()->only(['key', 'name', 'color'])));

        $this->post('/projects/CRM/tickets', ['type' => 'cai_tien', 'title' => 'Nhanh hơn'])->assertSessionHasNoErrors();
        $item = WorkItem::query()->sole();
        $this->assertSame(['task', 'cai_tien'], [$item->type->value, $item->custom_type]);
        $this->delete("/projects/CRM/ticket-types/{$type->id}")->assertSessionHasNoErrors();
        $this->assertSame('task', $item->fresh()->typeKey());
        $this->assertSame(['type_created', 'type_updated', 'type_deleted'], $this->events($this->project));
    }

    /** @return list<string> */
    private function events(Project $project): array
    {
        return Activity::query()->where('log_name', 'project')->where('event', 'like', 'type_%')->orderBy('id')->pluck('event')->all();
    }

    public function test_only_module_managers_change_types_and_only_in_their_project()
    {
        $type = $this->type();
        $this->actingAs($this->member($this->project, ['qa']))->post('/projects/CRM/ticket-types', self::IDEA)->assertForbidden();
        $other = $this->project('SHOP');
        $this->actingAs($this->member($other, ['project_manager']))->delete("/projects/SHOP/ticket-types/{$type->id}")->assertNotFound();
        $this->post('/projects/SHOP/tickets', ['type' => 'cai_tien', 'title' => 'x'])->assertSessionHasErrors('type');
    }

    public function test_board_list_and_filter_know_the_type()
    {
        $this->type();
        $idea = $this->ticket('cai_tien');
        $task = $this->ticket('task');
        $this->ticket('subtask', ['parent_id' => $idea->id]);
        $this->actingAs($this->pm)->get('/projects/CRM/tickets')->assertInertia(fn ($page) => $page
            ->where('ticketTypes.0.name', 'Cải tiến')->where('ticketTypes.0.count', 1)->where('creatable', ['epic', 'story', 'task', 'subtask', 'bug', 'cai_tien'])
            ->where('columns.0.cards.0.type', 'cai_tien')->where('columns.0.cards.2.parent.type', 'cai_tien'));
        $this->get('/projects/CRM/tickets/list?type=cai_tien')->assertInertia(fn ($page) => $page->has('items.data', 1)->where('items.data.0.number', $idea->number));
        $this->get('/projects/CRM/tickets/list?type=task')->assertInertia(fn ($page) => $page->has('items.data', 1)->where('items.data.0.number', $task->number));
        $this->get('/projects/CRM/tickets/list?type=khong_co')->assertSessionHasErrors('type');
    }

    public function test_task_and_own_types_swap_but_other_types_stay()
    {
        $this->type();
        $task = $this->ticket('task');
        $bug = $this->ticket('bug');
        $this->actingAs($this->pm)->patch("/projects/CRM/ticket/{$task->key()}", ['type' => 'cai_tien'])->assertSessionHasNoErrors();
        $this->assertSame('cai_tien', $task->fresh()->typeKey());
        $this->patch("/projects/CRM/ticket/{$task->key()}", ['type' => 'task'])->assertSessionHasNoErrors();
        $this->assertNull($task->fresh()->custom_type);
        $this->patch("/projects/CRM/ticket/{$task->key()}", ['type' => 'bug'])->assertSessionHasErrors('type');
        $this->patch("/projects/CRM/ticket/{$bug->key()}", ['type' => 'cai_tien'])->assertSessionHasErrors('type');
    }

    public function test_names_are_matched_or_added()
    {
        $this->type();
        $types = fn () => TicketTypes::for($this->project);
        $this->assertSame(['cai_tien', 'story', 'bug', 'subtask', 'task'], array_map(fn ($n) => $types()->resolve($n), ['CAI  TIEN', 'User Story', 'Lỗi', 'Sub-task', 'Nhiệm vụ']));
        $this->assertNull($types()->resolve('Thiết kế'));

        $this->assertSame(['key' => 'thiet_ke', 'added' => true, 'missed' => null], $types()->ensure('Thiết kế', $this->pm));
        $this->assertSame(['palette', 'pink'], array_values($types()->get('thiet_ke')->only(['icon', 'color'])));
        $this->assertSame('permission', $types()->ensure('Nghiên cứu', $this->member($this->project, ['qa']))['missed']);

        foreach (range(3, TicketTypes::MAX) as $n) {
            $types()->ensure("Loại số {$n}", $this->pm);
        }

        $this->assertSame(['key' => 'task', 'added' => false, 'missed' => 'limit'], $types()->ensure('Thừa', $this->pm));
    }

    public function test_every_icon_has_a_picture_and_a_name()
    {
        preg_match_all("/^    '?([a-z-]+)'?: [A-Z]/m", (string) file_get_contents(resource_path('js/lib/ticket-icons.ts')), $found);
        $this->assertEqualsCanonicalizing(TicketType::ICONS, $found[1]);

        foreach (['vi', 'en'] as $locale) {
            $words = json_decode((string) file_get_contents(lang_path("{$locale}.json")), true);
            $this->assertSame([], array_values(array_filter(TicketType::ICONS, fn (string $icon) => ! isset($words["tickets.icon.{$icon}"]))));
        }
    }

    public function test_card_carries_what_its_menu_needs()
    {
        $item = $this->ticket('task');
        $watching = fn (User $user, bool $yes, bool $can) => $this->actingAs($user)->get('/projects/CRM/tickets')->assertInertia(fn ($page) => $page
            ->where('columns.0.cards.0.watching', $yes)->where('columns.0.cards.0.can', ['edit' => $can, 'delete' => $can, 'watch' => true]));
        $watching($this->pm, true, true);
        $watching($this->member($this->project, ['qa']), false, false);

        // xoá từ thẻ thì ở lại trang đang xem
        $this->actingAs($this->pm)->from('/projects/CRM/tickets/backlog')->delete("/projects/CRM/ticket/{$item->key()}", ['stay' => true])->assertRedirect('/projects/CRM/tickets/backlog');
        $this->assertSoftDeleted($item);
    }
}
