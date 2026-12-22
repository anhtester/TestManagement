<?php

namespace Tests\Feature\Projects;

use App\Models\Attachment;
use App\Models\Label;
use App\Models\Project;
use App\Models\TestCase as TestCaseModel;
use App\Models\User;
use App\Models\WorkItem;
use App\Models\WorkItemComment;
use App\WorkItems\WorkItemService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Thùng rác đầy đủ (người dùng yêu cầu 22-12-2026): comment, file, nhãn; phục hồi nhiều mục; nút Hoàn tác. */
class TrashExtrasTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private Project $project;

    private User $pm;

    private User $qa;

    private WorkItem $ticket;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->project = $this->project();
        $this->pm = $this->member($this->project, ['project_manager']);
        $this->qa = $this->member($this->project, ['qa']);
        $this->ticket = app(WorkItemService::class)->create($this->project, $this->qa, ['type' => 'task', 'title' => 'Việc']);
    }

    private function upload(): Attachment
    {
        $this->actingAs($this->qa)->post("/projects/CRM/tickets/CRM-{$this->ticket->number}/attachments", ['files' => [UploadedFile::fake()->createWithContent('log.txt', 'dòng 1')]])->assertSessionHasNoErrors();

        return Attachment::query()->latest('id')->firstOrFail();
    }

    /** @return list<array<string, mixed>> */
    private function trash(User $user): array
    {
        return $this->actingAs($user)->get('/projects/CRM/trash')->assertOk()->viewData('page')['props']['items'];
    }

    public function test_file_goes_to_the_trash_with_undo_and_comes_back()
    {
        $file = $this->upload();
        $this->actingAs($this->qa)->delete("/projects/CRM/attachments/{$file->id}")
            ->assertSessionHas('inertia.flash_data.toast.undo.url', "/projects/CRM/trash/attachment/{$file->id}/restore");
        Storage::disk('local')->assertExists($file->path);
        $this->assertSame(0, $this->ticket->attachments()->count());

        $row = collect($this->trash($this->qa))->firstWhere('type', 'attachment');
        $this->assertSame(['log.txt', true], [$row['key'], $row['can_restore']]);
        $this->assertStringContainsString('CRM-1', (string) $row['title']);

        $this->actingAs($this->qa)->post("/projects/CRM/trash/attachment/{$file->id}/restore")->assertRedirect();
        $this->assertSame(1, $this->ticket->attachments()->count());
    }

    public function test_purge_removes_files_and_items_after_thirty_days()
    {
        $file = $this->upload();
        $this->actingAs($this->qa)->delete("/projects/CRM/attachments/{$file->id}");
        $this->actingAs($this->pm)->post('/projects/CRM/labels', ['name' => 'Gấp', 'color' => 'red']);
        $this->delete('/projects/CRM/labels/'.Label::sole()->id);

        $this->artisan('trash:purge');
        $this->assertSame(1, Attachment::onlyTrashed()->count());
        $this->travel(31)->days();
        $this->artisan('trash:purge')->assertSuccessful();
        Storage::disk('local')->assertMissing($file->path);
        $this->assertSame([0, 0], [Attachment::withTrashed()->count(), Label::withTrashed()->count()]);
    }

    public function test_label_and_comment_come_back_unless_their_place_is_gone()
    {
        $this->actingAs($this->pm)->post('/projects/CRM/labels', ['name' => 'Gấp', 'color' => 'red']);
        $label = Label::sole();
        app(WorkItemService::class)->update($this->ticket, $this->pm, ['labels' => [$label->id]]);
        $this->delete("/projects/CRM/labels/{$label->id}");
        $this->assertSame(0, $this->ticket->labels()->count());

        // tên nhãn đã có người dùng lại thì không phục hồi được, báo rõ
        $this->post('/projects/CRM/labels', ['name' => 'Gấp', 'color' => 'blue'])->assertSessionHasNoErrors();
        $this->assertSame(0, Label::onlyTrashed()->count()); // tạo lại cùng tên: bỏ hẳn bản cũ

        $this->actingAs($this->qa)->post("/projects/CRM/tickets/CRM-{$this->ticket->number}/comments", ['body' => 'Đã xem'])->assertSessionHasNoErrors();
        $comment = WorkItemComment::sole();
        $this->delete("/projects/CRM/comments/{$comment->id}")->assertSessionHasNoErrors();
        $this->ticket->trashWithSubtasks($this->qa);

        $this->actingAs($this->qa)->post("/projects/CRM/trash/comment/{$comment->id}/restore")
            ->assertSessionHas('inertia.flash_data.toast.type', 'error');
        $this->post('/projects/CRM/trash/restore', ['items' => [['type' => 'comment', 'id' => $comment->id], ['type' => 'work_item', 'id' => $this->ticket->id]]])
            ->assertSessionHas('inertia.flash_data.toast.type', 'success');
        $this->assertSame([false, false], [$this->ticket->refresh()->trashed(), $comment->refresh()->trashed()]);
    }

    public function test_bulk_restore_skips_what_the_user_may_not_restore()
    {
        $mine = TestCaseModel::create(['project_id' => $this->project->id, 'module_id' => $this->project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập'])->id, 'tc_id' => 'CRM_LOGIN_TC_001', 'platform' => 'web', 'scenario' => 'A']);
        $mine->moveToTrash($this->qa);
        $theirs = app(WorkItemService::class)->create($this->project, $this->pm, ['type' => 'task', 'title' => 'Của PM']);
        $theirs->trashWithSubtasks($this->pm);

        $this->actingAs($this->qa)->post('/projects/CRM/trash/restore', ['items' => [['type' => 'test_case', 'id' => $mine->id], ['type' => 'work_item', 'id' => $theirs->id]]])
            ->assertSessionHas('inertia.flash_data.toast.type', 'warning');
        $this->assertSame([false, true], [$mine->refresh()->trashed(), $theirs->refresh()->trashed()]);
    }
}
