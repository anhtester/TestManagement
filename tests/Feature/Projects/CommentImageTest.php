<?php

namespace Tests\Feature\Projects;

use App\Models\Attachment;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkItem;
use App\Models\WorkItemComment;
use App\WorkItems\WorkItemService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Ảnh dán thẳng vào nội dung comment (người dùng yêu cầu 22-12-2026) */
class CommentImageTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private Project $project;

    private User $qa;

    private WorkItem $ticket;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->project = $this->project();
        $this->qa = $this->member($this->project, ['qa']);
        $this->ticket = app(WorkItemService::class)->create($this->project, $this->qa, ['type' => 'task', 'title' => 'Việc']);
    }

    /** @return list<array<string, mixed>> */
    private function comments(): array
    {
        return $this->get("/projects/CRM/ticket/CRM-{$this->ticket->number}")->assertOk()->viewData('page')['props']['comments']['items'];
    }

    public function test_pasted_image_sits_in_the_comment_and_keeps_working_after_edit()
    {
        $this->actingAs($this->qa)->post("/projects/CRM/ticket/CRM-{$this->ticket->number}/comments", [
            'body' => "Lỗi ở đây\n\n![man-hinh.png](attachment-file:1)",
            'files' => [UploadedFile::fake()->createWithContent('log.txt', 'dòng 1'), UploadedFile::fake()->image('man-hinh.png', 40, 30)],
        ])->assertSessionHasNoErrors();

        $image = Attachment::query()->where('original_name', 'man-hinh.png')->sole();
        $comment = WorkItemComment::sole();
        $this->assertSame("Lỗi ở đây\n\n![man-hinh.png](attachment:{$image->id})", $comment->body);

        // hiện bằng URL ký; ảnh không lặp lại ở danh sách đính kèm, file log thì vẫn có
        $shown = $this->comments()[0];
        $this->assertMatchesRegularExpression("#\\]\\(/projects/CRM/attachments/{$image->id}\\?expires=\\d+&signature=[0-9a-f]+\\)#", $shown['body']);
        $this->assertSame(['log.txt'], array_column($shown['attachments'], 'name'));
        $url = preg_replace('#^.*\]\((/projects/[^)]+)\).*$#s', '$1', $shown['body']);
        $this->get($url)->assertOk();

        // sửa comment: trình soạn thảo gửi lại URL ký, lưu về tham chiếu gốc
        $this->patch("/projects/CRM/comments/{$comment->id}", ['body' => str_replace('Lỗi ở đây', 'Lỗi ở nút Lưu', $shown['body'])])->assertSessionHasNoErrors();
        $this->assertSame("Lỗi ở nút Lưu\n\n![man-hinh.png](attachment:{$image->id})", $comment->refresh()->body);
    }

    public function test_reference_to_someone_elses_file_does_not_show()
    {
        $this->actingAs($this->qa)->post("/projects/CRM/ticket/CRM-{$this->ticket->number}/attachments", ['files' => [UploadedFile::fake()->image('khac.png', 20, 20)]]);
        $other = Attachment::sole();
        $this->post("/projects/CRM/ticket/CRM-{$this->ticket->number}/comments", ['body' => "![x](attachment:{$other->id})"])->assertSessionHasNoErrors();
        $this->assertSame('![x](#)', $this->comments()[0]['body']);
    }

    public function test_replies_stay_two_levels_and_old_threads_load_on_demand()
    {
        $this->actingAs($this->qa);
        $url = "/projects/CRM/ticket/CRM-{$this->ticket->number}/comments";
        $this->post($url, ['body' => 'Cha'])->assertSessionHasNoErrors();
        $root = WorkItemComment::sole();
        $this->post($url, ['body' => 'Con', 'parent_id' => $root->id])->assertSessionHasNoErrors();
        $child = WorkItemComment::query()->latest('id')->firstOrFail();
        // trả lời một trả lời: vẫn vào luồng của comment cha
        $this->post($url, ['body' => 'Cháu', 'parent_id' => $child->id])->assertSessionHasNoErrors();
        $this->assertSame([null, $root->id, $root->id], WorkItemComment::query()->orderBy('id')->pluck('parent_id')->all());

        // comment của ticket khác không làm cha được
        $other = app(WorkItemService::class)->create($this->project, $this->qa, ['type' => 'task', 'title' => 'Khác']);
        $this->post("/projects/CRM/ticket/CRM-{$other->number}/comments", ['body' => 'x', 'parent_id' => $root->id])->assertNotFound();

        // người viết comment cha nhận thông báo khi có trả lời
        $pm = $this->member($this->project, ['project_manager']);
        $this->actingAs($pm)->post($url, ['body' => 'Cha 2'])->assertSessionHasNoErrors();
        $pmRoot = WorkItemComment::query()->latest('id')->firstOrFail();
        $this->actingAs($this->qa)->post($url, ['body' => 'Trả lời PM', 'parent_id' => $pmRoot->id]);
        $this->assertSame(1, $pm->notifications()->count());

        // nhiều luồng: chỉ gửi 10 luồng mới nhất, ?comments=all mới gửi hết
        foreach (range(1, 10) as $i) {
            $this->post($url, ['body' => "Luồng {$i}"]);
        }
        $page = $this->get("/projects/CRM/ticket/CRM-{$this->ticket->number}")->viewData('page')['props']['comments'];
        $this->assertSame([15, 2], [$page['total'], $page['hidden']]);
        $this->assertNotContains('Cha', array_column($page['items'], 'body'));
        $all = $this->get("/projects/CRM/ticket/CRM-{$this->ticket->number}?comments=all")->viewData('page')['props']['comments'];
        $this->assertSame([15, 0], [count($all['items']), $all['hidden']]);
    }
}
