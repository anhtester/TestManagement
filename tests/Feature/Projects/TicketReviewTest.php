<?php

namespace Tests\Feature\Projects;

use App\Integrations\IssueSync;
use App\Models\ApiToken;
use App\Models\AuditLog;
use App\Models\IssueTracker;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\SavedFilter;
use App\Models\TicketStatus;
use App\Models\User;
use App\Models\WorkItem;
use App\Queries\OverviewQuery;
use App\Queries\WorkItemQuery;
use App\Support\EditGuard;
use App\WorkItems\WorkItemService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Ticket, đồng bộ issue, thông báo: lỗi tìm thấy khi rà lần hai ngày 03-01-2027 (docs/BUGS.md) đã sửa thì không quay lại */
class TicketReviewTest extends TestCase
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

    private function send(string $url, array $data, string $method = 'patch'): TestResponse
    {
        return $this->actingAs($this->pm)->{$method}("/projects/CRM/{$url}", $data);
    }

    private function aiBug(): WorkItem
    {
        $this->mcp('tm_create_bug', ['title' => 'AI bug', 'severity' => 'major', 'steps' => 'a', 'expected' => 'b', 'actual' => 'c']);

        return WorkItem::query()->where('source', 'ai')->latest('id')->firstOrFail();
    }

    public function test_switching_tracker_target_and_back_does_not_push_second_issue(): void
    {
        $tracker = $this->connect();
        $this->ticket();
        $this->sync($tracker);
        $this->assertCount(1, $this->issues);
        $shop = $this->issues;

        [$this->name, $this->remoteId, $this->issues] = ['WEB', 20002, []];
        $this->connect('jira', ['target' => 'WEB']);

        [$this->name, $this->remoteId, $this->issues] = ['SHOP', 10001, $shop];
        $this->connect();
        $this->sync(IssueTracker::query()->sole());
        $this->assertCount(1, $this->issues, 'bug co issue thu hai o SHOP');
    }

    public function test_switching_tracker_target_and_back_does_not_import_twice(): void
    {
        $this->add('Issue cua dev', 'x', 'new');
        $this->connect('jira', ['push_bugs' => false, 'import_issues' => true]);
        $this->assertSame(1, WorkItem::query()->count());
        $shop = $this->issues;

        [$this->name, $this->remoteId, $this->issues] = ['WEB', 20002, []];
        $this->connect('jira', ['target' => 'WEB', 'push_bugs' => false, 'import_issues' => true]);
        [$this->name, $this->remoteId, $this->issues] = ['SHOP', 10001, $shop];
        $this->connect('jira', ['push_bugs' => false, 'import_issues' => true]);
        $this->assertSame(1, WorkItem::query()->count());
    }

    public function test_search_by_default_status_key_of_removed_column(): void
    {
        $item = $this->ticket(['type' => 'task', 'status' => 'testing']);
        $column = TicketStatus::query()->where('key', 'testing')->sole();
        $this->send("ticket-statuses/{$column->id}", ['move_to' => 'in_progress'], 'delete')->assertSessionHasNoErrors();
        $this->assertSame('in_progress', $item->refresh()->status);
        $this->project = $this->project->fresh();
        $this->assertSame(1, WorkItemQuery::filtered($this->project, $this->pm, ['status' => 'testing'])->count());
    }

    public function test_connection_owner_is_told_when_dev_closes_issue(): void
    {
        $tracker = $this->connect();
        $bug = $this->ticket(['assignee_id' => $this->pm->id]);
        $qa = $this->member($this->project, ['qa']);
        app(WorkItemService::class)->watch($bug, [$qa->id]);
        $this->sync($tracker);
        $this->issues[1]['state'] = 'done';
        $this->sync($tracker);
        $this->assertSame('testing', $bug->refresh()->status);
        $this->assertSame(1, $qa->notifications()->count(), 'qa');
        $this->assertSame(1, $this->pm->notifications()->count(), 'nguoi noi, dang duoc giao bug, khong duoc bao');
    }

    public function test_stale_description_does_not_overwrite_other_edit(): void
    {
        $item = $this->ticket(['type' => 'task', 'description' => 'Ban dau']);
        // A mo form, B (hay AI) luu truoc
        $seen = EditGuard::marks(['description' => 'Ban dau']);
        $this->mcp('tm_update_work_item', ['key' => $item->key(), 'description' => 'Noi dung dai cua B']);
        $this->send("ticket/{$item->key()}", ['description' => 'Cua A', 'seen' => $seen, 'changed' => ['description']]);
        $this->assertStringNotContainsString('dai cua B', (string) AuditLog::query()->get()->toJson());
        $this->assertSame('Noi dung dai cua B', $item->refresh()->description);
    }

    public function test_ticket_of_trashed_milestone_is_in_no_milestone_filter(): void
    {
        $m = Milestone::create(['project_id' => $this->project->id, 'slug' => 'r1', 'name' => 'R1']);
        $item = $this->ticket(['type' => 'task', 'milestone_id' => $m->id]);
        $this->send('plans/r1', [], 'delete');
        $m->refresh()->trashed() || $m->moveToTrash($this->pm);
        $this->assertNull($item->refresh()->milestone);
        $this->assertSame([$item->id], WorkItemQuery::filtered($this->project, $this->pm, ['milestone' => 'none'])->pluck('id')->all());
    }

    public function test_saved_filter_of_deleted_column(): void
    {
        $this->ticket(['type' => 'task', 'status' => 'in_review']);
        $this->send('saved-filters', ['name' => 'Review', 'filters' => ['status' => 'in_review', 'type' => 'task']], 'post')->assertSessionHasNoErrors();
        $column = TicketStatus::query()->where('key', 'in_review')->sole();
        $this->send("ticket-statuses/{$column->id}", ['move_to' => 'in_progress'], 'delete')->assertSessionHasNoErrors();
        $saved = SavedFilter::query()->sole()->filters;
        $this->assertSame(1, WorkItemQuery::filtered($this->project->fresh(), $this->pm, $saved)->count(), json_encode($saved));
    }

    public function test_closed_ai_bug_is_not_waiting_for_confirmation(): void
    {
        $bug = $this->aiBug();
        $this->send("ticket/{$bug->key()}/move", ['status' => 'done'], 'post')->assertSessionHasNoErrors();
        $this->assertTrue($bug->refresh()->isClosed());
        $this->assertSame(0, OverviewQuery::project($this->pm, $this->project->fresh())['attention']['unconfirmed']);
    }

    public function test_retest_fixed_keeps_second_done_column(): void
    {
        $this->send('ticket-statuses', ['name' => 'Released', 'color' => 'green', 'category' => 'done'], 'post')->assertSessionHasNoErrors();
        $this->project = $this->project->fresh();
        $bug = $this->ticket(['status' => 'released']);
        $this->send("ticket/{$bug->key()}/retests", ['result' => 'fixed'], 'post')->assertSessionHasNoErrors();
        $this->assertSame('released', $bug->refresh()->status);
    }

    public function test_bug_follows_dev_in_custom_doing_column_on_retest_not_fixed(): void
    {
        $this->send('ticket-statuses', ['name' => 'Dang sua', 'color' => 'blue', 'category' => 'doing'], 'post')->assertSessionHasNoErrors();
        $column = TicketStatus::query()->where('key', 'in_progress')->sole();
        $this->send("ticket-statuses/{$column->id}", [], 'delete')->assertSessionHasNoErrors();
        $this->project = $this->project->fresh();
        $bug = $this->ticket(['status' => 'dang_sua']);
        $this->send("ticket/{$bug->key()}/retests", ['result' => 'not_fixed'], 'post')->assertSessionHasNoErrors();
        $this->assertSame('dang_sua', $bug->refresh()->status);
    }

    public function test_failed_retest_reopens_issue_when_project_has_three_columns(): void
    {
        foreach (['testing', 'in_review', 'blocked'] as $key) {
            $column = TicketStatus::query()->where('key', $key)->sole();
            $this->send("ticket-statuses/{$column->id}", [], 'delete')->assertSessionHasNoErrors();
        }

        $this->project = $this->project->fresh();
        $tracker = $this->connect('github');
        $bug = $this->ticket();
        $this->sync($tracker);
        $this->issues[1]['state'] = 'done';
        $this->sync($tracker);
        $this->assertSame('in_progress', $bug->refresh()->status);
        $this->send("ticket/{$bug->key()}/retests", ['result' => 'not_fixed'], 'post')->assertSessionHasNoErrors();
        $sent = [];
        $this->answer = function (Request $r, string $path) use (&$sent): mixed {
            $r->method() === 'PATCH' && $sent[] = $r->data();

            return null;
        };
        $this->sync($tracker);
        $this->assertSame([['state' => 'open']], array_map(fn (array $d): array => array_intersect_key($d, ['state' => 1]), $sent));
    }

    public function test_control_failed_retest_reopens_issue_with_default_columns(): void
    {
        $tracker = $this->connect('github');
        $bug = $this->ticket();
        $this->sync($tracker);
        $this->issues[1]['state'] = 'done';
        $this->sync($tracker);
        $this->assertSame('testing', $bug->refresh()->status);
        $this->send("ticket/{$bug->key()}/retests", ['result' => 'not_fixed'], 'post')->assertSessionHasNoErrors();
        $sent = [];
        $this->answer = function (Request $r, string $path) use (&$sent): mixed {
            $r->method() === 'PATCH' && $sent[] = $r->data();

            return null;
        };
        $this->sync($tracker);
        $this->assertSame([['state' => 'open']], array_map(fn (array $d): array => array_intersect_key($d, ['state' => 1]), $sent));
    }

    public function test_agent_mentioning_token_owner_notifies(): void
    {
        $item = $this->ticket(['type' => 'task']);
        $this->mcp('tm_add_comment', ['key' => $item->key(), 'body' => "@{$this->pm->name} can ban xem giup"]);
        $this->assertSame(1, $this->pm->notifications()->count());
    }

    public function test_developer_moves_closed_bug_between_done_columns(): void
    {
        $this->send('ticket-statuses', ['name' => 'Released', 'color' => 'green', 'category' => 'done'], 'post')->assertSessionHasNoErrors();
        $this->project = $this->project->fresh();
        $dev = $this->member($this->project, ['developer']);
        $bug = $this->ticket(['status' => 'done', 'assignee_id' => $dev->id]);
        $this->actingAs($dev)->post("/projects/CRM/ticket/{$bug->key()}/move", ['status' => 'released'])->assertRedirect();
    }

    public function test_second_member_with_same_name_mentioned_later_is_notified(): void
    {
        $a = $this->member($this->project, ['qa']);
        $b = $this->member($this->project, ['qa']);
        User::query()->whereKey([$a->id, $b->id])->update(['name' => 'Nguyen An']);
        $item = $this->ticket(['type' => 'task']);
        $this->send("ticket/{$item->key()}", ['description' => '@Nguyen An xem', 'mentions' => [$a->id]]);
        $this->send("ticket/{$item->key()}", ['description' => '@Nguyen An xem, @Nguyen An nua', 'mentions' => [$b->id]]);
        $this->assertSame([1, 1], [$a->notifications()->count(), $b->notifications()->count()]);
    }
}
