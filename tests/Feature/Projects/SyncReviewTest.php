<?php

namespace Tests\Feature\Projects;

use App\Integrations\IssueBody;
use App\Integrations\IssueSync;
use App\Models\ApiToken;
use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\IssueLink;
use App\Models\IssueTracker;
use App\Models\Project;
use App\Models\TestCase as TestCaseModel;
use App\Models\TestResult;
use App\Models\User;
use App\Models\WorkItem;
use App\TestRuns\TestRunService;
use App\WorkItems\WorkItemService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Lỗi đồng bộ issue, hoàn tác và thùng rác của ticket tìm thấy ngày 01-01-2027 (docs/BUGS.md) đã sửa thì không quay lại */
class SyncReviewTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private Project $project;

    private User $pm;

    /** @var array<int, array{id: int, title: string, body: string, state: string, type: string}> issue đang có bên kia, theo số */
    private array $issues = [];

    /** Mã project, tên repo bên kia đang dùng; tên cũ vẫn mở được như Jira và GitHub thật */
    private string $name = '';

    private int $remoteId = 10001;

    /** @var (\Closure(Request, string): mixed)|null trả lời thay cho máy chủ giả; null thì để máy chủ giả trả lời */
    private ?\Closure $answer = null;

    private ?string $token = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-24 03:00:00');
        $this->project = $this->project();
        $this->pm = $this->member($this->project, ['project_manager']);
        $this->actingAs($this->pm);
        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);

            return ($this->answer === null ? null : ($this->answer)($request, $path)) ?? match (parse_url($request->url(), PHP_URL_HOST)) {
                'acme.atlassian.net' => $this->jira($request, substr($path, strlen('/rest/api/2/'))),
                'gitlab.com' => $this->git($request, rawurldecode(substr($path, strlen('/api/v4/'))), 'iid', 'opened'),
                default => $this->git($request, substr($path, 1), 'number', 'open'),
            };
        });
    }

    private function jira(Request $r, string $path): mixed
    {
        $json = fn (int $n): array => ['id' => (string) $this->issues[$n]['id'], 'key' => "{$this->name}-{$n}", 'fields' => [
            'summary' => $this->issues[$n]['title'], 'description' => $this->issues[$n]['body'], 'issuetype' => ['name' => $this->issues[$n]['type']],
            'status' => ['name' => $this->issues[$n]['state'], 'statusCategory' => ['key' => $this->issues[$n]['state']]], 'project' => ['key' => $this->name], 'updated' => now()->toIso8601String(),
        ]];

        if ($path === 'issue') {
            $n = $this->add((string) $r['fields']['summary'], (string) $r['fields']['description'], 'new');

            return Http::response(['id' => (string) $this->issues[$n]['id'], 'key' => "{$this->name}-{$n}"], 201);
        }

        return match (true) {
            $path === 'myself' => Http::response(['displayName' => 'Bot QA']),
            str_starts_with($path, 'project/') => Http::response(['id' => (string) $this->remoteId, 'key' => $this->name, 'issueTypes' => [['name' => 'Task', 'subtask' => false], ['name' => 'Bug', 'subtask' => false]]]),
            $path === 'search/jql' => Http::response(['isLast' => true, 'issues' => array_map($json, array_keys($this->issues))]),
            preg_match('~^issue/(?:[A-Z]+-)?(\d+)$~', $path, $m) === 1 => Http::response($json(isset($this->issues[(int) $m[1]]) ? (int) $m[1] : (int) $m[1] - 1000)),
            default => Http::response(['errorMessages' => ['x']], 404),
        };
    }

    /** GitLab và GitHub chỉ khác tên trường số issue và chữ "đang mở" */
    private function git(Request $r, string $path, string $number, string $open): mixed
    {
        $json = fn (int $n): array => [$number => $n, 'title' => $this->issues[$n]['title'], 'description' => $this->issues[$n]['body'], 'body' => $this->issues[$n]['body'],
            'state' => $this->issues[$n]['state'] === 'done' ? 'closed' : $open, 'labels' => ['bug'], 'web_url' => 'https://x', 'html_url' => 'https://x', 'updated_at' => now()->toIso8601String()];

        return match (true) {
            $path === 'user' => Http::response(['username' => 'bot', 'login' => 'bot']),
            str_ends_with($path, '/issues') && $r->method() === 'POST' => Http::response($json($this->add((string) $r['title'], (string) ($r['body'] ?? $r['description']), 'new')), 201),
            str_ends_with($path, '/issues') => Http::response(array_map($json, array_keys($this->issues))),
            preg_match('~/issues/(\d+)$~', $path, $m) === 1 => Http::response($json((int) $m[1])),
            default => Http::response(['id' => $this->remoteId, 'path_with_namespace' => $this->name, 'full_name' => $this->name, 'has_issues' => true]),
        };
    }

    private function add(string $title, string $body, string $state, string $type = 'Bug'): int
    {
        $n = count($this->issues) + 1;
        $this->issues[$n] = ['id' => 1000 + $n, 'title' => $title, 'body' => $body, 'state' => $state, 'type' => $type];

        return $n;
    }

    /** @param  array<string, mixed>  $data */
    private function connect(string $provider = 'jira', array $data = []): IssueTracker
    {
        $this->name = $this->name ?: ($provider === 'jira' ? 'SHOP' : 'acme/shop');
        $defaults = $provider === 'jira'
            ? ['base_url' => 'https://acme.atlassian.net', 'target' => 'SHOP', 'account' => 'bot@example.com', 'token' => 'FAKE-jira-token-0000'] : ['target' => 'acme/shop', 'token' => 'FAKE-token-0000'];
        $this->actingAs($this->pm)->put("/projects/CRM/integrations/{$provider}", ['push_bugs' => true, 'import_issues' => false, ...$defaults, ...$data])->assertSessionHasNoErrors();

        return IssueTracker::query()->where('provider', $provider)->sole();
    }

    /** @param  array<string, mixed>  $data */
    private function ticket(array $data = []): WorkItem
    {
        $this->travel(1)->minutes();

        return app(WorkItemService::class)->create($this->project, $this->pm, ['type' => 'bug', 'title' => 'Không lưu được đơn', ...$data]);
    }

    /** @return array{pushed: int, imported: int, updated: int, error: string|null, busy: bool} */
    private function sync(IssueTracker $tracker): array
    {
        $this->travel(5)->minutes();

        return app(IssueSync::class)->sync($tracker->refresh()->setRelation('project', $this->project->refresh()));
    }

    /** @param  array<string, mixed>  $arguments */
    private function mcp(string $tool, array $arguments): string
    {
        $this->token ??= (string) $this->postJson('/projects/CRM/tokens', ['name' => 'Agent', 'agent' => 'claude-code', 'write' => true, 'days' => 30])->assertCreated()->json('token');
        ApiToken::query()->update(['is_trusted' => true]);
        $this->app['auth']->forgetGuards();
        $result = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => $arguments]],
            ['Accept' => 'application/json, text/event-stream', 'Authorization' => "Bearer {$this->token}"])->assertOk()->json('result');
        $this->assertFalse($result['isError'] ?? false, (string) $result['content'][0]['text']);
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->pm);

        return (string) json_decode($result['content'][0]['text'], true)['batch'];
    }

    private function undo(string $batch): void
    {
        $this->post("/projects/CRM/imports/{$batch}/revert")->assertRedirect();
    }

    public function test_an_issue_that_cannot_be_read_back_is_not_created_again(): void
    {
        $tracker = $this->connect();
        $first = $this->ticket();
        $reading = fn (Request $r, string $path): bool => $r->method() === 'GET' && preg_match('~/issue/[\w-]+$~', $path) === 1;
        $this->answer = fn (Request $r, string $path) => $reading($r, $path) ? Http::response(['errorMessages' => ['Issue does not exist or you do not have permission']], 404) : null;

        foreach (range(1, 3) as $ignored) {
            $this->assertNull($this->sync($tracker)['error']);
        }

        $this->answer = fn (Request $r, string $path) => $reading($r, $path) ? Http::response([], 429) : null;
        $second = $this->ticket(['title' => 'Bug thứ hai']);
        $this->sync($tracker);
        $this->answer = null;
        $this->sync($tracker);

        $this->assertCount(2, $this->issues);
        $this->assertSame([$first->id => 'SHOP-1', $second->id => 'SHOP-2'], IssueLink::query()->orderBy('id')->pluck('external_key', 'work_item_id')->all());
        $this->assertSame(['new', 'new'], IssueLink::query()->pluck('remote_status')->all()); // đọc được rồi thì có tên trạng thái
    }

    /** Hỏi loại issue bị lỗi khi chưa gửi gì: không được coi là đứt giữa chừng rồi bỏ quên bug 30 ngày */
    public function test_a_failure_before_sending_does_not_hold_the_bug_back(): void
    {
        $tracker = $this->connect();
        $this->ticket();
        $calls = 0;
        $this->answer = function (Request $r, string $path) use (&$calls) {
            return str_contains($path, '/project/') && ++$calls === 2 ? Http::response([], 503) : null; // lần 1: đọc tên project; lần 2: loại issue
        };
        $this->assertSame('failed', $this->sync($tracker)['error']);
        $this->assertSame([], $this->issues);
        $this->answer = null;
        $this->assertSame(1, $this->sync($tracker)['pushed']);
    }

    public function test_an_unlinked_bug_is_not_sent_again_by_itself(): void
    {
        $tracker = $this->connect();
        $bug = $this->ticket();
        $this->sync($tracker);
        $this->delete("/projects/CRM/ticket/{$bug->number}/issues/".IssueLink::sole()->id)->assertSessionHasNoErrors();
        $this->assertSame([0, null], array_values(array_intersect_key($this->sync($tracker), ['pushed' => 1, 'error' => 1])));
        $this->assertCount(1, $this->issues);

        // bug khác vẫn tự gửi; người dùng tự bấm tạo issue cho bug đã gỡ thì vẫn được
        $this->ticket(['title' => 'Bug khác']);
        $this->assertSame(1, $this->sync($tracker)['pushed']);
        $this->post("/projects/CRM/ticket/{$bug->number}/issues", ['provider' => 'jira'])->assertSessionHasNoErrors();
        $this->assertCount(3, $this->issues);
    }

    public function test_a_renamed_remote_project_keeps_its_links(): void
    {
        foreach (['jira' => ['SHOP', 'STORE'], 'github' => ['acme/shop', 'acme/store'], 'gitlab' => ['acme/shop', 'acme/store']] as $provider => [$old, $new]) {
            [$this->issues, $this->name] = [[], $old];
            WorkItem::query()->forceDelete();
            $this->add('Có sẵn', '', 'new', 'Task');
            $tracker = $this->connect($provider, ['import_issues' => true]);
            $this->ticket();
            $this->sync($tracker);
            $this->assertSame([2, 2], [count($this->issues), WorkItem::count()], $provider);

            // chưa ai mở lại trang Kết nối: đồng bộ vẫn chạy và theo tên mới
            $this->name = $new;
            $this->issues[1]['state'] = 'done';
            $this->assertSame([1, null], array_values(array_intersect_key($this->sync($tracker), ['updated' => 1, 'error' => 1])), $provider);
            $this->assertSame($new, $tracker->refresh()->target);

            // bấm Lưu với tên cũ (trang mở từ trước) hay tên mới: không gửi lại, không nhập lại
            foreach ([$old, $new] as $typed) {
                $this->travel(5)->minutes();
                $this->connect($provider, ['import_issues' => true, 'target' => $typed]);
                $this->assertSame([2, 2, 2], [count($this->issues), WorkItem::count(), $tracker->links()->count()], "{$provider} {$typed}");
            }

            // sang hẳn project khác: liên kết cũ không còn đúng
            $this->remoteId++;
            $this->name = $provider === 'jira' ? 'OTHER' : 'acme/other';
            $this->connect($provider, ['push_bugs' => false, 'target' => $this->name]);
            $this->assertSame(0, $tracker->links()->count(), $provider);
            $tracker->delete();
        }
    }

    public function test_another_project_taking_the_old_name_is_not_synced(): void
    {
        $tracker = $this->connect('github');
        $bug = $this->ticket();
        $this->sync($tracker);
        $this->remoteId++;
        $this->issues[1]['state'] = 'done';
        $this->assertSame('not_found', $this->sync($tracker)['error']);
        $this->assertSame('todo', $bug->refresh()->status);
    }

    public function test_the_last_read_time_is_kept_in_utc(): void
    {
        foreach (['jira', 'gitlab', 'github'] as $provider) {
            $this->name = '';
            $tracker = $this->connect($provider, ['push_bugs' => false]);
            $this->travel(2)->days();
            $last = now()->addMinutes(5)->subHours(20);
            $this->answer = function (Request $r, string $path) use ($provider, $last) {
                if (! str_ends_with($path, $provider === 'jira' ? 'search/jql' : '/issues')) {
                    return null;
                }

                // máy chủ trả giờ theo múi giờ của chủ token; GitLab, GitHub trả từng trang 100
                $from = ((int) ($r->data()['page'] ?? 1) - 1) * 100;
                $rows = array_map(fn (int $n): array => ['n' => $n, 'at' => $last->copy()->subSeconds(300 - $n)->setTimezone('Asia/Ho_Chi_Minh')->format('Y-m-d\TH:i:s.000O')], range($from + 1, $from + ($provider === 'jira' ? 300 : 100)));

                return Http::response($provider === 'jira'
                    ? ['isLast' => true, 'issues' => array_map(fn (array $i): array => ['id' => "{$i['n']}", 'key' => "SHOP-{$i['n']}", 'fields' => ['summary' => 'x', 'status' => ['statusCategory' => ['key' => 'new']], 'project' => ['key' => 'SHOP'], 'updated' => $i['at']]], $rows)]
                    : array_map(fn (array $i): array => ['iid' => $i['n'], 'number' => $i['n'], 'title' => 'x', 'state' => 'open', 'updated_at' => $i['at']], $rows));
            };
            $this->assertNull($this->sync($tracker)['error']);
            $this->assertSame($last->toDateTimeString(), DB::table('issue_trackers')->where('id', $tracker->id)->value('since'), $provider);
            $this->answer = null;
        }
    }

    public function test_a_ticket_back_from_the_trash_catches_up_with_its_issue(): void
    {
        $tracker = $this->connect();
        $bug = $this->ticket();
        $this->sync($tracker);
        $bug->refresh()->trashWithSubtasks($this->pm);
        $this->issues[1]['state'] = 'done';
        $this->sync($tracker);

        // từ đây issue không đổi nữa nên không còn trong danh sách vừa thay đổi
        $this->answer = fn (Request $r, string $path) => str_ends_with($path, 'search/jql') ? Http::response(['issues' => [], 'isLast' => true]) : null;
        $this->sync($tracker);
        $this->post("/projects/CRM/trash/work_item/{$bug->id}/restore")->assertRedirect();
        $this->assertSame(1, $this->sync($tracker)['updated']);
        $this->assertSame('testing', $bug->refresh()->status);
        $this->assertSame(0, $this->sync($tracker)['updated']);
        $this->assertNotNull(IssueLink::sole()->synced_at);
    }

    public function test_one_rejected_bug_does_not_hold_the_others_back(): void
    {
        $tracker = $this->connect();
        $bad = $this->ticket(['title' => 'Bị chê']);
        $this->ticket(['title' => 'Bình thường']);
        $tries = 0;
        $this->answer = function (Request $r, string $path) use (&$tries) {
            if (str_ends_with($path, '/issue') && $r['fields']['summary'] === 'Bị chê') {
                $tries++;

                return Http::response(['errorMessages' => ['Thiếu trường Team']], 400);
            }

            return null;
        };
        $result = $this->sync($tracker);
        $this->assertSame([1, 'push_rejected'], [$result['pushed'], $result['error']]);
        $this->assertSame('push_rejected', $tracker->refresh()->error);
        $this->sync($tracker);
        $this->assertSame([1, 1], [$tries, count($this->issues)], 'không gửi lại bug bị từ chối ở mỗi lượt');

        // lý do nằm trong lịch sử của bug, hôm sau thử lại vẫn bị thì không ghi lặp
        $this->travel(1)->days();
        $this->sync($tracker);
        $this->assertSame(2, $tries);
        $log = AuditLog::query()->where('event', 'issue_pushed')->where('subject_id', $bad->id)->sole();
        $this->assertStringContainsString('Thiếu trường Team', (string) json_encode($log->attribute_changes, JSON_UNESCAPED_UNICODE));
        $this->assertNotSame('integrations.error.push_rejected', IssueSync::text('push_rejected', 'jira'));

        // sửa bug là gửi lại ngay
        app(WorkItemService::class)->update($bad->refresh(), $this->pm, ['title' => 'Đã sửa']);
        $result = $this->sync($tracker);
        $this->assertSame([1, null, null], [$result['pushed'], $result['error'], $tracker->refresh()->error]);
    }

    public function test_a_long_bug_is_cut_to_what_github_accepts_and_keeps_its_link(): void
    {
        $tracker = $this->connect('github');
        $bug = $this->ticket(['description' => "```\n".str_repeat('@mã ', 12000), 'steps' => str_repeat('b', 20000), 'actual' => str_repeat('c', 20000)]);
        $this->assertSame(1, $this->sync($tracker)['pushed']);
        $body = $this->issues[1]['body'];
        $this->assertLessThanOrEqual(65536, mb_strlen($body));
        $this->assertStringContainsString("[{$bug->key()}](", mb_substr($body, -300));
        $this->assertSame(0, preg_match_all('/^```/m', $body) % 2);
        $this->assertGreaterThan(65536, mb_strlen(IssueBody::for($bug->fresh(['project', 'bug'])))); // không có giới hạn thì giữ đủ
    }

    public function test_an_imported_bug_without_priority_gets_the_project_default(): void
    {
        $this->project->forceFill(['bug_priority' => 'high'])->save();
        $this->add('Lỗi từ GitLab', '', 'new');
        $this->connect('gitlab', ['import_issues' => true]);
        $this->assertSame('high', WorkItem::sole()->priority?->value);
    }

    public function test_a_purged_ticket_gives_its_issue_back_and_one_in_the_trash_keeps_it(): void
    {
        $tracker = $this->connect();
        $bug = $this->ticket();
        $this->sync($tracker);
        $other = $this->ticket(['type' => 'task']);
        $link = fn () => $this->post("/projects/CRM/ticket/{$other->number}/issues", ['provider' => 'jira', 'reference' => 'SHOP-1']);

        $this->delete("/projects/CRM/ticket/{$bug->number}")->assertRedirect();
        $link()->assertSessionHasErrors(['reference' => __('integrations.error.issue_used_trash', ['key' => 'SHOP-1', 'ticket' => $bug->key()])]);
        $this->post('/projects/CRM/trash/purge', ['items' => [['type' => 'work_item', 'id' => $bug->id]]])->assertSessionHasNoErrors();
        $link()->assertSessionHasNoErrors();
        $this->assertSame($other->id, IssueLink::sole()->work_item_id);
    }

    public function test_undoing_a_retest_brings_back_the_day_the_bug_was_closed(): void
    {
        $bug = $this->ticket();
        app(WorkItemService::class)->update($bug, $this->pm, ['status' => 'done', 'resolution' => 'fixed']);
        $closed = $bug->refresh()->resolved_at?->toDateTimeString();
        $this->travel(40)->days();

        foreach ([['tm_retest_bug', ['result' => 'not_fixed']], ['tm_update_work_item', ['status' => 'todo']]] as [$tool, $change]) {
            $batch = $this->mcp($tool, ['key' => $bug->key(), ...$change]);
            $this->assertSame(['todo', null], [$bug->refresh()->status, $bug->resolved_at]);
            $this->undo($batch);
            $this->assertSame(['done', $closed], [$bug->refresh()->status, $bug->resolved_at?->toDateTimeString()], $tool);
        }
    }

    public function test_undoing_a_bug_an_agent_opened_keeps_it_once_people_worked_on_it(): void
    {
        $open = fn (): string => $this->mcp('tm_create_bug', ['title' => 'Lỗi', 'severity' => 'major', 'steps' => '1. Mở', 'expected' => 'Vào', 'actual' => 'Trắng']);
        $attach = fn (WorkItem $bug, User $by) => Attachment::create(['project_id' => $this->project->id, 'attachable_type' => WorkItem::class, 'attachable_id' => $bug->id, 'path' => 'x', 'original_name' => 'a.png', 'mime' => 'image/png', 'size' => 1, 'uploaded_by' => $by->id]);
        $latest = fn (): WorkItem => WorkItem::query()->latest('id')->firstOrFail();

        $batch = $open();
        $this->post("/projects/CRM/ticket/{$latest()->number}/confirm");
        $this->undo($batch);
        $batch = $open();
        $attach($latest(), $this->member($this->project, ['qa']));
        $this->undo($batch);
        $this->assertSame(2, WorkItem::count());

        // evidence do chính agent gửi kèm (đứng tên người sở hữu token) không cản việc hoàn tác
        $batch = $open();
        $attach($latest(), $this->pm);
        $this->undo($batch);
        $this->assertSame(2, WorkItem::count());
    }

    public function test_a_subtask_whose_parent_is_gone_for_good_comes_back_as_a_task(): void
    {
        $parent = $this->ticket(['type' => 'task']);
        $subtask = $this->ticket(['type' => 'subtask', 'parent_id' => $parent->id]);
        $this->delete("/projects/CRM/ticket/{$subtask->number}");
        $this->delete("/projects/CRM/ticket/{$parent->number}");

        // ticket cha còn ở thùng rác: phục hồi cha trước
        $this->post("/projects/CRM/trash/work_item/{$subtask->id}/restore");
        $this->assertSoftDeleted($subtask);
        $this->post('/projects/CRM/trash/purge', ['items' => [['type' => 'work_item', 'id' => $parent->id]]]);
        $this->post("/projects/CRM/trash/work_item/{$subtask->id}/restore");
        $this->assertNotSoftDeleted($subtask);
        $this->assertSame('task', $subtask->refresh()->type->value);
        $this->get("/projects/CRM/ticket/{$subtask->key()}")->assertOk();
    }

    public function test_undoing_a_delete_does_not_leave_a_subtask_without_its_parent(): void
    {
        $parent = $this->ticket(['type' => 'task']);
        $subtask = $this->ticket(['type' => 'subtask', 'parent_id' => $parent->id]);
        $batch = $this->mcp('tm_trash_items', ['ids' => [$subtask->key()]]);
        $this->delete("/projects/CRM/ticket/{$parent->number}");
        $this->undo($batch);
        $this->assertSoftDeleted($subtask);
        $this->assertDatabaseHas('ingest_batch_items', ['entity_id' => $subtask->id, 'result' => 'revert_skipped', 'message' => __('tickets.error.restore_parent', ['key' => $parent->key()])]);

        // cả hai nằm trong một lô thì về đủ cả hai, thứ tự nào cũng vậy
        $this->post("/projects/CRM/trash/work_item/{$parent->id}/restore");
        $this->post("/projects/CRM/trash/work_item/{$subtask->id}/restore");

        foreach ([[$subtask, $parent], [$parent, $subtask]] as $order) {
            $this->undo($this->mcp('tm_trash_items', ['ids' => array_map(fn (WorkItem $w): string => $w->key(), $order)]));
            $this->assertSame([$parent->id, $subtask->id], WorkItem::query()->orderBy('id')->pluck('id')->all());
            $this->assertSame('subtask', $subtask->refresh()->type->value);
        }
    }

    public function test_moving_a_bug_to_another_test_case_drops_the_run_of_the_old_one(): void
    {
        $module = $this->project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập', 'folder' => 'login']);
        $cases = [];

        foreach ([1, 2] as $n) {
            $cases[$n] = new TestCaseModel(['project_id' => $this->project->id, 'module_id' => $module->id]);
            $cases[$n]->applyVersioned(['tc_id' => "CRM_LOGIN_TC_00{$n}", 'platform' => 'web', 'scenario' => "Kịch bản {$n}"], 'upload');
        }

        app(TestRunService::class)->create($this->project, $this->pm, ['name' => 'R', 'platform' => 'web'], [$cases[1]->id]);
        $result = TestResult::sole();
        $bug = $this->ticket(['test_result_id' => $result->id]);
        $links = fn (): array => array_values($bug->refresh()->load('bug')->bug?->only(['test_case_id', 'test_result_id', 'test_run_id']) ?? []);
        $before = [$cases[1]->id, $result->id, $result->test_run_id];

        // gửi lại đúng test case cũ: không mất gì
        $this->patch("/projects/CRM/ticket/{$bug->number}", ['test_case_id' => $cases[1]->id])->assertSessionHasNoErrors();
        $this->assertSame($before, $links());

        $batch = $this->mcp('tm_update_work_item', ['key' => $bug->key(), 'tc_id' => 'CRM_LOGIN_TC_002']);
        $this->assertSame([$cases[2]->id, null, null], $links());
        $this->undo($batch);
        $this->assertSame($before, $links());

        $this->patch("/projects/CRM/ticket/{$bug->number}", ['test_case_id' => $cases[2]->id])->assertSessionHasNoErrors();
        $this->assertSame([$cases[2]->id, null, null], $links());
    }
}
