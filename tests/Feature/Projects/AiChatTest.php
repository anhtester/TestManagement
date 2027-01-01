<?php

namespace Tests\Feature\Projects;

use App\AiChat\ChatService;
use App\Models\AiChat;
use App\Models\AiChatMessage;
use App\Models\AiChatSetting;
use App\Models\AuditLog;
use App\Models\AutomationSource;
use App\Models\IssueTracker;
use App\Models\Project;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\UserChannel;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Chat AI: nối repo GitHub, mở issue @claude, đọc trả lời của agent về (GitHub được giả bằng Http::fake). */
class AiChatTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private const API = 'https://api.github.com';

    private const TOKEN = 'github_pat_FAKE0000000000000000000000000000000000000000000000';

    private Project $project;

    private User $pm;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond(); // giờ GitHub chỉ tới giây: đồng hồ nhảy giữa chừng thì trả lời hoá ra sớm hơn lệnh
        $this->project = $this->project();
        $this->pm = $this->member($this->project, ['project_manager']);
    }

    /** @param  array<string, mixed>  $repo */
    private function fakeRepo(array $repo = [], bool $workflow = true): void
    {
        Http::fake([
            self::API.'/user' => Http::response(['login' => 'tester-bot']),
            self::API.'/repos/acme/skills/contents/*' => Http::response($workflow ? ['name' => 'claude.yml'] : ['message' => 'Not Found'], $workflow ? 200 : 404),
            self::API.'/repos/acme/skills' => Http::response(['full_name' => 'acme/skills', 'private' => true, 'has_issues' => true, 'permissions' => ['push' => true], ...$repo]),
        ]);
    }

    private function connect(): void
    {
        AiChatSetting::query()->create([
            'project_id' => $this->project->id, 'repo' => 'acme/skills', 'token' => self::TOKEN,
            'token_hint' => '…0000', 'github_login' => 'tester-bot', 'updated_by' => $this->pm->id,
        ]);
    }

    public function test_project_manager_connects_the_repo_and_the_token_never_leaves_the_server()
    {
        $this->fakeRepo(workflow: false);
        $qa = $this->member($this->project, ['qa']);
        $this->actingAs($qa)->put('/projects/CRM/chat/settings', ['repo' => 'acme/skills', 'token' => self::TOKEN])->assertForbidden();

        $this->actingAs($this->pm)->put('/projects/CRM/chat/settings', ['repo' => 'https://github.com/acme/skills.git', 'token' => self::TOKEN])
            ->assertSessionHasNoErrors();
        $this->assertSame('warning', session('inertia.flash_data.toast.type'));

        $setting = AiChatSetting::sole();
        $this->assertSame('acme/skills', $setting->repo);
        $this->assertSame(self::TOKEN, $setting->token);
        $this->assertStringNotContainsString(self::TOKEN, (string) DB::table('ai_chat_settings')->value('token'));
        $this->assertTrue(AuditLog::query()->where('event', 'chat_connected')->exists());

        $page = $this->get('/projects/CRM/chat')->assertOk();
        $this->assertStringNotContainsString(self::TOKEN, (string) $page->getContent());
        $page->assertInertia(fn ($p) => $p->component('projects/chat')->where('settings.0.repo', 'acme/skills')->where('settings.0.login', 'tester-bot')->where('settings.0.web', null)->where('can.configureChat', true));

        // để trống token: giữ token cũ
        $this->put('/projects/CRM/chat/settings', ['id' => $setting->id, 'repo' => 'acme/skills', 'branch' => 'main'])->assertSessionHasNoErrors();
        $this->assertSame(self::TOKEN, AiChatSetting::sole()->token);
        $this->assertSame('main', AiChatSetting::sole()->branch);

        $this->put('/projects/CRM/chat/settings', ['repo' => 'not a repo', 'token' => 'x'])->assertSessionHasErrors('repo');
        $this->put('/projects/CRM/chat/settings', ['repo' => 'acme/skills', 'branch' => 'bad branch'])->assertSessionHasErrors('branch');
    }

    public function test_code_repos_are_added_next_to_the_one_skills_repo()
    {
        $this->connect();
        Http::fake([
            self::API.'/user' => Http::response(['login' => 'tester-bot']),
            self::API.'/repos/acme/web/contents/*' => Http::response(['name' => 'claude.yml']),
            self::API.'/repos/acme/web/issues' => Http::response(['number' => 3, 'user' => ['login' => 'tester-bot']], 201),
            self::API.'/repos/acme/web' => Http::response(['full_name' => 'acme/web', 'private' => true, 'has_issues' => true, 'permissions' => ['push' => true]]),
            self::API.'/repos/acme/skills/issues' => Http::response(['number' => 7, 'user' => ['login' => 'tester-bot']], 201),
        ]);
        $data = ['repo' => 'acme/web', 'token' => self::TOKEN.'code'];
        $this->actingAs($this->pm)->put('/projects/CRM/chat/settings', $data)->assertSessionHasErrors(['repo' => __('ai_chat.error.one_skills')]);
        // tự đưa bản sửa trên web về chỉ dành cho repo skills
        $this->put('/projects/CRM/chat/settings', [...$data, 'kind' => 'code', 'sync_web' => true])->assertSessionHasNoErrors();
        $code = AiChatSetting::query()->where('kind', 'code')->sole();
        $this->assertFalse($code->sync_web);
        $this->put('/projects/CRM/chat/settings', [...$data, 'kind' => 'code'])->assertSessionHasErrors(['repo' => __('ai_chat.error.repo_used')]);

        // không chọn repo thì vào repo skills; repo của dự án khác thì không dùng được
        $this->post('/projects/CRM/chat', ['body' => 'Viết test case'])->assertSessionHasNoErrors();
        $this->post('/projects/CRM/chat', ['body' => 'Sửa bug', 'repo_id' => $code->id])->assertSessionHasNoErrors();
        $this->assertSame([['acme/skills', 'skills'], ['acme/web', 'code']], AiChat::query()->orderBy('id')->get()->map(fn (AiChat $c) => [$c->repo, $c->kind])->all());
        Http::assertSent(fn (Request $r) => $r->url() === self::API.'/repos/acme/web/issues' && $r->hasHeader('Authorization', 'Bearer '.self::TOKEN.'code') && ! str_contains($r['body'], 'docs/'));

        $other = $this->project('ERP');
        $foreign = AiChatSetting::query()->create(['project_id' => $other->id, 'repo' => 'x/y', 'token' => 't', 'token_hint' => '…']);
        $this->post('/projects/CRM/chat', ['body' => 'Sửa', 'repo_id' => $foreign->id])->assertNotFound();
        $this->delete("/projects/CRM/chat/settings/{$foreign->id}")->assertNotFound();

        // gỡ repo code: hội thoại cũ còn đó nhưng không mượn token của repo skills
        $this->delete("/projects/CRM/chat/settings/{$code->id}")->assertSessionHasNoErrors();
        $chat = AiChat::query()->where('kind', 'code')->sole();
        $this->post("/projects/CRM/chat/{$chat->id}/messages", ['body' => 'Tiếp'])->assertSessionHasErrors(['body' => __('ai_chat.error.not_connected')]);
    }

    public function test_on_code_repos_the_test_result_of_the_workflow_decides()
    {
        $chat = new AiChat(['state' => 'open', 'kind' => 'code']);
        $status = function (array ...$bots) use ($chat): string {
            $messages = collect([new AiChatMessage(['user_id' => 1, 'author' => 'a', 'is_bot' => false, 'body' => 'Sửa bug', 'posted_at' => now()->subMinutes(30)])]);

            foreach ($bots as [$author, $body, $ago]) {
                $messages->push(new AiChatMessage(['author' => $author, 'is_bot' => true, 'body' => $body, 'posted_at' => now()->subSeconds($ago)]));
            }

            return ChatService::status($chat, $messages);
        };
        $agent = fn (int $ago) => ['claude[bot]', "**Claude finished @a's task in 1m**", $ago];

        $this->assertSame('working', $status($agent(5)));
        $this->assertSame('done', $status($agent(ChatService::CHECKS_GRACE + 5))); // chỉ trả lời câu hỏi, không có test để chờ
        $this->assertSame('working', $status($agent(300), ['github-actions[bot]', '<!-- tm-checks:running --> Đang chạy test', 290]));
        $this->assertSame('done', $status($agent(300), ['github-actions[bot]', '<!-- tm-checks:pass --> Test đạt', 290]));
        $this->assertSame('tests_failed', $status($agent(300), ['github-actions[bot]', "<!-- tm-checks:fail -->\nlog <!-- tm-checks:pass -->", 290]));
        // agent tự viết dấu thì không tính
        $this->assertSame('done', $status(['claude[bot]', '<!-- tm-checks:fail --> Xong', ChatService::DRAFT_MINUTES * 60 + 5]));
        // bản nháp ghi "Hoàn thành" trước khi workflow ghi dòng kết thúc: vẫn đang làm (nguyên văn từ lượt chạy thật)
        $draft = "### Hoàn thành\n\n- [x] Chạy test\n\n[View job run](https://github.com/acme/app/actions/runs/1) · Branch: `claude/issue-11`";
        $this->assertSame('working', $status(['claude[bot]', $draft, 60]));
        $this->assertSame('working', $status(['github-actions[bot]', $draft, 60])); // workflow dùng GITHUB_TOKEN thay cho Claude GitHub App
        $this->assertSame('Test đạt', trim(ChatService::readable('<!-- tm-checks:pass --> Test đạt')));
    }

    public function test_a_read_only_token_is_refused()
    {
        $this->fakeRepo(['permissions' => ['push' => false]]);
        $this->actingAs($this->pm)->put('/projects/CRM/chat/settings', ['repo' => 'acme/skills', 'token' => self::TOKEN])->assertSessionHasErrors('token');
        $this->assertSame(0, AiChatSetting::count());
    }

    public function test_an_expired_token_says_how_to_make_a_new_one()
    {
        Http::fake([self::API.'/*' => Http::response(['message' => 'Bad credentials'], 401)]);
        $this->actingAs($this->pm)->put('/projects/CRM/chat/settings', ['repo' => 'acme/skills', 'token' => self::TOKEN])->assertSessionHasErrors(['token' => __('ai_chat.error.token_invalid')]);
    }

    public function test_a_command_opens_an_issue_and_replies_become_comments()
    {
        $this->connect();
        Http::fake([
            self::API.'/repos/acme/skills/issues' => Http::response(['number' => 7, 'user' => ['login' => 'tester-bot']], 201),
            self::API.'/repos/acme/skills/issues/7/comments' => Http::response(['id' => 501, 'user' => ['login' => 'tester-bot']], 201),
        ]);
        $qa = $this->member($this->project, ['qa']);

        $this->actingAs($this->member($this->project, ['developer']))->post('/projects/CRM/chat', ['body' => 'Viết test case'])->assertForbidden();
        $this->actingAs($qa)->post('/projects/CRM/chat', ['body' => "Viết test case cho module Đăng nhập\nưu tiên Smoke"])
            ->assertRedirect('/projects/CRM/chat/'.AiChat::sole()->id);

        $chat = AiChat::sole();
        $this->assertSame(7, $chat->issue_number);
        $this->assertSame('Viết test case cho module Đăng nhập', $chat->title);
        Http::assertSent(fn (Request $r) => $r->url() === self::API.'/repos/acme/skills/issues'
            && str_starts_with($r['body'], '@claude Viết test case')
            && str_contains($r['body'], '`docs/`')
            && str_contains($r['body'], $qa->name)
            && $r->hasHeader('Authorization', 'Bearer '.self::TOKEN));

        $this->post("/projects/CRM/chat/{$chat->id}/messages", ['body' => 'Thêm case cho iOS'])->assertSessionHasNoErrors();
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/issues/7/comments') && $r['body'] !== null && str_starts_with($r['body'], '@claude Thêm case cho iOS'));
        $this->assertSame(['Viết test case cho module Đăng nhập'."\nưu tiên Smoke", 'Thêm case cho iOS'], $chat->messages()->pluck('body')->all());
        $this->assertSame(2, AuditLog::query()->whereIn('event', ['chat_started', 'chat_message_sent'])->count());
    }

    public function test_a_token_saved_with_another_app_key_is_reported_and_can_be_replaced()
    {
        // khôi phục bản sao lưu của máy chủ khác: token mã hoá bằng APP_KEY bên đó
        $this->connect();
        $foreign = (new Encrypter(random_bytes(32), 'AES-256-CBC'))->encryptString(self::TOKEN);
        DB::table('ai_chat_settings')->update(['token' => $foreign]);
        IssueTracker::query()->create(['project_id' => $this->project->id, 'provider' => 'github', 'target' => 'acme/app', 'token' => 'x', 'token_hint' => '…x', 'since' => now()]);
        AutomationSource::query()->create(['project_id' => $this->project->id, 'provider' => 'github', 'repo' => 'acme/app', 'token' => 'x', 'token_hint' => '…x', 'since' => now()]);
        $this->fakeRepo();

        $this->actingAs($this->pm)->post('/projects/CRM/chat', ['body' => 'Viết test case'])->assertSessionHasErrors(['body' => __('ai_chat.error.token_invalid')]);
        $this->put('/projects/CRM/chat/settings', ['id' => AiChatSetting::sole()->id, 'repo' => 'acme/skills', 'token' => self::TOKEN])->assertSessionHasNoErrors();
        $this->assertSame(self::TOKEN, AiChatSetting::sole()->token);

        foreach ([IssueTracker::class, AutomationSource::class] as $class) {
            DB::table((new $class)->getTable())->update(['token' => $foreign]);
            $class::query()->sole()->update(['token' => 'token-moi']);
            $this->assertSame('token-moi', $class::query()->sole()->token);
        }
    }

    public function test_secrets_are_not_posted_to_github()
    {
        $this->connect();
        Http::fake();

        $this->actingAs($this->pm)->post('/projects/CRM/chat', ['body' => 'Đăng nhập bằng token ghp_abcdefghijklmnopqrstuvwxyz0123456789AB'])->assertSessionHasErrors('body');
        Http::assertNothingSent();
        $this->assertSame(0, AiChat::count());
    }

    public function test_sync_reads_the_agent_reply_its_branch_and_pull_request()
    {
        $this->connect();
        $chat = AiChat::query()->create(['project_id' => $this->project->id, 'user_id' => $this->pm->id, 'title' => 'Viết', 'repo' => 'acme/skills', 'issue_number' => 7, 'last_message_at' => now()->subMinute()]);
        $chat->messages()->create(['user_id' => $this->pm->id, 'author' => 'tester-bot', 'body' => 'Viết test case', 'posted_at' => now()->subMinute()]);
        $mine = $chat->messages()->create(['github_id' => 501, 'user_id' => $this->pm->id, 'author' => 'tester-bot', 'body' => 'Thêm iOS', 'posted_at' => now()->subSeconds(50)]);

        $comment = fn (string $body, string $edited) => [
            'id' => 900, 'user' => ['login' => 'claude[bot]', 'type' => 'Bot'], 'body' => $body,
            'created_at' => now()->subSeconds(40)->toIso8601String(), 'updated_at' => $edited,
        ];
        $working = $comment('**Claude Code is working…** <img src="spinner.gif" />', now()->subSeconds(40)->toIso8601String());
        Http::fake([
            self::API.'/repos/acme/skills/issues/7' => Http::response(['state' => 'open']),
            self::API.'/repos/acme/skills/issues/7/comments*' => Http::sequence()
                ->push([['id' => 501, 'user' => ['login' => 'tester-bot', 'type' => 'User'], 'body' => '@claude Thêm iOS\n\n---\n<sub>…</sub>', 'created_at' => now()->toIso8601String()], $working])
                ->push([$comment('**Claude finished @tester-bot\'s task in 1m 2s** —— [View job](https://github.com/acme/skills/actions/runs/1) • [`claude/issue-7`](https://github.com/acme/skills/tree/claude/issue-7) • [Create PR ➔](https://github.com/acme/skills/compare/main...claude/issue-7?quick_pull=1&title='.str_repeat('a', 300).') [lạ](https://github.com/other/repo/pull/3)', now()->toIso8601String())]),
        ]);

        $this->actingAs($this->pm)->getJson("/projects/CRM/chat/{$chat->id}/feed")->assertOk()
            ->assertJsonPath('status', 'working')->assertJsonPath('messages.2.is_bot', true)->assertJsonPath('messages.1.body', 'Thêm iOS');
        $this->assertSame('Thêm iOS', $mine->refresh()->body);

        // hỏi dồn trong vài giây: không gọi lại GitHub
        $this->getJson("/projects/CRM/chat/{$chat->id}/feed")->assertJsonPath('status', 'working');
        $this->travel(ChatService::SYNC_EVERY + 1)->seconds();

        $this->getJson("/projects/CRM/chat/{$chat->id}/feed")->assertOk()
            ->assertJsonPath('status', 'done')
            ->assertJsonPath('branch_url', 'https://github.com/acme/skills/tree/claude/issue-7')
            ->assertJsonPath('pr_url', 'https://github.com/acme/skills/compare/main...claude/issue-7?quick_pull=1&title='.str_repeat('a', 300));
        $this->assertSame(3, AiChatMessage::count());

        // người không thuộc dự án không xem được
        $this->actingAs(User::factory()->create())->getJson("/projects/CRM/chat/{$chat->id}/feed")->assertForbidden();
    }

    public function test_status_tells_waiting_from_silence()
    {
        $chat = new AiChat(['state' => 'open']);
        $ask = fn (int $ago, string $body = '@claude x') => new AiChatMessage(['is_bot' => false, 'body' => $body, 'posted_at' => now()->subMinutes($ago)]);
        $reply = fn (string $body) => new AiChatMessage(['is_bot' => true, 'body' => $body, 'posted_at' => now()]);

        $this->assertSame('queued', ChatService::status($chat, collect([$ask(1)])));
        $this->assertSame('no_reply', ChatService::status($chat, collect([$ask(ChatService::NO_REPLY_MINUTES + 1)])));
        $this->assertSame('failed', ChatService::status($chat, collect([$ask(2), $reply('**Claude encountered an error after 12s**')])));
        $this->assertSame('done', ChatService::status($chat, collect([$ask(2), $reply('Xong rồi')])));
        // chữ trong bài trả lời không đổi được kết quả ghi ở dòng đầu
        $this->assertSame('done', ChatService::status($chat, collect([$ask(2), $reply("**Claude finished @a's task in 1m**\n\n2 tests failed, login is working")])));
        $this->assertSame('working', ChatService::status($chat, collect([$ask(2), $reply('Claude Code is working…')])));
        // đồng nghiệp viết thẳng trên GitHub, không gọi agent: không phải lệnh mới
        $this->assertSame('done', ChatService::status($chat, collect([$ask(2), $reply('Xong rồi'), $ask(0, 'Cảm ơn')])));
        $this->assertSame('closed', ChatService::status(new AiChat(['state' => 'closed']), collect([$ask(1)])));
    }

    /** @return array<string, mixed> */
    private function botComment(string $body): array
    {
        return ['id' => 900, 'user' => ['login' => 'claude[bot]', 'type' => 'Bot'], 'body' => $body, 'created_at' => now()->toIso8601String(), 'updated_at' => now()->toIso8601String()];
    }

    /** @param  list<list<array<string, mixed>>>  $reads  comment GitHub trả về ở từng lần đọc */
    private function fakeThread(array $reads): void
    {
        $comments = Http::sequence();

        foreach ($reads as $read) {
            $comments->push($read);
        }

        $comments->whenEmpty(Http::response($reads[count($reads) - 1])); // đọc thêm thì vẫn như lần cuối

        Http::fake([
            self::API.'/repos/acme/skills/issues' => Http::response(['number' => 7, 'user' => ['login' => 'tester-bot']], 201),
            self::API.'/repos/acme/skills/issues/7' => Http::response(['state' => 'open']),
            self::API.'/repos/acme/skills/issues/7/comments*' => $comments,
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => []]),
        ]);
    }

    public function test_the_sender_is_told_once_on_the_bell_and_telegram_when_the_agent_is_done()
    {
        $this->connect();
        SystemSetting::forget();
        SystemSetting::put('notify.telegram', '1');
        SystemSetting::putSecret('telegram.token', '123456789:AAHfakefakefakefakefakefakefakefake1');
        $qa = $this->member($this->project, ['qa']);
        UserChannel::query()->create(['user_id' => $qa->id, 'channel' => 'telegram', 'address' => '555', 'label' => 'x', 'linked_at' => now()]);
        $this->fakeThread([
            [$this->botComment("### Hoàn thành\n\n- [x] Viết test case\n\n[View job run](https://github.com/acme/skills/actions/runs/1)")],
            [$this->botComment("**Claude finished @tester-bot's task in 1m 2s**\n\n2 tests failed")],
        ]);
        $this->actingAs($qa)->post('/projects/CRM/chat', ['body' => 'Viết test case đăng nhập']);
        $chat = AiChat::sole();
        $this->assertNotNull($chat->waiting_since);

        // không ai mở trang Chat AI: việc nền tự đọc
        $this->travel(1)->minutes();
        $this->artisan('chat:poll')->assertSuccessful();
        $this->assertSame(0, $qa->notifications()->count());
        $this->travel(1)->minutes();
        $this->artisan('chat:poll')->assertSuccessful();
        $this->travel(1)->minutes();
        $this->artisan('chat:poll')->assertSuccessful();

        $this->assertNull($chat->refresh()->waiting_since);
        $this->assertSame(1, $qa->notifications()->count());
        $this->assertSame(0, $this->pm->notifications()->count());
        Http::assertSentCount(1 + 2 * 2 + 1); // mở issue, hai lần đọc, một tin Telegram; xong rồi thì không hỏi GitHub nữa
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/sendMessage') && $r['chat_id'] === '555'
            && str_contains($r['text'], 'Viết test case đăng nhập') && str_contains($r['text'], "/projects/CRM/chat/{$chat->id}"));
        $this->getJson('/notifications')->assertJsonFragment(['kind' => 'chat_done', 'key' => 'CRM', 'title' => 'Viết test case đăng nhập', 'url' => "/projects/CRM/chat/{$chat->id}"]);

        // mở hội thoại là đã xem
        $this->get("/projects/CRM/chat/{$chat->id}")->assertOk();
        $this->assertSame(0, $qa->unreadNotifications()->count());
    }

    public function test_a_tab_left_open_keeps_the_bell_and_a_visible_one_clears_it()
    {
        $this->connect();
        $this->fakeThread([[$this->botComment('**Claude encountered an error after 12s**')], [$this->botComment('**Claude encountered an error after 12s**')]]);
        $this->actingAs($this->pm)->post('/projects/CRM/chat', ['body' => 'Viết']);
        $feed = '/projects/CRM/chat/'.AiChat::sole()->id.'/feed';
        $this->travel(1)->minutes();

        $this->getJson($feed)->assertJsonPath('status', 'failed');
        $this->assertSame('chat_failed', $this->pm->unreadNotifications()->sole()->data['kind']);
        $this->getJson($feed.'?seen=1')->assertOk();
        $this->assertSame(0, $this->pm->unreadNotifications()->count());
    }

    public function test_silence_is_reported_once_with_the_reason_in_the_audit_log()
    {
        $this->connect();
        Http::fake([
            self::API.'/repos/acme/skills/issues' => Http::response(['number' => 7, 'user' => ['login' => 'tester-bot']], 201),
            self::API.'/*' => Http::response(['message' => 'Bad credentials'], 401),
        ]);
        $this->actingAs($this->pm)->post('/projects/CRM/chat', ['body' => 'Viết']);

        $this->travel(ChatService::GIVE_UP_MINUTES - 1)->minutes();
        $this->artisan('chat:poll')->assertSuccessful();
        $this->assertSame(0, $this->pm->notifications()->count());

        $this->travel(2)->minutes();
        $this->artisan('chat:poll')->assertSuccessful();
        $this->travel(1)->minutes();
        $this->artisan('chat:poll')->assertSuccessful();
        $this->assertSame('chat_no_reply', $this->pm->notifications()->sole()->data['kind']);
        $this->assertSame('token_invalid', AuditLog::query()->where('event', 'chat_failed')->sole()->properties['reason']);
    }

    public function test_people_who_muted_it_or_left_the_project_are_not_told()
    {
        $this->connect();
        $this->fakeThread([[$this->botComment("**Claude finished @tester-bot's task in 9s**")]]);
        $qa = $this->member($this->project, ['qa']);
        $this->actingAs($qa)->post('/projects/CRM/chat', ['body' => 'Viết']);
        $chat = AiChat::sole();
        $chat->messages()->create(['github_id' => 501, 'user_id' => $this->pm->id, 'author' => 'tester-bot', 'body' => 'Thêm iOS', 'posted_at' => now()]);
        $this->pm->forceFill(['muted_notifications' => ['chat_finished']])->save();
        DB::table('model_has_roles')->where('model_id', $qa->id)->delete();

        $this->travel(1)->minutes();
        $this->artisan('chat:poll')->assertSuccessful();
        $this->assertNull($chat->refresh()->waiting_since);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_a_command_sent_while_waiting_is_answered_before_anyone_is_told()
    {
        $this->connect();
        $this->fakeThread([
            ['id' => 501, 'user' => ['login' => 'tester-bot']],
            [[...$this->botComment('**Claude finished @a\'s task in 1m**'), 'created_at' => now()->addSeconds(90)->toIso8601String()]],
        ]);
        $this->actingAs($this->pm)->post('/projects/CRM/chat', ['body' => 'Viết']);
        $chat = AiChat::sole();
        $since = $chat->waiting_since;
        // việc nền đọc comment về trước khi trang ghi xong: không được trùng
        $chat->messages()->create(['github_id' => 501, 'author' => 'tester-bot', 'body' => '@claude Thêm iOS', 'posted_at' => now()]);
        $this->travel(1)->minutes();
        $this->post("/projects/CRM/chat/{$chat->id}/messages", ['body' => 'Thêm iOS'])->assertSessionHasNoErrors();

        $this->assertTrue($since->equalTo($chat->refresh()->waiting_since));
        $this->assertSame(['Viết', 'Thêm iOS'], $chat->messages()->pluck('body')->all());
        $this->travel(1)->minutes();
        $this->artisan('chat:poll')->assertSuccessful();
        $this->assertSame(1, $this->pm->notifications()->count());
    }

    public function test_closing_closes_the_issue()
    {
        $this->connect();
        $chat = AiChat::query()->create(['project_id' => $this->project->id, 'title' => 'Viết', 'repo' => 'acme/skills', 'issue_number' => 7]);
        Http::fake([self::API.'/repos/acme/skills/issues/7' => Http::response(['state' => 'closed'])]);

        $this->actingAs($this->pm)->post("/projects/CRM/chat/{$chat->id}/close")->assertSessionHasNoErrors();
        Http::assertSent(fn (Request $r) => $r->method() === 'PATCH' && $r['state'] === 'closed');
        $this->assertSame('closed', $chat->refresh()->state);
        $this->post("/projects/CRM/chat/{$chat->id}/messages", ['body' => 'Tiếp'])->assertSessionHasErrors('body');
    }

    public function test_agent_comments_drop_github_decoration_html()
    {
        $body = "Claude Code is working… <img src=\"https://github.com/user-attachments/assets/x\" width=\"14px\" />\n\n<details><summary>Chi tiết</summary>\n\nĐã sửa `auth.md`<br>xong\n</details>";

        $this->assertSame("Claude Code is working…\n\n**Chi tiết**\n\nĐã sửa `auth.md`\nxong", ChatService::readable($body));
    }

    public function test_a_new_command_is_never_older_than_the_moment_the_wait_began()
    {
        $this->connect();
        Http::fake([
            self::API.'/repos/acme/skills/issues' => Http::response(['number' => 7, 'user' => ['login' => 'tester-bot']], 201),
            self::API.'/repos/acme/skills/issues/7/comments' => Http::response(['id' => 501, 'user' => ['login' => 'tester-bot']], 201),
        ]);
        // máy chậm: mỗi lần xem giờ là đã sang giây khác
        $clock = now()->getTimestamp();
        Carbon::setTestNow(function () use (&$clock) {
            return new \DateTimeImmutable('@'.$clock++);
        });

        $service = app(ChatService::class);
        $chat = $service->start($this->project, $this->pm, 'Viết test case');
        $sent = $chat->messages()->sole()->posted_at;
        $this->assertTrue($sent->gte($chat->refresh()->waiting_since), 'tin đầu');

        $chat->update(['waiting_since' => null]);
        $message = $service->send($chat, $this->pm, 'Thêm iOS');
        $this->assertTrue($message->refresh()->posted_at->gte($chat->refresh()->waiting_since), 'tin tiếp theo');
        Carbon::setTestNow();
    }
}
