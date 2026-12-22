<?php

namespace Tests\Feature\Projects;

use App\Enums\ReviewStatus;
use App\Models\IngestBatch;
use App\Models\Milestone;
use App\Models\ModuleNote;
use App\Models\Project;
use App\Models\TestCase as TestCaseModel;
use App\Models\User;
use App\Models\WorkItem;
use App\Notify\NoticePresenter;
use App\WorkItems\WorkItemService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Duyệt lại khi nội dung đổi, từ chối bug do AI mở, mốc release của ticket, người trả lời AMB, báo lô chờ duyệt. */
class ReviewTriageTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private Project $project;

    private User $pm;

    private User $qa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = $this->project();
        $this->pm = $this->member($this->project, ['project_manager']);
        $this->qa = $this->member($this->project, ['qa']);
        $this->project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập', 'folder' => 'login']);
    }

    private function newCase(): TestCaseModel
    {
        $this->actingAs($this->qa)->post('/projects/CRM/test-cases', ['module' => 'LOGIN', 'platform' => 'web', 'scenario' => 'Đăng nhập đúng', 'expected_result' => 'Vào trang chủ'])
            ->assertSessionHasNoErrors();

        return TestCaseModel::query()->sole();
    }

    /** @param  array<string, mixed>  $data */
    private function edit(array $data): void
    {
        $this->actingAs($this->qa)->patch('/projects/CRM/test-cases/CRM_LOGIN_TC_001', ['platform' => 'web', 'scenario' => 'Đăng nhập đúng', 'expected_result' => 'Vào trang chủ', ...$data])
            ->assertSessionHasNoErrors();
    }

    public function test_changing_an_approved_test_case_sends_it_back_to_review()
    {
        $case = $this->newCase();
        $url = '/projects/CRM/test-cases/CRM_LOGIN_TC_001';
        $this->actingAs($this->pm)->patch("{$url}/review", ['review_status' => 'approved'])->assertSessionHasNoErrors();
        $this->assertSame([ReviewStatus::Approved, 1, $this->pm->id], [$case->refresh()->review_status, $case->approved_version, $case->reviewed_by]);

        // tag, priority không phải điều người duyệt đã đọc
        $this->edit(['tags' => ['@Smoke'], 'priority' => 'high']);
        $this->assertSame([ReviewStatus::Approved, 2], [$case->refresh()->review_status, $case->version]);

        $this->edit(['tags' => ['@Smoke'], 'priority' => 'high', 'expected_result' => 'Vào trang khác']);
        $this->assertSame([ReviewStatus::InReview, 1, 3], [$case->refresh()->review_status, $case->approved_version, $case->version]);
        $this->actingAs($this->pm)->get('/projects/CRM/test-cases?open=CRM_LOGIN_TC_001')->assertInertia(fn ($p) => $p
            ->where('item.review.by', $this->pm->name)->where('item.review.approved_version', 1));

        // hoàn tác lô vừa sửa: nội dung lại đúng bản đã duyệt
        $this->actingAs($this->pm)->post('/projects/CRM/imports/'.IngestBatch::query()->latest('id')->firstOrFail()->code.'/revert')->assertRedirect();
        $this->assertSame([ReviewStatus::Approved, 'Vào trang chủ'], [$case->refresh()->review_status, $case->expected_result]);
    }

    public function test_returning_to_draft_keeps_the_reason_until_the_next_review()
    {
        $case = $this->newCase();
        $url = '/projects/CRM/test-cases/CRM_LOGIN_TC_001/review';
        $this->actingAs($this->pm)->patch($url, ['review_status' => 'draft', 'note' => 'Thiếu bước nhập OTP'])->assertSessionHasNoErrors();
        $this->assertSame('Thiếu bước nhập OTP', $case->refresh()->review_note);
        $this->patch($url, ['review_status' => 'draft', 'note' => 'AKIAABCDEFGHIJKLMNOP'])->assertSessionHasErrors('note');
        $this->patch($url, ['review_status' => 'approved'])->assertSessionHasNoErrors();
        $this->assertNull($case->refresh()->review_note);
    }

    public function test_an_ai_bug_can_be_rejected_with_a_reason()
    {
        $bug = app(WorkItemService::class)->create($this->project, $this->qa, ['type' => 'bug', 'title' => 'Trang trắng'], origin: ['source' => 'ai']);
        $url = "/projects/CRM/ticket/{$bug->key()}";
        $this->actingAs($this->member($this->project, ['ba']))->post("{$url}/reject", ['reason' => 'x'])->assertForbidden();
        $this->actingAs($this->pm)->post("{$url}/reject", [])->assertSessionHasErrors('reason');
        $this->post("{$url}/reject", ['reason' => 'Máy test mất mạng'])->assertSessionHasNoErrors();

        $bug->refresh();
        $this->assertSame(['done', 'not_a_bug', 'Máy test mất mạng'], [$bug->status, $bug->bug->resolution->value, $bug->comments()->sole()->body]);
        $this->get('/projects/CRM/tickets/list?confirm=waiting')->assertInertia(fn ($p) => $p->where('items.total', 0));
        $this->get('/projects/CRM/tickets/list?state=closed')->assertInertia(fn ($p) => $p->where('items.total', 1)->where('items.data.0.unconfirmed', false));
    }

    public function test_tickets_belong_to_a_release_milestone()
    {
        $milestone = Milestone::create(['project_id' => $this->project->id, 'slug' => 'r1', 'name' => 'Release 1', 'status' => 'active', 'created_by' => $this->pm->id]);
        $other = Milestone::create(['project_id' => $this->project('ERP')->id, 'slug' => 'x', 'name' => 'X', 'status' => 'active', 'created_by' => $this->pm->id]);
        $this->actingAs($this->pm)->post('/projects/CRM/tickets', ['type' => 'task', 'title' => 'A', 'milestone_id' => $milestone->id])->assertSessionHasNoErrors();
        $this->post('/projects/CRM/tickets', ['type' => 'task', 'title' => 'B', 'milestone_id' => $other->id])->assertSessionHasErrors('milestone_id');
        $this->post('/projects/CRM/tickets', ['type' => 'bug', 'title' => 'C'])->assertSessionHasNoErrors();

        $this->get('/projects/CRM/tickets/list?milestone=r1')->assertInertia(fn ($p) => $p->where('items.total', 1)->where('items.data.0.title', 'A'));
        $this->get('/projects/CRM/tickets/list?milestone=none')->assertInertia(fn ($p) => $p->where('items.total', 1)->where('items.data.0.title', 'C'));
        $this->post('/projects/CRM/tickets/bulk', ['action' => 'milestone', 'keys' => [2], 'value' => $milestone->id])->assertSessionHasNoErrors();
        $this->get('/projects/CRM/plans/r1')->assertInertia(fn ($p) => $p->where('tickets.total', 2)->where('tickets.open', 2)->where('tickets.items.0.type', 'bug'));
        $this->patch('/projects/CRM/ticket/CRM-1', ['milestone_id' => null])->assertSessionHasNoErrors();
        $this->assertNull(WorkItem::query()->where('number', 1)->sole()->milestone_id);
    }

    public function test_someone_is_asked_to_answer_an_ambiguity()
    {
        $this->actingAs($this->pm)->post('/projects/CRM/assets/ambiguity', ['module' => 'LOGIN', 'question' => 'Khoá sau mấy lần sai?', 'status' => 'open'])->assertSessionHasNoErrors();
        $note = ModuleNote::query()->sole();
        $ba = $this->member($this->project, ['ba']);
        $url = "/projects/CRM/requirements/ambiguities/{$note->code}/assignee";

        $this->patch($url, ['assignee_id' => User::factory()->create()->id])->assertSessionHasErrors('assignee_id');
        $this->patch($url, ['assignee_id' => $ba->id])->assertSessionHasNoErrors();
        $this->patch($url, ['assignee_id' => $ba->id]); // chọn lại đúng người: không báo thêm
        $this->assertSame([$ba->id, 1], [$note->refresh()->assignee_id, $note->version]);

        $notice = NoticePresenter::rows($ba, $ba->notifications()->get())[0];
        $this->assertSame(['note_assigned', $note->code], [$notice['kind'], $notice['key']]);
        $this->actingAs($ba)->get('/projects/CRM/requirements/ambiguities?assignee=me&open='.$note->code)->assertInertia(fn ($p) => $p
            ->where('items.total', 1)->where('item.assignee.id', $ba->id));
        $this->assertSame(0, $ba->unreadNotifications()->count());
        $this->get('/projects/CRM/requirements/ambiguities?assignee=none')->assertInertia(fn ($p) => $p->where('items.total', 0));
    }

    public function test_reviewers_get_one_notice_for_waiting_batches()
    {
        $this->project->update(['review_limits' => ['module_min_rows' => 1]]);
        $token = $this->actingAs($this->qa)->postJson('/projects/CRM/tokens', ['name' => 'Máy', 'agent' => 'claude-code', 'write' => true, 'days' => 30])->json('token');
        $send = function (string $scenario) use ($token) {
            $this->app['auth']->forgetGuards();

            return $this->postJson('/api/v1/projects/CRM/batches', ['test_cases' => [['tc_id' => 'CRM_LOGIN_TC_001', 'platform' => 'web', 'scenario' => $scenario]]], ['Authorization' => "Bearer {$token}"]);
        };
        $send('Gốc')->assertOk();
        $send('Sửa 1')->assertStatus(202);
        $send('Sửa 2')->assertStatus(202);

        $dev = $this->member($this->project, ['developer']);
        $this->assertSame([1, 0], [$this->pm->notifications()->count(), $dev->notifications()->count()]);
        $rows = fn () => NoticePresenter::rows($this->pm, $this->pm->notifications()->get());
        $this->assertSame(['batch_waiting', 2, '/projects/CRM/imports?status=pending_review'], [$rows()[0]['kind'], $rows()[0]['count'], $rows()[0]['url']]);

        IngestBatch::query()->where('status', 'pending_review')->update(['status' => 'rejected']);
        $this->assertSame([], $rows()); // duyệt hết thì thông báo hết việc
    }
}
