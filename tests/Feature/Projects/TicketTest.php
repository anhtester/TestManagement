<?php

namespace Tests\Feature\Projects;

use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\Label;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\TestCase as TestCaseModel;
use App\Models\User;
use App\Models\WorkItem;
use App\Models\WorkItemComment;
use App\Models\WorkItemLink;
use App\WorkItems\WorkItemService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Ticket: phân cấp, mã, quyền theo loại, kéo thả, comment, đính kèm, thông báo, thùng rác (docs/PLAN.md mục 4.1, 9.1). */
class TicketTest extends TestCase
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
    private function ticket(string $type = 'task', array $data = [], ?User $by = null): WorkItem
    {
        return app(WorkItemService::class)->create($this->project, $by ?? $this->pm, ['type' => $type, 'title' => "Ticket {$type}", ...$data]);
    }

    public function test_people_to_assign_come_with_role_and_email()
    {
        $qa = $this->member($this->project, ['qa']);

        $this->actingAs($qa)->get('/projects/CRM/tickets')->assertInertia(fn ($page) => $page
            ->where('members', fn ($members) => collect($members)->firstWhere('id', $qa->id) === [
                'id' => $qa->id, 'name' => $qa->name, 'email' => $qa->email, 'avatar' => null, 'roles' => ['qa'],
            ]));
    }

    public function test_keys_count_up_and_hierarchy_is_enforced()
    {
        $this->actingAs($this->pm);
        $this->post('/projects/CRM/tickets', ['type' => 'epic', 'title' => 'Đăng nhập'])->assertRedirect('/projects/CRM/ticket/CRM-1');
        $epic = WorkItem::sole();
        $this->post('/projects/CRM/tickets', ['type' => 'story', 'title' => 'Màn đăng nhập', 'parent_id' => $epic->id, 'priority' => 'high', 'due_date' => '2026-12-31'])->assertRedirect('/projects/CRM/ticket/CRM-2');
        $story = WorkItem::where('number', 2)->sole();
        $this->assertSame([$epic->id, $this->pm->id, 'todo', '2026-12-31'], [$story->parent_id, $story->reporter_id, $story->status, $story->due_date->format('Y-m-d')]);

        // Subtask bắt buộc có cha, cha phải đúng loại; Epic không nằm trong ticket nào
        $this->post('/projects/CRM/tickets', ['type' => 'subtask', 'title' => 'x'])->assertSessionHasErrors('parent_id');
        $this->post('/projects/CRM/tickets', ['type' => 'subtask', 'title' => 'x', 'parent_id' => $epic->id])->assertSessionHasErrors('parent_id');
        $this->post('/projects/CRM/tickets', ['type' => 'epic', 'title' => 'x', 'parent_id' => $epic->id])->assertSessionHasErrors('parent_id');
        $this->post('/projects/CRM/tickets', ['type' => 'task', 'title' => 'x', 'parent_id' => $story->id])->assertSessionHasErrors('parent_id');
        $this->post('/projects/CRM/tickets', ['type' => 'subtask', 'title' => 'x', 'parent_id' => $story->id])->assertSessionHasNoErrors();

        // ticket của dự án khác không làm cha được; số không bị nhảy khi tạo hỏng
        $other = $this->project('BK');
        $foreign = app(WorkItemService::class)->create($other, $this->admin(), ['type' => 'epic', 'title' => 'BK']);
        $this->post('/projects/CRM/tickets', ['type' => 'task', 'title' => 'x', 'parent_id' => $foreign->id])->assertSessionHasErrors('parent_id');
        $this->assertSame([1, 2, 3], WorkItem::where('project_id', $this->project->id)->orderBy('number')->pluck('number')->all());
        $this->assertSame(1, $foreign->number);
    }

    public function test_permissions_follow_the_ticket_type_and_ownership()
    {
        $qa = $this->member($this->project, ['qa']);
        $dev = $this->member($this->project, ['developer']);
        $ba = $this->member($this->project, ['ba']);
        $story = $this->ticket('story');
        $task = $this->ticket('task', ['assignee_id' => $dev->id]);
        $bug = $this->ticket('bug', ['assignee_id' => $dev->id]);

        // Epic, Story: BA và PM tạo; QA, Developer thì không
        $this->actingAs($qa)->post('/projects/CRM/tickets', ['type' => 'story', 'title' => 'x'])->assertForbidden();
        $this->actingAs($ba)->post('/projects/CRM/tickets', ['type' => 'story', 'title' => 'x'])->assertRedirect();
        $this->actingAs($dev)->patch("/projects/CRM/ticket/CRM-{$story->number}", ['title' => 'x'])->assertForbidden();

        // Developer đổi được trạng thái việc được giao, không đổi được việc của người khác
        $this->actingAs($dev)->patch("/projects/CRM/ticket/CRM-{$task->number}", ['status' => 'in_progress'])->assertRedirect();
        $this->actingAs($dev)->patch("/projects/CRM/ticket/CRM-{$story->number}", ['status' => 'done'])->assertForbidden();
        $this->actingAs($dev)->post("/projects/CRM/ticket/CRM-{$story->number}/move", ['status' => 'done'])->assertForbidden();

        // bug được giao: chuyển được, sửa nội dung và đóng thì không
        $this->actingAs($dev)->patch("/projects/CRM/ticket/CRM-{$bug->number}", ['status' => 'testing'])->assertRedirect();
        $this->actingAs($dev)->patch("/projects/CRM/ticket/CRM-{$bug->number}", ['status' => 'done'])->assertForbidden();
        $this->actingAs($dev)->patch("/projects/CRM/ticket/CRM-{$bug->number}", ['title' => 'x'])->assertForbidden();
        $this->actingAs($qa)->patch("/projects/CRM/ticket/CRM-{$bug->number}", ['status' => 'done'])->assertRedirect();
        $this->assertNotNull($bug->refresh()->resolved_at);
        $this->actingAs($qa)->patch("/projects/CRM/ticket/CRM-{$bug->number}", ['status' => 'testing'])->assertRedirect();
        $this->assertNull($bug->refresh()->resolved_at);

        // QA không sửa, không xoá được task của người khác; Developer xoá được việc được giao
        $this->actingAs($qa)->patch("/projects/CRM/ticket/CRM-{$task->number}", ['title' => 'x'])->assertForbidden();
        $this->actingAs($qa)->delete("/projects/CRM/ticket/CRM-{$task->number}")->assertForbidden();
        $this->actingAs($qa)->delete("/projects/CRM/ticket/CRM-{$bug->number}")->assertForbidden();
        $this->actingAs($dev)->delete("/projects/CRM/ticket/CRM-{$task->number}")->assertRedirect('/projects/CRM/tickets');

        // người ngoài không thấy gì
        $outsider = User::factory()->create();

        foreach (['tickets', 'tickets/backlog', 'tickets/list', "ticket/CRM-{$story->number}", 'tickets/candidates?kind=ticket'] as $page) {
            $this->actingAs($outsider)->get("/projects/CRM/{$page}")->assertForbidden();
        }
    }

    public function test_the_list_says_whether_any_ticket_has_a_due_date()
    {
        $this->ticket();
        $this->actingAs($this->pm)->get('/projects/CRM/tickets/list')->assertInertia(fn ($p) => $p->where('usesDue', false));
        $this->ticket('task', ['due_date' => now()->addDay()->toDateString()]);
        $this->get('/projects/CRM/tickets/list')->assertInertia(fn ($p) => $p->where('usesDue', true));
    }

    public function test_board_backlog_list_and_filters()
    {
        $epic = $this->ticket('epic', ['title' => 'Nền tảng']);
        $story = $this->ticket('story', ['title' => 'Đăng nhập', 'parent_id' => $epic->id, 'assignee_id' => $this->pm->id]);
        $sub = $this->ticket('subtask', ['title' => 'Vẽ form', 'parent_id' => $story->id]);
        $done = $this->ticket('task', ['title' => 'Dựng khung', 'status' => 'done']);
        $label = Label::create(['project_id' => $this->project->id, 'name' => 'Gấp', 'color' => 'red']);
        $story->labels()->attach($label);
        $this->actingAs($this->pm);
        $keys = fn (string $url) => collect($this->get("/projects/CRM/tickets/list?{$url}")->assertOk()->viewData('page')['props']['items']['data'])->pluck('number')->sort()->values()->all();

        $this->get('/projects/CRM/tickets')->assertOk()->assertInertia(fn ($p) => $p->component('projects/tickets/board')
            ->has('columns', 6)
            // Epic không nằm trên Kanban trừ khi lọc đúng loại Epic
            ->where('columns.0.total', 2)->where('columns.0.cards.0.key', 'CRM-2')->where('columns.0.cards.0.subtasks', [0, 1])
            ->where('columns.4.cards.0.key', 'CRM-4'));
        $this->get('/projects/CRM/tickets?type=epic')->assertInertia(fn ($p) => $p->where('columns.0.cards.0.key', 'CRM-1'));
        $this->get('/projects/CRM/tickets/backlog')->assertInertia(fn ($p) => $p->where('total', 2)->count('cards', 2));

        $this->assertSame([1, 2, 3, 4], $keys(''));
        $this->assertSame([2], $keys('assignee=me'));
        $this->assertSame([1, 3, 4], $keys('assignee=none'));
        $this->assertSame([2, 3], $keys('epic=1'));            // Subtask theo Epic của ticket cha
        $this->assertSame([4], $keys('epic=none'));
        $this->assertSame([2], $keys("label={$label->id}"));
        $this->assertSame([2], $keys('q=dang+nhap'));          // không dấu
        $this->assertSame([3], $keys('q=CRM-3'));
        $this->assertSame([4], $keys('status=done'));
        $this->get('/projects/CRM/tickets/list?type=lạ')->assertSessionHasErrors('type');
        $this->assertNotNull($sub);
        $this->assertNotNull($done);
    }

    public function test_drag_and_drop_reorders_and_changes_status()
    {
        [$a, $b, $c] = [$this->ticket(), $this->ticket(), $this->ticket()];
        $this->actingAs($this->pm);
        $order = fn () => WorkItem::orderBy('sort_order')->pluck('number')->all();

        $this->post("/projects/CRM/ticket/CRM-{$c->number}/move", ['status' => 'todo', 'above' => $a->id, 'below' => $b->id])->assertSessionHasNoErrors();
        $this->assertSame([1, 3, 2], $order());
        $this->post("/projects/CRM/ticket/CRM-{$b->number}/move", ['status' => 'in_progress', 'below' => $a->id]);
        $this->assertSame([2, 1, 3], $order());
        $this->assertSame('in_progress', $b->refresh()->status);

        // chen mãi vào một chỗ: hết khoảng trống thì đánh số lại, thứ tự vẫn đúng
        for ($i = 0; $i < 25; $i++) {
            [$move, $other] = $i % 2 === 0 ? [$c, $b] : [$b, $c];
            $this->post("/projects/CRM/ticket/CRM-{$move->number}/move", ['status' => 'todo', 'above' => $other->id, 'below' => $a->id])->assertSessionHasNoErrors();
            $this->assertSame([$other->number, $move->number, $a->number], $order());
        }

        // đổi thứ tự không vào lịch sử, đổi trạng thái thì có
        $this->assertDatabaseCount('activity_log', $before = AuditLog::count());
        $this->post("/projects/CRM/ticket/CRM-{$a->number}/move", ['status' => 'todo', 'below' => $c->id]);
        $this->assertDatabaseCount('activity_log', $before);

        $foreign = app(WorkItemService::class)->create($this->project('BK'), $this->admin(), ['type' => 'task', 'title' => 'x']);
        $this->post("/projects/CRM/ticket/CRM-{$a->number}/move", ['status' => 'todo', 'above' => $foreign->id])->assertSessionHasErrors('above');
    }

    public function test_history_shows_names_and_flags_a_changed_description()
    {
        $dev = $this->member($this->project, ['developer']);
        $epic = $this->ticket('epic');
        $task = $this->ticket('task');
        $label = Label::create(['project_id' => $this->project->id, 'name' => 'Gấp', 'color' => 'red']);
        $this->actingAs($this->pm)->patch("/projects/CRM/ticket/CRM-{$task->number}", ['assignee_id' => $dev->id, 'parent_id' => $epic->id, 'description' => 'Nội dung rất dài', 'labels' => [$label->id]])->assertSessionHasNoErrors();

        $rows = collect($this->getJson("/projects/CRM/history/work_item/{$task->id}")->assertOk()->json('data'));
        $changes = $rows->pluck('changes.attributes')->filter()->reduce(fn ($all, $one) => [...$all, ...$one], []);
        $this->assertSame(['Gấp'], $changes['labels']);
        $update = $rows->first(fn ($row) => isset($row['changes']['attributes']['description_changed']))['changes']['attributes'];
        $this->assertSame([$dev->name, 'CRM-1', true], [$update['assignee_id'], $update['parent_id'], $update['description_changed']]);
        $this->assertStringNotContainsString('Nội dung rất dài', $rows->toJson());

        // audit log của dự án và file CSV dùng cùng cách đọc
        $this->get('/projects/CRM/audit?log=work_item')->assertOk()->assertInertia(fn ($p) => $p->where('logs.data', fn ($logs) => str_contains(json_encode($logs, JSON_UNESCAPED_UNICODE), $dev->name)));
        $this->assertStringContainsString($dev->name, $this->get('/projects/CRM/audit/export?log=work_item')->streamedContent());
    }

    public function test_comments_mention_people_and_warn_about_passwords()
    {
        $dev = $this->member($this->project, ['developer']);
        $qa = $this->member($this->project, ['qa']);
        $dev->update(['name' => 'Nguyễn An']);
        $qa->update(['name' => 'Nguyễn An Bình']);
        $task = $this->ticket('task', ['assignee_id' => $dev->id]);
        $url = "/projects/CRM/ticket/CRM-{$task->number}/comments";
        $kinds = fn (User $u) => $u->notifications()->get()->pluck('data.kind')->sort()->values()->all();
        $this->assertSame(['assigned'], $kinds($dev));

        // tên dài khớp trước: chỉ nhắc "Nguyễn An Bình"; người theo dõi nhận thông báo có comment; mỗi người một cái
        $this->actingAs($this->pm)->post($url, ['body' => 'Nhờ @Nguyễn An Bình xem, `@Nguyễn An` là chữ thường'])->assertSessionHasNoErrors();
        $this->assertSame([['mentioned'], ['assigned', 'commented'], []], [$kinds($qa), $kinds($dev), $kinds($this->pm)]);

        // chuỗi giống mật khẩu: cảnh báo, xác nhận thì lưu; token thật thì không bao giờ lưu
        $this->post($url, ['body' => 'Mật khẩu: Kx92mvQp7'])->assertSessionHasErrors('secret');
        $this->post($url, ['body' => 'Mật khẩu: Kx92mvQp7', 'accept_secret' => true])->assertSessionHasNoErrors();
        $this->post($url, ['body' => 'Khoá AKIAABCDEFGHIJKLMNOP', 'accept_secret' => true])->assertSessionHasErrors('body');
        $this->post($url, [])->assertSessionHasErrors('body');
        $this->assertSame(2, WorkItemComment::count());

        // sửa, xoá của mình; người khác thì không; PM xoá được của người khác; nội dung cũ còn trong lịch sử
        $this->actingAs($dev)->post($url, ['body' => 'Đang làm']);
        $comment = WorkItemComment::latest('id')->first();
        $this->actingAs($qa)->patch("/projects/CRM/comments/{$comment->id}", ['body' => 'x'])->assertForbidden();
        $this->actingAs($qa)->delete("/projects/CRM/comments/{$comment->id}")->assertForbidden();
        $this->actingAs($dev)->patch("/projects/CRM/comments/{$comment->id}", ['body' => 'Làm xong'])->assertRedirect();
        $this->assertNotNull($comment->refresh()->edited_at);
        $this->actingAs($this->pm)->delete("/projects/CRM/comments/{$comment->id}")->assertRedirect();
        $this->assertSoftDeleted($comment);
        $history = collect($this->getJson("/projects/CRM/history/work_item/{$task->id}")->json('data'))->pluck('changes.old.comment');
        $this->assertSame(['Làm xong', 'Đang làm'], $history->filter()->values()->all());

        // comment của dự án khác không sửa được qua địa chỉ dự án này
        $this->project('BK');
        $this->actingAs($this->admin())->patch('/projects/BK/comments/'.WorkItemComment::first()->id, ['body' => 'x'])->assertNotFound();
    }

    public function test_notification_bell_lists_and_marks_read()
    {
        $dev = $this->member($this->project, ['developer']);
        $task = $this->ticket('task', ['assignee_id' => $dev->id]);
        $this->travel(1)->minutes();
        $this->actingAs($this->pm)->patch("/projects/CRM/ticket/CRM-{$task->number}", ['status' => 'testing']);

        $data = $this->actingAs($dev)->getJson('/notifications')->assertOk()->json('data');
        $this->assertSame([2, ['status', 'assigned']], [$data['unread'], array_column($data['items'], 'kind')]);
        $this->assertSame(['CRM-1', 'testing', '/projects/CRM/ticket/CRM-1'], [$data['items'][0]['key'], $data['items'][0]['status'], $data['items'][0]['url']]);
        $this->get('/dashboard')->assertInertia(fn ($p) => $p->where('unread', 2));

        $this->postJson('/notifications/read', ['id' => $data['items'][0]['id']])->assertJsonPath('data.unread', 1);
        // không đánh dấu được thông báo của người khác
        $this->actingAs($this->pm)->postJson('/notifications/read', ['id' => $data['items'][1]['id']])->assertOk();
        $this->assertSame(1, $dev->unreadNotifications()->count());
        $this->actingAs($dev)->postJson('/notifications/read')->assertJsonPath('data.unread', 0);

        // rời dự án thì không còn thấy tên ticket, cũng không nhận thêm
        DB::table('model_has_roles')->where('model_id', $dev->id)->delete();
        $this->getJson('/notifications')->assertJsonCount(0, 'data.items');
        $this->actingAs($this->pm)->patch("/projects/CRM/ticket/CRM-{$task->number}", ['status' => 'done']);
        $this->assertSame(0, $dev->unreadNotifications()->count());
    }

    public function test_attachments_are_checked_cleaned_and_private()
    {
        Storage::fake('local');
        $task = $this->ticket();
        $url = "/projects/CRM/ticket/CRM-{$task->number}/attachments";
        $this->actingAs($this->pm);
        $this->post($url, ['files' => [UploadedFile::fake()->image('man-hinh.png', 40, 30), UploadedFile::fake()->createWithContent('log.txt', 'dòng 1')]])->assertSessionHasNoErrors();
        [$image, $text] = Attachment::orderBy('id')->get()->all();
        $this->assertSame(['man-hinh.png', 'image/png', 'text/plain'], [$image->original_name, $image->mime, $text->mime]);
        Storage::disk('local')->assertExists($image->path);
        $this->assertStringNotContainsString('man-hinh', $image->path);

        $this->post($url, ['files' => [UploadedFile::fake()->createWithContent('x.php', '<?php')]])->assertSessionHasErrors('files.0');
        $this->post($url, ['files' => [UploadedFile::fake()->createWithContent('gia.png', 'không phải ảnh')]])->assertSessionHasErrors('files.0'); // tự nhận là ảnh nhưng không mở được
        $this->assertSame(2, Attachment::count());

        // mở được bằng URL ký; bỏ chữ ký, hết hạn, hoặc người ngoài dự án thì không
        $signed = $image->url($this->project);
        $this->get($signed)->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('Content-Security-Policy');
        $this->assertStringStartsWith('attachment', $this->get($text->url($this->project))->headers->get('Content-Disposition'));
        $this->get("/projects/CRM/attachments/{$image->id}")->assertForbidden();
        $this->actingAs(User::factory()->create())->get($signed)->assertForbidden();
        $this->travel(3)->days();
        $this->actingAs($this->pm)->get($signed)->assertForbidden();

        // người khác không xoá được file của mình
        $dev = $this->member($this->project, ['developer']);
        $this->actingAs($dev)->delete("/projects/CRM/attachments/{$image->id}")->assertForbidden();
        $this->actingAs($this->pm)->delete("/projects/CRM/attachments/{$image->id}")->assertRedirect();
        // vào thùng rác: file còn giữ để phục hồi, quá 30 ngày mới xoá hẳn
        Storage::disk('local')->assertExists($image->path);
        $this->assertSoftDeleted($image);

        // comment chỉ có file
        $this->post("/projects/CRM/ticket/CRM-{$task->number}/comments", ['files' => [UploadedFile::fake()->image('a.jpg')]])->assertSessionHasNoErrors();
        $this->assertSame(1, WorkItemComment::sole()->attachments()->count());
    }

    public function test_links_watchers_labels_and_test_assets()
    {
        [$a, $b] = [$this->ticket('story'), $this->ticket('bug')];
        $this->actingAs($this->pm);
        $this->post("/projects/CRM/ticket/CRM-{$a->number}/links", ['type' => 'blocked_by', 'target' => $b->id])->assertSessionHasNoErrors();
        $link = WorkItemLink::sole();
        $this->assertSame([$b->id, $a->id, 'blocks'], [$link->source_id, $link->target_id, $link->type]);
        $this->get("/projects/CRM/ticket/CRM-{$a->number}")->assertInertia(fn ($p) => $p->where('links.0.type', 'blocked_by')->where('links.0.key', 'CRM-2'));
        $this->get("/projects/CRM/ticket/CRM-{$b->number}")->assertInertia(fn ($p) => $p->where('links.0.type', 'blocks'));
        $this->post("/projects/CRM/ticket/CRM-{$b->number}/links", ['type' => 'blocks', 'target' => $a->id])->assertSessionHasErrors('target');
        $this->post("/projects/CRM/ticket/CRM-{$a->number}/links", ['type' => 'relates', 'target' => $a->id])->assertSessionHasErrors('target');
        $this->delete("/projects/CRM/ticket/CRM-{$a->number}/links/{$link->id}")->assertRedirect();
        $this->assertSame(0, WorkItemLink::count());

        // theo dõi
        $qa = $this->member($this->project, ['qa']);
        $this->actingAs($qa)->post("/projects/CRM/ticket/CRM-{$a->number}/watch", ['watch' => true]);
        $this->actingAs($this->pm)->patch("/projects/CRM/ticket/CRM-{$a->number}", ['status' => 'done']);
        $this->assertSame(1, $qa->notifications()->count());
        $this->actingAs($qa)->post("/projects/CRM/ticket/CRM-{$a->number}/watch", ['watch' => false]);
        $this->assertFalse($a->watchers()->whereKey($qa->id)->exists());

        // nhãn: chỉ người quản lý module
        $this->actingAs($qa)->post('/projects/CRM/labels', ['name' => 'UI', 'color' => 'blue'])->assertForbidden();
        $this->actingAs($this->pm)->post('/projects/CRM/labels', ['name' => 'UI', 'color' => 'blue'])->assertSessionHasNoErrors();
        $this->post('/projects/CRM/labels', ['name' => 'UI', 'color' => 'red'])->assertSessionHasErrors('name');
        $label = Label::sole();
        $this->patch("/projects/CRM/ticket/CRM-{$a->number}", ['labels' => [$label->id]])->assertSessionHasNoErrors();
        $this->patch("/projects/CRM/ticket/CRM-{$a->number}", ['labels' => [999]])->assertSessionHasErrors('labels');
        $this->delete("/projects/CRM/labels/{$label->id}")->assertRedirect();
        $this->assertSame(0, $a->labels()->count());

        // Story: requirement, độ phủ, test case gắn thẳng
        $module = $this->project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập']);
        $req = new Requirement(['project_id' => $this->project->id, 'module_id' => $module->id]);
        $req->applyVersioned(['req_id' => 'REQ-LOGIN-01', 'title' => 'Đăng nhập đúng', 'story_id' => $a->id], 'upload');
        $case = new TestCaseModel(['project_id' => $this->project->id, 'module_id' => $module->id]);
        $case->applyVersioned(['tc_id' => 'CRM_LOGIN_TC_001', 'platform' => 'web', 'scenario' => 'Đúng mật khẩu'], 'upload');
        $this->actingAs($qa)->post("/projects/CRM/ticket/CRM-{$a->number}/test-cases", ['test_case' => $case->id, 'attach' => true])->assertRedirect();
        $this->get("/projects/CRM/ticket/CRM-{$a->number}")->assertInertia(fn ($p) => $p
            ->where('testing.requirements.0.key', 'REQ-LOGIN-01')->where('testing.requirements.0.test_cases', 0)
            ->where('testing.test_cases.0.key', 'CRM_LOGIN_TC_001'));
        $dev = $this->member($this->project, ['developer']);
        $this->actingAs($dev)->post("/projects/CRM/ticket/CRM-{$a->number}/test-cases", ['test_case' => $case->id, 'attach' => false])->assertForbidden();
        $this->getJson('/projects/CRM/tickets/candidates?kind=test_case&q=dung+mat+khau')->assertJsonPath('data.0.key', 'CRM_LOGIN_TC_001');
        $this->getJson('/projects/CRM/tickets/candidates?kind=parent')->assertJsonCount(2, 'data');
        // requirement đang thuộc Story khác: nói rõ trước khi chọn, vì chọn là chuyển nó đi
        $this->getJson('/projects/CRM/tickets/candidates?kind=requirement')->assertJsonPath('data.0.note', __('tickets.in_story', ['key' => $a->external_code ?? "CRM-{$a->number}"]));
        $req->applyVersioned(['story_id' => null], 'web');
        $this->getJson('/projects/CRM/tickets/candidates?kind=requirement')->assertJsonPath('data.0.note', null);
    }

    public function test_trash_takes_subtasks_along_and_purge_keeps_only_the_number()
    {
        Storage::fake('local');
        $epic = $this->ticket('epic');
        $story = $this->ticket('story', ['parent_id' => $epic->id]);
        $sub = $this->ticket('subtask', ['parent_id' => $story->id]);
        $this->actingAs($this->pm)->post("/projects/CRM/ticket/CRM-{$story->number}/comments", ['body' => 'Ghi chú', 'files' => [UploadedFile::fake()->image('a.png')]]);

        // xoá Epic: Story vẫn còn, phục hồi Epic thì liên kết trở lại
        $this->delete("/projects/CRM/ticket/CRM-{$epic->number}")->assertRedirect();
        $this->get("/projects/CRM/ticket/CRM-{$story->number}")->assertInertia(fn ($p) => $p->where('ticket.parent', null));
        $this->post("/projects/CRM/trash/work_item/{$epic->id}/restore")->assertRedirect();
        $this->get("/projects/CRM/ticket/CRM-{$story->number}")->assertInertia(fn ($p) => $p->where('ticket.parent.key', 'CRM-1'));

        // xoá Story: Subtask đi cùng; không phục hồi riêng Subtask được
        $this->delete("/projects/CRM/ticket/CRM-{$story->number}");
        $this->assertSoftDeleted($sub);
        $this->get("/projects/CRM/ticket/CRM-{$story->number}")->assertNotFound();
        $this->post("/projects/CRM/trash/work_item/{$sub->id}/restore");
        $this->assertSoftDeleted($sub->refresh());
        $this->post("/projects/CRM/trash/work_item/{$story->id}/restore");
        $this->assertNotSoftDeleted($sub->refresh());

        // quá 30 ngày: bỏ nội dung, comment, file; giữ số ticket
        $this->delete("/projects/CRM/ticket/CRM-{$story->number}");
        $path = Attachment::sole()->path;
        $this->travel(31)->days();
        $this->artisan('trash:purge')->assertSuccessful();
        $purged = WorkItem::withTrashed()->find($story->id);
        $this->assertSame([2, null, null], [$purged->number, $purged->title, $purged->parent_id]);
        $this->assertSame([0, 0], [WorkItemComment::withTrashed()->count(), Attachment::count()]);
        Storage::disk('local')->assertMissing($path);
        $this->post('/projects/CRM/tickets', ['type' => 'task', 'title' => 'Mới'])->assertRedirect('/projects/CRM/ticket/CRM-4');
    }

    public function test_labels_take_a_preset_or_any_color()
    {
        $this->actingAs($this->pm);
        $this->post('/projects/CRM/labels', ['name' => 'Riêng', 'color' => '#e91e63'])->assertSessionHasNoErrors();
        $this->assertSame('#E91E63', Label::sole()->color);
        $this->patch('/projects/CRM/labels/'.Label::sole()->id, ['name' => 'Riêng', 'color' => 'teal'])->assertSessionHasNoErrors();

        foreach (['#fff', 'red;background:url(x)', '#12345G', 'black'] as $bad) {
            $this->post('/projects/CRM/labels', ['name' => 'x', 'color' => $bad])->assertSessionHasErrors('color');
        }
    }
}
