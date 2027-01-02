<?php

namespace Tests\Feature\Projects;

use App\Enums\WorkItemType;
use App\Integrations\IssueBody;
use App\Integrations\IssueSync;
use App\Models\AuditLog;
use App\Models\IssueLink;
use App\Models\IssueTracker;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkItem;
use App\WorkItems\WorkItemService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Đồng bộ ticket với Jira, GitLab, GitHub (máy chủ giả bằng Http::fake, có giữ trạng thái issue) */
class IssueSyncTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private const JIRA_TOKEN = 'FAKE-jira-token-0000';

    private Project $project;

    private User $pm;

    /** @var array<string, array<string, mixed>> issue đang có bên kia, theo mã (CRM-1) hoặc số (1) */
    private array $issues = [];

    /** @var list<array{0: string, 1: string, 2: array<mixed>}> mọi lệnh ghi đã nhận */
    private array $writes = [];

    /** @var int khác 200: mọi lệnh gọi trả mã này */
    private int $status = 200;

    private bool $cutAfterCreate = false;

    /** Project Jira không có trường mức ưu tiên */
    private bool $noPriority = false;

    /** @var list<string> nhóm trạng thái quy trình Jira cho chuyển tới */
    private array $steps = ['new', 'indeterminate', 'done'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-24 03:00:00');
        $this->project = $this->project();
        $this->pm = $this->member($this->project, ['project_manager']);
        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            $url = parse_url($request->url());

            if ($request->method() !== 'GET') {
                $this->writes[] = [$request->method(), (string) $url['path'], $request->data()];
            }

            return match (true) {
                $this->status !== 200 => Http::response(['message' => 'x'], $this->status),
                $url['host'] === 'acme.atlassian.net' => $this->jira($request, substr($url['path'], strlen('/rest/api/2/'))),
                $url['host'] === 'gitlab.com' => $this->gitlab($request, rawurldecode(substr($url['path'], strlen('/api/v4/')))),
                default => $this->github($request, substr($url['path'], 1)),
            };
        });
    }

    private function jira(Request $r, string $path): mixed
    {
        $names = ['new' => 'To Do', 'indeterminate' => 'In Progress', 'done' => 'Done'];
        $json = fn (array $i): array => ['id' => $i['id'], 'key' => $i['key'], 'fields' => [
            'summary' => $i['title'], 'description' => $i['description'] ?? null, 'issuetype' => ['name' => $i['type'] ?? 'Bug'], 'priority' => ['name' => $i['priority'] ?? 'High'],
            'status' => ['name' => $names[$i['state']], 'statusCategory' => ['id' => 9, 'key' => $i['state']]], 'project' => ['key' => 'SHOP'], 'updated' => now()->toIso8601String(),
        ]];

        if ($path === 'myself') {
            return Http::response(['displayName' => 'Bot QA']);
        }

        if ($path === 'project/SHOP') {
            return Http::response(['key' => 'SHOP', 'issueTypes' => [['name' => 'Task', 'subtask' => false], ['name' => 'Bug', 'subtask' => false], ['name' => 'Sub-task', 'subtask' => true]]]);
        }

        if ($path === 'search/jql') {
            $jql = (string) $r['jql'];

            return str_contains($jql, 'sai cú pháp') ? Http::response(['errorMessages' => ['Error in the JQL Query']], 400)
                : Http::response(['issues' => array_values(array_map($json, array_filter($this->issues, fn ($i) => ! str_contains($jql, 'statusCategory != Done') || $i['state'] !== 'done'))), 'isLast' => true]);
        }

        if ($path === 'issue') {
            $n = count($this->issues) + 1;
            $f = $r['fields'];

            if ($this->noPriority && isset($f['priority'])) {
                return Http::response(['errorMessages' => [], 'errors' => ['priority' => "Field 'priority' cannot be set."]], 400);
            }

            $this->issues["SHOP-{$n}"] = ['id' => (string) (1000 + $n), 'key' => "SHOP-{$n}", 'title' => $f['summary'], 'description' => $f['description'], 'type' => $f['issuetype']['name'], 'priority' => $f['priority']['name'] ?? 'Medium', 'state' => 'new'];

            return $this->cutAfterCreate ? Http::failedConnection() : Http::response(['id' => (string) (1000 + $n), 'key' => "SHOP-{$n}"], 201);
        }

        preg_match('~^issue/([\w-]+)(/transitions)?$~', $path, $m);
        $key = array_key_first(array_filter($this->issues, fn ($i) => in_array($m[1] ?? '', [$i['id'], $i['key']], true)));

        if ($key === null) {
            return Http::response(['errorMessages' => ['Issue does not exist']], 404);
        }

        if (! isset($m[2])) {
            return Http::response($json($this->issues[$key]));
        }

        if ($r->method() === 'GET') {
            return Http::response(['transitions' => array_map(fn ($g) => ['id' => "t-{$g}", 'to' => ['name' => $names[$g], 'statusCategory' => ['key' => $g]]], $this->steps)]);
        }

        $this->issues[$key]['state'] = substr($r['transition']['id'], 2);

        return Http::response('', 204);
    }

    private function gitlab(Request $r, string $path): mixed
    {
        $json = fn (array $i): array => ['iid' => $i['iid'], 'title' => $i['title'], 'description' => $i['description'] ?? '', 'state' => $i['state'], 'labels' => $i['labels'] ?? [], 'web_url' => "https://gitlab.com/acme/shop/-/issues/{$i['iid']}", 'updated_at' => now()->toIso8601String()];
        preg_match('~^projects/acme/shop/issues(?:/(\d+))?$~', $path, $m);

        return match (true) {
            $path === 'user' => Http::response(['username' => 'bot']),
            $path === 'projects/acme/shop' => Http::response(['path_with_namespace' => 'acme/shop', 'issues_access_level' => 'enabled']),
            $m !== [] && $r->method() === 'POST' => Http::response($json($this->issues[] = ['iid' => count($this->issues) + 1, 'state' => 'opened', 'title' => $r['title'], 'description' => $r['description'], 'labels' => explode(',', (string) ($r['labels'] ?? ''))]), 201),
            isset($m[1]) && $r->method() === 'PUT' => Http::response($json($this->issues[(int) $m[1] - 1] = ['state' => $r['state_event'] === 'close' ? 'closed' : 'opened'] + $this->issues[(int) $m[1] - 1])),
            isset($m[1]) => isset($this->issues[(int) $m[1] - 1]) ? Http::response($json($this->issues[(int) $m[1] - 1])) : Http::response(['message' => '404'], 404),
            $m !== [] => Http::response(array_values(array_map($json, array_filter($this->issues, fn ($i) => ($r->data()['state'] ?? '') !== 'opened' || $i['state'] === 'opened')))),
            default => Http::response(['message' => '404'], 404),
        };
    }

    private function github(Request $r, string $path): mixed
    {
        $json = fn (array $i): array => ['number' => $i['number'], 'title' => $i['title'], 'body' => $i['body'], 'state' => $i['state'], 'labels' => [], 'html_url' => "https://github.com/acme/shop/issues/{$i['number']}", ...(isset($i['pr']) ? ['pull_request' => ['url' => 'x']] : [])];
        preg_match('~^repos/acme/shop/issues(?:/(\d+))?$~', $path, $m);

        return match (true) {
            $path === 'user' => Http::response(['login' => 'bot']),
            $path === 'repos/acme/shop' => Http::response(['full_name' => 'acme/shop', 'has_issues' => true]),
            $m !== [] && $r->method() === 'POST' => Http::response($json($this->issues[] = ['number' => count($this->issues) + 1, 'state' => 'open', 'title' => $r['title'], 'body' => $r['body']]), 201),
            // GitHub thật: issue đã xoá trả 410, đọc pull request bằng token chỉ có quyền Issues trả 403
            isset($m[1]) && isset($this->issues[(int) $m[1] - 1]['answers']) => Http::response(['message' => 'x'], $this->issues[(int) $m[1] - 1]['answers']),
            isset($m[1]) && ! isset($this->issues[(int) $m[1] - 1]) => Http::response(['message' => 'Not Found'], 404),
            isset($m[1]) && $r->method() === 'PATCH' => Http::response($json($this->issues[(int) $m[1] - 1] = ['state' => $r['state']] + $this->issues[(int) $m[1] - 1])),
            isset($m[1]) => Http::response($json($this->issues[(int) $m[1] - 1])),
            $m !== [] => Http::response(array_values(array_map($json, $this->issues))),
            default => Http::response(['message' => 'Not Found'], 404),
        };
    }

    /** @param  array<string, mixed>  $data */
    private function connect(string $provider = 'jira', array $data = []): IssueTracker
    {
        $defaults = $provider === 'jira'
            ? ['base_url' => 'https://acme.atlassian.net/browse/SHOP-1', 'target' => 'shop', 'account' => 'bot@example.com', 'token' => self::JIRA_TOKEN]
            : ['target' => 'acme/shop', 'token' => 'FAKE-token-0000'];
        $this->actingAs($this->pm)->put("/projects/CRM/integrations/{$provider}", ['push_bugs' => true, 'import_issues' => false, ...$defaults, ...$data])->assertSessionHasNoErrors();

        return IssueTracker::query()->where('provider', $provider)->sole();
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $extra
     */
    private function ticket(array $data = [], array $extra = []): WorkItem
    {
        $this->travel(1)->minutes();

        return app(WorkItemService::class)->create($this->project, $this->pm, ['type' => 'bug', 'title' => 'Không lưu được đơn', ...$data], [], $extra);
    }

    /** @return array{pushed: int, imported: int, updated: int, error: string|null, busy: bool} */
    private function sync(IssueTracker $tracker): array
    {
        $this->travel(5)->minutes();

        return app(IssueSync::class)->sync($tracker->fresh()?->setRelation('project', $this->project->fresh()) ?? $tracker);
    }

    private function column(WorkItem $item): string
    {
        return $item->fresh()->status;
    }

    public function test_the_project_manager_connects_jira_and_the_token_never_leaves_the_server(): void
    {
        $body = ['base_url' => 'https://acme.atlassian.net', 'target' => 'SHOP', 'account' => 'bot@example.com', 'token' => self::JIRA_TOKEN, 'push_bugs' => true, 'import_issues' => false];

        foreach (['qa', 'developer', 'ba'] as $role) {
            $this->actingAs($this->member($this->project, [$role]))->get('/projects/CRM/integrations')->assertForbidden();
            $this->put('/projects/CRM/integrations/jira', $body)->assertForbidden();
        }

        $tracker = $this->connect();
        $this->assertSame(['https://acme.atlassian.net', 'SHOP', 'Bot QA', 'Bug', null], [$tracker->base_url, $tracker->target, $tracker->login, $tracker->bug_type, $tracker->error]);
        $this->assertStringNotContainsString(self::JIRA_TOKEN, (string) DB::table('issue_trackers')->value('token'));
        $page = $this->get('/projects/CRM/integrations')->assertOk()->assertInertia(fn ($p) => $p->component('projects/integrations')
            ->where('trackers.jira.target', 'SHOP')->where('trackers.jira.token_hint', '…0000')->where('trackers.gitlab', null)->where('others.ci', null));
        $this->assertStringNotContainsString(self::JIRA_TOKEN, (string) $page->getContent());
        $this->assertTrue(AuditLog::query()->where('event', 'tracker_connected')->exists());
        Http::assertSent(fn (Request $r) => $r->hasHeader('Authorization', 'Basic '.base64_encode('bot@example.com:'.self::JIRA_TOKEN)));

        // đổi máy chủ mà để trống token: không gửi token cũ sang nơi mới
        $this->put('/projects/CRM/integrations/jira', ['base_url' => 'https://other.example.com', 'token' => ''] + $body)->assertSessionHasErrors('token');
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'other.example.com'));

        $this->delete('/projects/CRM/integrations/jira')->assertSessionHasNoErrors();
        $this->assertSame(0, IssueTracker::count());
    }

    public function test_wrong_settings_are_explained_at_the_right_field(): void
    {
        $this->actingAs($this->pm);
        $body = ['base_url' => 'https://acme.atlassian.net', 'target' => 'SHOP', 'account' => 'bot@example.com', 'token' => self::JIRA_TOKEN, 'push_bugs' => true, 'import_issues' => false];

        foreach ([['base_url', ['base_url' => 'http://169.254.169.254']], ['target', ['target' => '12']], ['target', ['target' => 'NOPE']], ['account', ['account' => '']], ['token', ['token' => '']], ['bug_type', ['bug_type' => 'Sự cố']],
            ['import_filter', ['import_issues' => true, 'import_filter' => 'sai cú pháp']]] as [$field, $change]) {
            $this->put('/projects/CRM/integrations/jira', $change + $body)->assertSessionHasErrors($field);
        }

        $this->status = 401;
        $this->put('/projects/CRM/integrations/jira', $body)->assertSessionHasErrors('token');
        $this->assertSame(0, IssueTracker::count());
    }

    public function test_new_bugs_go_to_jira_once_and_statuses_follow_both_ways(): void
    {
        $this->ticket(['title' => 'Bug có từ trước']);
        $this->travel(1)->minutes();
        $tracker = $this->connect();
        $bug = $this->ticket(['description' => "## Bước\n\n1. Bấm **Lưu**"]);
        $this->ticket(['type' => 'task', 'title' => 'Viết tài liệu']);
        $this->ticket(['title' => 'AI thấy lỗi'], ['source' => 'ai']);

        $this->assertSame(1, $this->sync($tracker)['pushed']);
        $this->assertSame(0, $this->sync($tracker)['pushed']);
        $this->assertSame(['SHOP-1'], array_keys($this->issues));
        $this->assertStringContainsString("h2. Bước\n\n# Bấm *Lưu*", $this->issues['SHOP-1']['description']);
        $this->assertStringContainsString("[{$bug->key()}|", $this->issues['SHOP-1']['description']);
        $this->assertSame([$bug->id], IssueLink::query()->pluck('work_item_id')->all());
        $this->assertStringStartsWith('Tạo từ TestManagement', IssueBody::for($this->ticket(['type' => 'task', 'title' => 'Không mô tả']))); // không mở đầu bằng đường kẻ trống

        // bên này bắt đầu làm: Jira theo
        app(WorkItemService::class)->update($bug->fresh(), $this->pm, ['status' => 'in_progress']);
        $this->assertSame(1, $this->sync($tracker)['updated']);
        $this->assertSame('indeterminate', $this->issues['SHOP-1']['state']);

        // Dev đóng ở Jira: bug chờ QA kiểm lại chứ chưa xong
        $this->issues['SHOP-1']['state'] = 'done';
        $this->assertSame(1, $this->sync($tracker)['updated']);
        $this->assertSame('testing', $this->column($bug));
        $this->assertSame('done', $this->issues['SHOP-1']['state']);
        $this->assertSame(0, $this->sync($tracker)['updated']);

        // retest không đạt, trả về cột đang làm (cùng nhóm với chờ test): Jira cũng phải mở lại, không thì Dev không biết
        app(WorkItemService::class)->update($bug->fresh(), $this->pm, ['status' => 'in_progress']);
        $this->assertSame(1, $this->sync($tracker)['updated']);
        $this->assertSame('indeterminate', $this->issues['SHOP-1']['state']);

        // Dev xong rồi tự mở lại khi QA chưa test: bug về cột đang làm
        $this->issues['SHOP-1']['state'] = 'done';
        $this->sync($tracker);
        $this->assertSame('testing', $this->column($bug));
        $this->issues['SHOP-1']['state'] = 'indeterminate';
        $this->sync($tracker);
        $this->assertSame('in_progress', $this->column($bug));

        // QA tự kéo sang chờ test khi issue còn đang làm: issue giữ nguyên
        app(WorkItemService::class)->update($bug->fresh(), $this->pm, ['status' => 'testing']);
        $this->assertSame(0, $this->sync($tracker)['updated']);
        $this->assertSame(['indeterminate', 'testing'], [$this->issues['SHOP-1']['state'], $this->column($bug)]);

        // trả hẳn về đầu
        app(WorkItemService::class)->update($bug->fresh(), $this->pm, ['status' => 'todo']);
        $this->sync($tracker);
        $this->assertSame('new', $this->issues['SHOP-1']['state']);
        $this->assertTrue(AuditLog::query()->where('event', 'issue_synced')->exists());
    }

    public function test_priority_goes_along_and_a_project_without_that_field_still_gets_the_bug(): void
    {
        $tracker = $this->connect();
        $this->ticket(['priority' => 'critical']);
        $this->sync($tracker);
        $this->noPriority = true;
        $this->ticket(['priority' => 'high']);
        $this->assertNull($this->sync($tracker)['error']);
        $this->assertSame(['Highest', 'Medium'], array_column($this->issues, 'priority'));
        // GitLab, GitHub không có trường ưu tiên: ghi trong mô tả
        $this->assertStringContainsString('High', IssueBody::for(WorkItem::query()->latest('id')->firstOrFail(), true));
    }

    public function test_jira_issues_are_imported_once_with_type_status_and_safe_text(): void
    {
        $this->issues = [
            'SHOP-1' => ['id' => '1001', 'key' => 'SHOP-1', 'title' => 'Giỏ hàng sai tổng', 'description' => "h2. Bước\n* mở giỏ", 'state' => 'indeterminate'],
            'SHOP-2' => ['id' => '1002', 'key' => 'SHOP-2', 'title' => 'Làm trang mới', 'type' => 'Story', 'state' => 'new'],
            'SHOP-3' => ['id' => '1003', 'key' => 'SHOP-3', 'title' => 'Xong từ lâu', 'state' => 'done'],
        ];
        $tracker = $this->connect(data: ['import_issues' => true]);
        $items = WorkItem::query()->orderBy('id')->get()->keyBy('title');
        $this->assertCount(2, $items);
        $this->assertSame(WorkItemType::Bug, $items['Giỏ hàng sai tổng']->type);
        $this->assertSame('in_progress', $items['Giỏ hàng sai tổng']->status);
        $this->assertSame("## Bước\n- mở giỏ", $items['Giỏ hàng sai tổng']->description);
        $this->assertSame(WorkItemType::Story, $items['Làm trang mới']->type);
        $this->assertSame([], $this->writes); // bug nhập về không gửi ngược lại

        // xoá ticket, gỡ liên kết: không nhập lại
        $this->delete("/projects/CRM/ticket/{$items['Làm trang mới']->number}");
        $link = IssueLink::query()->where('external_key', 'SHOP-1')->sole();
        $this->delete("/projects/CRM/ticket/{$items['Giỏ hàng sai tổng']->number}/issues/{$link->id}")->assertSessionHasNoErrors();
        $this->issues['SHOP-4'] = ['id' => '1004', 'key' => 'SHOP-4', 'title' => 'Mới', 'state' => 'new'];
        $this->assertSame(1, $this->sync($tracker)['imported']);
        $this->assertSame(0, $this->sync($tracker)['imported']);
    }

    public function test_a_jira_type_the_project_lacks_is_added_to_the_project(): void
    {
        $this->issues = [
            'SHOP-1' => ['id' => '1001', 'key' => 'SHOP-1', 'title' => 'Tìm nhanh hơn', 'type' => 'Improvement', 'state' => 'new'],
            'SHOP-2' => ['id' => '1002', 'key' => 'SHOP-2', 'title' => 'Lọc nhanh hơn', 'type' => 'improvement', 'state' => 'new'],
            'SHOP-3' => ['id' => '1003', 'key' => 'SHOP-3', 'title' => 'Việc con', 'type' => 'Sub-task', 'state' => 'new'],
        ];
        $this->connect(data: ['import_issues' => true]);
        $keys = WorkItem::query()->orderBy('id')->get()->mapWithKeys(fn (WorkItem $w) => [$w->title => $w->typeKey()])->all();
        $this->assertEquals(['Tìm nhanh hơn' => 'improvement', 'Lọc nhanh hơn' => 'improvement', 'Việc con' => 'task'], $keys);
        $this->assertEqualsIgnoringCase('Improvement', $this->project->ticketTypes()->sole()->name);
    }

    public function test_an_interrupted_create_is_not_repeated_and_a_missing_workflow_step_is_shown_on_the_ticket(): void
    {
        $tracker = $this->connect();
        $bug = $this->ticket();
        $this->cutAfterCreate = true;
        $this->assertSame('connection', $this->sync($tracker)['error']);
        $this->assertSame('connection', $tracker->fresh()->error);
        $this->cutAfterCreate = false;
        $this->sync($tracker);
        $this->sync($tracker);
        $this->assertCount(1, $this->issues, 'không tạo issue thứ hai cho cùng một bug');

        // người dùng tự nối với issue đã lỡ tạo
        $this->post("/projects/CRM/ticket/{$bug->number}/issues", ['provider' => 'jira', 'reference' => 'https://acme.atlassian.net/browse/SHOP-1'])->assertSessionHasNoErrors();
        $this->steps = ['done'];
        app(WorkItemService::class)->update($bug->fresh(), $this->pm, ['status' => 'in_progress']);
        $this->assertNull($this->sync($tracker)['error']);
        $this->assertSame('no_transition', IssueLink::sole()->error);
        $this->get("/projects/CRM/ticket/{$bug->key()}")->assertInertia(fn ($p) => $p->where('issues.0.error', 'no_transition')->where('issues.0.key', 'SHOP-1')->where('trackers.0.provider', 'jira'));
    }

    public function test_an_issue_created_before_the_connection_dropped_joins_its_own_ticket_when_importing(): void
    {
        $tracker = $this->connect(data: ['import_issues' => true]);
        $bug = $this->ticket();
        $this->cutAfterCreate = true;
        $this->sync($tracker);
        $this->cutAfterCreate = false;
        $this->sync($tracker);

        $this->assertSame([1, 1], [WorkItem::count(), count($this->issues)]);
        $this->assertSame([$bug->id, 'pushed'], [IssueLink::sole()->work_item_id, IssueLink::sole()->origin]);
    }

    public function test_reconnecting_the_same_project_keeps_tickets_matched_to_their_issues(): void
    {
        $tracker = $this->connect(data: ['import_issues' => true]);
        $this->issues['SHOP-1'] = ['id' => '1001', 'key' => 'SHOP-1', 'title' => 'Issue bên Jira', 'state' => 'new'];
        $this->sync($tracker);
        $this->ticket();
        $this->sync($tracker);
        $this->assertSame([2, 2], [WorkItem::count(), IssueLink::count()]);

        $this->actingAs($this->pm)->delete('/projects/CRM/integrations/jira')->assertSessionHasNoErrors();
        $this->assertSame(0, IssueLink::count());
        $tracker = $this->connect(data: ['import_issues' => true]);
        $this->sync($tracker);

        $this->assertSame([2, 2, 0], [WorkItem::count(), IssueLink::count(), DB::table('issue_link_archives')->count()]);
    }

    public function test_a_ticket_is_sent_or_linked_by_hand_and_every_mistake_is_explained(): void
    {
        $this->connect('gitlab', ['push_bugs' => false]);
        $task = $this->ticket(['type' => 'task', 'title' => 'Nhờ @lan xem', 'description' => "/close\n@lan ơi, email a@b.vn"]);
        $other = $this->ticket(['type' => 'task', 'title' => 'Khác']);
        $url = "/projects/CRM/ticket/{$task->number}/issues";

        $this->actingAs($this->pm)->post($url, ['provider' => 'gitlab'])->assertSessionHasNoErrors();
        $this->assertCount(1, $this->issues);
        // lệnh nhanh và @tên không có tác dụng bên GitLab, email giữ nguyên
        $this->assertDoesNotMatchRegularExpression('~^/close~m', $this->issues[0]['description']);
        $this->assertStringNotContainsString(' @lan', ' '.$this->issues[0]['description']);
        $this->assertStringContainsString('a@b.vn', $this->issues[0]['description']);

        $this->post($url, ['provider' => 'gitlab'])->assertSessionHasNoErrors();
        $this->assertCount(1, $this->issues, 'bấm hai lần chỉ một issue');
        $otherUrl = "/projects/CRM/ticket/{$other->number}/issues";
        $this->post($otherUrl, ['provider' => 'gitlab', 'reference' => 'abc'])->assertSessionHasErrors('reference');
        $this->post($otherUrl, ['provider' => 'gitlab', 'reference' => '#99'])->assertSessionHasErrors('reference');
        $this->post($otherUrl, ['provider' => 'gitlab', 'reference' => '#1'])->assertSessionHasErrors('reference');
        $this->post($otherUrl, ['provider' => 'jira'])->assertNotFound();

        // người không sửa được ticket thì không đụng tới issue
        $stranger = User::factory()->create();
        $this->actingAs($stranger)->post($otherUrl, ['provider' => 'gitlab'])->assertForbidden();
        $link = IssueLink::sole();
        $this->actingAs($this->pm)->delete("{$otherUrl}/{$link->id}")->assertNotFound();
        $this->status = 403;
        $this->post("{$url}/{$link->id}/sync")->assertSessionHasErrors('issue');
    }

    public function test_gitlab_and_github_issues_open_and_close_with_the_ticket(): void
    {
        foreach (['gitlab' => ['closed', 'opened', 'state'], 'github' => ['closed', 'open', 'state']] as $provider => [$closed, $open]) {
            $this->issues = [];
            $tracker = $this->connect($provider);
            $bug = $this->ticket(['title' => "Lỗi {$provider}"]);
            $this->sync($tracker);
            $this->assertCount(1, $this->issues);

            // đang làm: hai nơi này không có trạng thái giữa chừng, không gọi gì thêm
            $before = count($this->writes);
            app(WorkItemService::class)->update($bug->fresh(), $this->pm, ['status' => 'in_progress']);
            $this->sync($tracker);
            $this->assertCount($before, $this->writes);

            $this->issues[0]['state'] = $closed;
            $this->sync($tracker);
            $this->assertSame('testing', $this->column($bug));
            app(WorkItemService::class)->update($bug->fresh(), $this->pm, ['status' => 'done']);
            $this->sync($tracker);
            $this->assertSame($closed, $this->issues[0]['state']);
            app(WorkItemService::class)->update($bug->fresh(), $this->pm, ['status' => 'todo']);
            $this->sync($tracker);
            $this->assertSame($open, $this->issues[0]['state']);
            $tracker->delete();
        }
    }

    public function test_pull_requests_are_not_imported_from_github(): void
    {
        $this->issues = [['number' => 1, 'title' => 'Lỗi thật', 'body' => '', 'state' => 'open'], ['number' => 2, 'title' => 'PR', 'body' => '', 'state' => 'open', 'pr' => true]];
        $this->connect('github', ['import_issues' => true]);
        $this->assertSame(['Lỗi thật'], WorkItem::query()->pluck('title')->all());
    }

    /** Gặp khi chạy thật với GitHub 25-12-2026 */
    public function test_deleted_issues_pull_requests_and_links_of_other_repos_are_explained(): void
    {
        $issue = fn (int $n, array $more = []): array => ['number' => $n, 'title' => "Issue {$n}", 'body' => '', 'state' => 'open', ...$more];
        $this->issues = [$issue(1), $issue(2, ['pr' => true, 'answers' => 403]), $issue(3, ['pr' => true]), $issue(4, ['answers' => 410])];
        $tracker = $this->connect('github', ['push_bugs' => false]);
        $task = $this->ticket(['type' => 'task']);
        $url = "/projects/CRM/ticket/{$task->number}/issues";
        $this->actingAs($this->pm);
        $try = fn (string $reference) => $this->post($url, ['provider' => 'github', 'reference' => $reference]);

        foreach (['https://github.com/acme/khac/issues/1', 'https://gitlab.com/acme/shop/-/issues/1', 'acme/khac/issues/1'] as $other) {
            $try($other)->assertSessionHasErrors(['reference' => __('integrations.error.other_target', ['target' => 'acme/shop'])]);
        }

        foreach (['#2', '#3'] as $pull) {
            $try($pull)->assertSessionHasErrors(['reference' => __('integrations.error.pull_request', ['key' => $pull])]);
        }

        // giờ "Sửa lần cuối" là lúc người dùng sửa cấu hình, không phải lúc tự đồng bộ
        $edited = $tracker->fresh()?->updated_at;
        $this->sync($tracker);
        $this->assertTrue($edited?->equalTo($tracker->fresh()?->updated_at));
        $this->assertTrue($tracker->fresh()?->checked_at?->isAfter($edited));

        $try('#4')->assertSessionHasErrors(['reference' => __('integrations.error.issue_missing', ['key' => '#4', 'target' => 'acme/shop'])]);
        $this->assertSame(0, IssueLink::count());

        // issue đã nối rồi mới bị xoá: ticket ghi đúng lý do, không hứa tự thử lại
        $try('https://github.com/Acme/shop/issues/1#issuecomment-5')->assertSessionHasNoErrors();
        $this->issues[0]['answers'] = 410;
        app(WorkItemService::class)->update($task->fresh(), $this->pm, ['status' => 'done']);
        $this->sync($tracker);
        $this->assertSame('not_found', IssueLink::sole()->error);
    }

    public function test_jira_and_gitlab_only_link_issues_of_the_connected_project(): void
    {
        $this->issues = ['SHOP-1' => ['id' => '1001', 'key' => 'SHOP-1', 'title' => 'Có sẵn', 'state' => 'new']];
        $jira = $this->connect('jira', ['push_bugs' => false]);
        $url = "/projects/CRM/ticket/{$this->ticket(['type' => 'task'])->number}/issues";
        $this->actingAs($this->pm);

        foreach (['KAN-1', 'https://khac.atlassian.net/browse/SHOP-1'] as $other) {
            $this->post($url, ['provider' => 'jira', 'reference' => $other])->assertSessionHasErrors(['reference' => __('integrations.error.other_target', ['target' => 'SHOP'])]);
        }

        $jira->delete();
        $this->issues = [];
        $this->connect('gitlab', ['push_bugs' => false]);
        $this->post($url, ['provider' => 'gitlab', 'reference' => 'https://gitlab.com/acme/khac/-/issues/1'])->assertSessionHasErrors(['reference' => __('integrations.error.other_target', ['target' => 'acme/shop'])]);
    }

    public function test_the_background_task_skips_paused_connections_and_stops_when_the_owner_loses_access(): void
    {
        $tracker = $this->connect();
        $this->ticket();
        $this->patch('/projects/CRM/integrations/jira', ['is_active' => false])->assertSessionHasNoErrors();
        $this->travel(10)->minutes();
        $this->artisan('issues:sync')->assertSuccessful();
        $this->assertSame([], $this->issues);

        $this->patch('/projects/CRM/integrations/jira', ['is_active' => true]);
        $this->pm->forceFill(['disabled_at' => now()])->save();
        Cache::flush();
        $this->travel(10)->minutes();
        $this->artisan('issues:sync');
        $this->assertSame('owner', $tracker->fresh()->error);
        $this->assertSame([], $this->issues);
        $this->assertSame(1, AuditLog::query()->where('event', 'tracker_sync_failed')->count());
    }

    public function test_the_api_tells_agents_which_external_issue_a_ticket_has(): void
    {
        $this->connect('gitlab');
        $bug = $this->ticket();
        $this->post("/projects/CRM/ticket/{$bug->number}/issues", ['provider' => 'gitlab']);
        $token = (string) $this->postJson('/projects/CRM/tokens', ['name' => 'Agent', 'agent' => 'claude-code', 'write' => false, 'days' => 30])->assertCreated()->json('token');
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson("/api/v1/projects/CRM/work-items/{$bug->key()}")->assertOk()
            ->assertJsonPath('data.external_issues.0.provider', 'gitlab')->assertJsonPath('data.external_issues.0.key', '#1');
    }
}
