<?php

namespace Tests\Feature\Projects;

use App\Ingest\AssetEditor;
use App\Models\Label;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\User;
use App\Models\WorkItem;
use App\WorkItems\WorkItemService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Sửa hàng loạt requirement và ticket (đợt 4) */
class BulkEditTest extends TestCase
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

    public function test_requirements_change_status_and_story_and_undo_as_one_batch()
    {
        $module = $this->project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập']);
        foreach (['Một', 'Hai'] as $title) {
            app(AssetEditor::class)->create($this->project, $this->pm, $module, 'requirement', ['title' => $title, 'status' => 'active']);
        }
        $keys = Requirement::orderBy('id')->pluck('req_id')->all();

        $this->actingAs($this->pm)->post('/projects/CRM/requirements/bulk', ['keys' => $keys, 'action' => 'status', 'value' => 'changed'])->assertSessionHasNoErrors();
        $this->assertSame(['changed', 'changed'], Requirement::orderBy('id')->get()->map(fn ($r) => $r->status->value)->all());
        $this->post((string) session('inertia.flash_data.toast.undo.url'))->assertRedirect();
        $this->assertSame(['active', 'active'], Requirement::orderBy('id')->get()->map(fn ($r) => $r->status->value)->all());

        $story = app(WorkItemService::class)->create($this->project, $this->pm, ['type' => 'story', 'title' => 'Đăng nhập']);
        $this->post('/projects/CRM/requirements/bulk', ['keys' => $keys, 'action' => 'story', 'value' => $story->id])->assertSessionHasNoErrors();
        $this->assertSame([$story->id, $story->id], Requirement::orderBy('id')->pluck('story_id')->all());
        $this->post('/projects/CRM/requirements/bulk', ['keys' => [$keys[0]], 'action' => 'story', 'value' => null]);
        $this->assertNull(Requirement::orderBy('id')->first()?->story_id);

        $this->post('/projects/CRM/requirements/bulk', ['keys' => $keys, 'action' => 'delete'])->assertSessionHasNoErrors();
        $this->assertSame(0, Requirement::count());

        $this->actingAs($this->member($this->project, ['developer']))->post('/projects/CRM/requirements/bulk', ['keys' => $keys, 'action' => 'status', 'value' => 'active'])->assertForbidden();
    }

    public function test_tickets_change_together_and_items_without_permission_are_skipped()
    {
        $tickets = app(WorkItemService::class);
        $task = $tickets->create($this->project, $this->pm, ['type' => 'task', 'title' => 'Việc']);
        $story = $tickets->create($this->project, $this->pm, ['type' => 'story', 'title' => 'Story']);
        $qa = $this->member($this->project, ['qa']);
        $label = Label::create(['project_id' => $this->project->id, 'name' => 'Gấp', 'color' => 'red']);
        $numbers = [$task->number, $story->number];

        $this->actingAs($this->pm)->post('/projects/CRM/tickets/bulk', ['keys' => $numbers, 'action' => 'assignee', 'value' => $qa->id])->assertSessionHasNoErrors();
        $this->assertSame([$qa->id, $qa->id], WorkItem::orderBy('id')->pluck('assignee_id')->all());
        $this->post('/projects/CRM/tickets/bulk', ['keys' => $numbers, 'action' => 'add_label', 'value' => $label->id]);
        $this->assertSame(2, $label->workItems()->count());
        $this->post('/projects/CRM/tickets/bulk', ['keys' => $numbers, 'action' => 'status', 'value' => 'in_progress'])->assertSessionHasNoErrors();
        $this->assertSame(['in_progress', 'in_progress'], WorkItem::orderBy('id')->pluck('status')->all());
        $this->post('/projects/CRM/tickets/bulk', ['keys' => $numbers, 'action' => 'remove_label', 'value' => $label->id]);
        $this->assertSame(0, $label->workItems()->count());

        // theo dõi, bỏ theo dõi: ai xem được cũng làm được
        $this->actingAs($qa)->post('/projects/CRM/tickets/bulk', ['keys' => $numbers, 'action' => 'watch'])->assertSessionHasNoErrors();
        $this->assertTrue($story->watchers()->whereKey($qa->id)->exists());
        $this->post('/projects/CRM/tickets/bulk', ['keys' => $numbers, 'action' => 'unwatch'])->assertSessionHasNoErrors();
        $this->assertFalse($story->watchers()->whereKey($qa->id)->exists());

        // QA không sửa được Story của PM: bỏ qua và báo lại, Task vẫn đổi
        $this->actingAs($qa)->post('/projects/CRM/tickets/bulk', ['keys' => $numbers, 'action' => 'priority', 'value' => 'high'])->assertSessionHasNoErrors();
        $this->assertSame('warning', session('inertia.flash_data.toast.type'));
        $this->assertStringContainsString("CRM-{$story->number}", (string) session('inertia.flash_data.toast.message'));

        $this->actingAs($this->pm)->post('/projects/CRM/tickets/bulk', ['keys' => $numbers, 'action' => 'delete'])->assertSessionHasNoErrors();
        $this->assertSame(0, WorkItem::count());
        $this->post('/projects/CRM/tickets/bulk', ['keys' => $numbers, 'action' => 'status', 'value' => 'khong-co'])->assertSessionHasErrors('value');
    }

    public function test_select_all_returns_every_filtered_item_only_when_asked()
    {
        $service = app(WorkItemService::class);

        foreach (range(1, 60) as $i) {
            $service->create($this->project, $this->pm, ['type' => $i <= 55 ? 'task' : 'story', 'title' => "Việc {$i}"]);
        }

        $this->actingAs($this->pm)->get('/projects/CRM/tickets/list?type=task&page=2')->assertInertia(fn ($p) => $p->missing('allKeys')
            ->reloadOnly('allKeys', fn ($r) => $r->has('allKeys', 55)));

        $cases = \App\Models\TestCase::query()->where('project_id', $this->project->id)->pluck('tc_id')->sort()->values()->all();
        $this->get('/projects/CRM/test-cases?page=2')->assertInertia(fn ($p) => $p->missing('allKeys')
            ->reloadOnly('allKeys', fn ($r) => $r->where('allKeys', fn ($keys) => collect($keys)->sort()->values()->all() === $cases)));
        $this->get('/projects/CRM/requirements')->assertInertia(fn ($p) => $p->missing('allKeys')
            ->reloadOnly('allKeys', fn ($r) => $r->has('allKeys', Requirement::count())));
    }
}
