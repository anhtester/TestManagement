<?php

namespace Tests\Feature\Projects;

use App\Models\Attachment;
use App\Models\ChangeRequest;
use App\Models\ChangeRequestCase;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\TestCase as TestCaseModel;
use App\Models\TestRun;
use App\Models\User;
use App\Models\WorkItem;
use App\TestRuns\TestRunService;
use App\WorkItems\WorkItemService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Lỗi tìm thấy khi rà thêm, sửa, xoá, tìm và lọc ngày 23-12-2026: giữ để không quay lại. */
class BugSweepTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private Project $project;

    private User $pm;

    private User $qa;

    private int $moduleId;

    /** @var list<TestCaseModel> */
    private array $cases = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->project = $this->project();
        $this->pm = $this->member($this->project, ['project_manager']);
        $this->qa = $this->member($this->project, ['qa']);
        $this->moduleId = $this->project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập'])->id;

        foreach ([1, 2] as $n) {
            $case = new TestCaseModel(['project_id' => $this->project->id, 'module_id' => $this->moduleId]);
            $case->applyVersioned(['tc_id' => "CRM_LOGIN_TC_00{$n}", 'platform' => 'web', 'scenario' => "Kịch bản {$n}"], 'upload');
            $this->cases[] = $case;
        }
    }

    private function newRun(): TestRun
    {
        return app(TestRunService::class)->create($this->project, $this->qa, ['name' => 'Smoke', 'platform' => 'web'], [$this->cases[0]->id, $this->cases[1]->id]);
    }

    /** @param  array<string, mixed>  $data */
    private function ticket(array $data): WorkItem
    {
        return app(WorkItemService::class)->create($this->project, $this->qa, $data);
    }

    public function test_editing_a_change_request_keeps_items_already_resolved()
    {
        foreach (['1', '2'] as $n) {
            (new Requirement(['project_id' => $this->project->id, 'module_id' => $this->moduleId]))->applyVersioned(['req_id' => "REQ-LOGIN-{$n}", 'title' => "Yêu cầu {$n}"], 'upload');
            $this->cases[(int) $n - 1]->requirements()->sync(Requirement::where('req_id', "REQ-LOGIN-{$n}")->pluck('id'));
        }

        $data = ['code' => 'CRM-9', 'title' => 'Đổi', 'module_id' => $this->moduleId, 'requirements' => ['REQ-LOGIN-1' => 'changed', 'REQ-LOGIN-2' => 'changed']];
        $this->actingAs($this->qa)->post('/projects/CRM/requirements/change-requests', $data)->assertSessionHasNoErrors();
        $done = ChangeRequestCase::where('tc_key', 'CRM_LOGIN_TC_002')->sole();
        $change = ChangeRequest::sole();
        $this->post("/projects/CRM/requirements/change-requests/{$change->id}/resolve", ['items' => [$done->id], 'status' => 'done']);

        $this->patch("/projects/CRM/requirements/change-requests/{$change->id}", [...$data, 'requirements' => ['REQ-LOGIN-1' => 'changed']])->assertSessionHasNoErrors();
        $this->assertSame('done', ChangeRequestCase::where('tc_key', 'CRM_LOGIN_TC_002')->sole()->status);
    }

    public function test_removing_a_case_from_a_run_deletes_its_evidence_files()
    {
        $run = $this->newRun();
        $result = $run->results()->where('test_case_id', $this->cases[0]->id)->sole();
        Storage::disk('local')->put('projects/evidence.txt', 'x');
        Attachment::create(['project_id' => $this->project->id, 'attachable_type' => $result->getMorphClass(), 'attachable_id' => $result->id,
            'path' => 'projects/evidence.txt', 'original_name' => 'evidence.txt', 'mime' => 'text/plain', 'size' => 1]);

        $this->actingAs($this->qa)->delete("/projects/CRM/run/CRM-R1/results/{$result->id}")->assertSessionHasNoErrors();
        $this->assertSame(0, Attachment::withTrashed()->count());
        Storage::disk('local')->assertMissing('projects/evidence.txt');
    }

    public function test_a_run_cannot_take_a_module_of_another_project()
    {
        $this->newRun();
        $other = $this->project('BK')->modules()->create(['prefix' => 'PAY', 'name' => 'Thanh toán']);

        $this->actingAs($this->qa)->patch('/projects/CRM/run/CRM-R1', ['name' => 'Smoke', 'module_id' => $other->id])->assertSessionHasErrors('module_id');
        $this->assertNull(TestRun::sole()->module_id);
    }

    public function test_bulk_restore_takes_a_parent_ticket_and_its_subtask_in_any_order()
    {
        $parent = $this->ticket(['type' => 'task', 'title' => 'Cha']);
        $child = $this->ticket(['type' => 'subtask', 'title' => 'Con', 'parent_id' => $parent->id]);
        $parent->trashWithSubtasks($this->qa);

        $this->actingAs($this->qa)->post('/projects/CRM/trash/restore', ['items' => [['type' => 'work_item', 'id' => $child->id], ['type' => 'work_item', 'id' => $parent->id]]])
            ->assertRedirect()->assertSessionHas('inertia.flash_data.toast.type', 'success');
        $this->assertSame([false, false], [$parent->refresh()->trashed(), $child->refresh()->trashed()]);
    }

    public function test_backlog_keeps_a_subtask_under_the_epic_of_its_parent()
    {
        $epic = $this->ticket(['type' => 'epic', 'title' => 'Epic']);
        $story = $this->ticket(['type' => 'story', 'title' => 'Story', 'parent_id' => $epic->id]);
        $this->ticket(['type' => 'subtask', 'title' => 'Con', 'parent_id' => $story->id]);

        // lọc chỉ còn Subtask: thẻ cha không có trong danh sách vẫn biết Epic
        $this->actingAs($this->qa)->get('/projects/CRM/tickets/backlog?type=subtask')
            ->assertInertia(fn ($p) => $p->has('cards', 1)->where('cards.0.epic', $epic->id));
    }

    public function test_release_scope_filter_matches_the_bugs_of_the_report()
    {
        $other = $this->project->modules()->create(['prefix' => 'PAY', 'name' => 'Thanh toán']);
        $this->ticket(['type' => 'bug', 'title' => 'Trong phạm vi', 'module_id' => $this->moduleId]);
        $this->ticket(['type' => 'bug', 'title' => 'Ngoài phạm vi', 'module_id' => $other->id]);
        Milestone::create(['project_id' => $this->project->id, 'slug' => 'r1', 'name' => 'R1', 'scope' => [['module_id' => $this->moduleId, 'platform' => 'web']]]);

        $this->actingAs($this->qa)->get('/projects/CRM/tickets/list?type=bug&state=open&release=r1')
            ->assertInertia(fn ($p) => $p->where('items.total', 1)->where('items.data.0.title', 'Trong phạm vi'));
    }

    public function test_unticking_finish_reopens_a_finished_milestone()
    {
        $milestone = Milestone::create(['project_id' => $this->project->id, 'slug' => 'r1', 'name' => 'R1', 'status' => 'done']);

        $this->actingAs($this->pm)->post('/projects/CRM/plans/r1/decision', ['decision' => null, 'note' => null, 'finish' => false])->assertSessionHasNoErrors();
        $this->assertSame('active', $milestone->refresh()->status);
    }

    public function test_user_search_ignores_accents_and_takes_wildcards_literally()
    {
        User::factory()->create(['name' => 'Đặng Thử', 'email' => 'dang@example.com']);
        $names = fn (string $q) => collect($this->actingAs($this->admin())->get('/admin/users?q='.rawurlencode($q))->inertiaProps('users'))->pluck('name')->all();

        $this->assertSame(['Đặng Thử'], $names('dang thu'));
        $this->assertSame([], $names('%'));
    }

    public function test_audit_search_takes_wildcards_literally_and_ignores_case_in_the_details()
    {
        activity('test')->event('updated')->withProperties(['name' => 'Alpha'])->log('updated');
        $admin = $this->admin();
        $total = fn (string $q) => $this->actingAs($admin)->get('/admin/audit?q='.rawurlencode($q))->inertiaProps('logs.total');

        $this->assertSame(1, $total('ALPHA'));
        $this->assertSame(0, $total('Al_ha'));
    }

    public function test_notification_pages_count_only_notices_that_still_show()
    {
        $dev = $this->member($this->project, ['developer']);
        $tickets = array_map(fn (int $n) => $this->ticket(['type' => 'task', 'title' => "Việc {$n}", 'assignee_id' => $dev->id]), range(1, 33));

        foreach (array_slice($tickets, 2) as $ticket) {
            $ticket->trashWithSubtasks($this->qa);
        }

        $this->actingAs($dev)->get('/notifications/all?page=2')
            ->assertInertia(fn ($p) => $p->where('notices.total', 2)->where('notices.current_page', 1)->has('notices.data', 2));
    }

    public function test_removing_the_last_manager_shows_a_message_instead_of_an_error_page()
    {
        $this->actingAs($this->admin())->from('/projects/CRM/members')->delete("/projects/CRM/members/{$this->pm->id}")
            ->assertRedirect('/projects/CRM/members')->assertSessionHas('inertia.flash_data.toast.type', 'error');
        $this->assertTrue($this->pm->refresh()->isMemberOf($this->project));
    }

    public function test_a_list_page_past_the_end_shows_the_last_page()
    {
        $this->actingAs($this->qa)->get('/projects/CRM/test-cases?page=9')
            ->assertInertia(fn ($p) => $p->where('items.current_page', 1)->has('items.data', 2));
    }
}
