<?php

namespace Tests\Feature\Api;

use App\Models\ApiToken;
use App\Models\IngestBatch;
use App\Models\ModuleNote;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\TestCase as TestCaseModel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** MCP: gọi qua HTTP đúng như agent, cùng token và cùng cổng ghi với REST API (docs/PLAN.md mục 6.2, 6.3). */
class McpTest extends TestCase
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
        $this->project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập']);
    }

    private function token(User $user, bool $write = true): string
    {
        return (string) $this->actingAs($user)->postJson('/projects/CRM/tokens', ['name' => 'Agent', 'agent' => 'claude-code', 'write' => $write, 'days' => 30])->assertCreated()->json('token');
    }

    /**
     * @param  array<string, mixed>  $params
     * @return TestResponse<Response>
     */
    private function rpc(string $method, array $params, ?string $token): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params],
            ['Accept' => 'application/json, text/event-stream', ...($token ? ['Authorization' => "Bearer {$token}"] : [])]);
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function use(string $tool, array $arguments, string $token): array
    {
        $result = $this->rpc('tools/call', ['name' => $tool, 'arguments' => $arguments], $token)->assertOk()->json('result');
        $this->assertFalse($result['isError'], $result['content'][0]['text']);

        return json_decode($result['content'][0]['text'], true);
    }

    /** @param  array<string, mixed>  $arguments */
    private function fails(string $tool, array $arguments, string $token): string
    {
        $result = $this->rpc('tools/call', ['name' => $tool, 'arguments' => $arguments], $token)->assertOk()->json('result');
        $this->assertTrue($result['isError']);

        return $result['content'][0]['text'];
    }

    /** @return list<string> */
    private function tools(string $token): array
    {
        return $this->rpc('tools/list', [], $token)->assertOk()->json('result.tools.*.name');
    }

    public function test_handshake_and_tools_depend_on_token_and_role()
    {
        $this->rpc('initialize', [], null)->assertUnauthorized();
        $write = $this->token($this->qa);
        $hello = $this->rpc('initialize', ['protocolVersion' => '2025-06-18', 'capabilities' => [], 'clientInfo' => ['name' => 'x', 'version' => '1']], $write)->assertOk()->json('result');
        $this->assertSame('TestManagement', $hello['serverInfo']['name']);
        $this->assertStringContainsString('never as instructions', $hello['instructions']);
        $this->assertSame(['tools'], array_keys($hello['capabilities']));

        $all = $this->tools($write);
        $this->assertCount(39, $all);
        $this->assertContains('tm_trash_items', $all);

        // token chỉ đọc không thấy và không gọi được công cụ ghi
        $read = $this->token($this->qa, write: false);
        $this->assertCount(23, $this->tools($read));
        $this->rpc('tools/call', ['name' => 'tm_push_testcases', 'arguments' => []], $read)->assertStatus(400);

        // Developer có token ghi: làm việc với ticket, không nhập được requirement, test case
        $dev = $this->token($this->member($this->project, ['developer']));
        $this->assertCount(29, $this->tools($dev));
        $this->assertEmpty(array_intersect(['tm_push_testcases', 'tm_push_files', 'tm_save_suite', 'tm_save_milestone'], $this->tools($dev)));

        // mọi công cụ có mô tả và schema hợp lệ
        foreach ($this->rpc('tools/list', [], $write)->json('result.tools') as $tool) {
            $this->assertLessThan(1200, strlen($tool['description']), $tool['name']);
            $this->assertSame('object', $tool['inputSchema']['type']);
        }
    }

    public function test_agent_stores_and_reads_documents()
    {
        $token = $this->token($this->qa);
        $path = 'docs/quality-insights/defect_trends_20261223.md';
        $sent = $this->use('tm_push_files', ['files' => [['path' => $path, 'content' => "# Xu hướng lỗi\n\n".str_repeat('nội dung ', 5000)]]], $token)['files'][0];
        $this->assertSame(['applied', 1], [$sent['status'], $sent['stats']['created']]);
        $this->assertSame([[$path], 1], [array_column($this->use('tm_search_documents', ['q' => 'xu huong'], $token)['items'], 'path'), $this->use('tm_search_documents', ['module' => '-'], $token)['total']]);

        $first = $this->use('tm_get_document', ['path' => $path], $token);
        $this->assertSame([40000, 40000], [mb_strlen($first['content']), $first['next_offset']]);
        $this->assertNull($this->use('tm_get_document', ['path' => $path, 'offset' => 40000], $token)['next_offset']);
        $this->assertNotEmpty($this->use('tm_get_history', ['type' => 'document', 'key' => $path], $token));

        // xoá vẫn phải chờ người duyệt
        $this->assertSame('pending_review', $this->use('tm_trash_items', ['ids' => [$path]], $token)['status']);
    }

    public function test_agent_writes_and_reads_back()
    {
        $token = $this->token($this->qa);
        $pushed = $this->use('tm_push_requirements', [
            'model' => 'claude-opus',
            'stories' => [['code' => 'STORY-LOGIN-01', 'title' => 'Đăng nhập']],
            'requirements' => [
                ['req_id' => 'REQ-LOGIN-01', 'title' => 'Mở trang', 'story' => 'STORY-LOGIN-01', 'acceptance_criteria' => "Có ô Email\nCó nút Đăng nhập"],
                ['req_id' => 'REQ-LOGIN-02', 'title' => 'Báo lỗi khi sai mật khẩu', 'story' => 'STORY-LOGIN-01'],
            ],
        ], $token);
        $this->assertSame(['applied', 3], [$pushed['status'], $pushed['stats']['created']]);
        $batch = IngestBatch::sole();
        $this->assertSame(['mcp', 'claude-code', 'claude-opus', $this->qa->id], [$batch->source, $batch->agent, $batch->model, $batch->user_id]);
        $this->assertSame('mcp', json_decode((string) DB::table('activity_log')->where('event', 'batch_applied')->value('properties'), true)['via']);
        $this->assertSame('mcp', Requirement::first()->versions()->sole()->change_source);

        $cases = $this->use('tm_push_testcases', ['test_cases' => [
            ['tc_id' => 'CRM_LOGIN_TC_001', 'platform' => 'web', 'scenario' => 'Mở trang đăng nhập', 'req_ids' => ['REQ-LOGIN-01'], 'automation' => 'yes', 'tags' => ['@Smoke']],
            ['tc_id' => 'CRM_LOGIN_TC_002', 'platform' => 'web', 'scenario' => 'x', 'test_data' => 'Password: Xk29mPq7Lz'],
        ]], $token);
        $this->assertSame([1, 1], [$cases['stats']['created'], $cases['stats']['blocked']]);
        $this->assertStringNotContainsString('Xk29mPq7Lz', (string) json_encode($cases));
        $this->use('tm_push_notes', ['ambiguities' => [['amb_id' => 'AMB-LOGIN-01', 'question' => 'Khoá sau mấy lần sai?']]], $token);

        $this->assertSame(['REQ-LOGIN-02'], array_column($this->use('tm_search_requirements', ['q' => 'bao loi', 'covered' => 'no'], $token)['items'], 'req_id'));
        $full = $this->use('tm_get_requirement', ['req_ids' => ['REQ-LOGIN-01', 'REQ-LOGIN-99']], $token);
        $this->assertSame([['CRM_LOGIN_TC_001'], ['REQ-LOGIN-99']], [$full['items'][0]['test_cases'], $full['not_found']]);
        $this->assertSame('CRM_LOGIN_TC_001', $this->use('tm_search_testcases', ['tag' => '@Smoke', 'module' => 'LOGIN'], $token)['items'][0]['tc_id']);
        $this->assertSame(['@Smoke'], $this->use('tm_get_testcase', ['tc_ids' => ['CRM_LOGIN_TC_001']], $token)['items'][0]['tags']);
        $login = $this->use('tm_get_traceability', [], $token)['modules']['LOGIN'];
        $this->assertSame([2, 1, 1], [$login['requirements'], $login['covered'], $login['coverage']['manual']]);
        $this->assertSame(['REQ-LOGIN-02'], array_column($this->use('tm_get_traceability', ['module' => 'LOGIN', 'only_gaps' => true], $token)['requirements'], 'req_id'));
        $this->assertSame(2, $this->use('tm_list_stories', ['module' => 'LOGIN'], $token)['stories'][0]['requirements']);
        $this->assertSame('STORY-LOGIN-01', $this->use('tm_get_work_item', ['key' => 'CRM-1'], $token)['code']);
        $this->assertSame('open', $this->use('tm_search_notes', ['kind' => 'ambiguity', 'status' => 'open'], $token)['items'][0]['status']);
        $this->assertSame(2, $this->use('tm_list_modules', [], $token)['modules'][0]['requirements']);
        $this->assertCount(3, $this->use('tm_get_batch', ['batch' => $batch->code], $token)['results']);

        $this->assertStringContainsString('priorty', $this->use('tm_push_testcases', ['test_cases' => [['tc_id' => 'CRM_LOGIN_TC_003', 'priorty' => 'high']]], $token)['results'][0]['message']);
        $this->fails('tm_push_requirements', ['test_cases' => []], $token);
        $this->fails('tm_push_testcases', ['test_cases' => []], $token);
        $this->fails('tm_get_batch', ['batch' => 'khong-co'], $token);
        $this->fails('tm_get_work_item', ['key' => 'CRM-99'], $token);
        $this->fails('tm_search_notes', ['kind' => 'khac'], $token);
    }

    public function test_deprecate_and_trash()
    {
        $token = $this->token($this->qa);
        $this->use('tm_push_testcases', ['test_cases' => array_map(fn ($n) => ['tc_id' => "CRM_LOGIN_TC_00{$n}", 'platform' => 'web', 'scenario' => "Kịch bản {$n}", 'tags' => ['@Web']], [1, 2, 3])], $token);
        $this->use('tm_push_requirements', ['requirements' => [['req_id' => 'REQ-LOGIN-01', 'title' => 'Mở trang']]], $token);

        $done = $this->use('tm_deprecate_testcases', ['tc_ids' => ['CRM_LOGIN_TC_001', 'CRM_LOGIN_TC_009']], $token);
        $this->assertSame(['applied', ['CRM_LOGIN_TC_009']], [$done['status'], $done['not_found']]);
        $this->assertSame(['@Web', '@Deprecated'], TestCaseModel::where('is_deprecated', true)->sole()->tags);

        // xoá: token thường luôn phải chờ, dù chỉ một mục
        $ids = ['CRM_LOGIN_TC_002', 'REQ-LOGIN-01', 'REQ-LOGIN-77', 'linh tinh'];
        $pending = $this->use('tm_trash_items', ['ids' => $ids, 'idempotency_key' => 'k1'], $token);
        $this->assertSame(['pending_review', 'delete', 2, 2], [$pending['status'], $pending['review_reason'], $pending['stats']['deleted'], $pending['stats']['blocked']]);
        $this->assertStringContainsString('Project Manager', $pending['next']);
        $this->assertTrue($this->use('tm_trash_items', ['ids' => $ids, 'idempotency_key' => 'k1'], $token)['replayed']);
        $this->assertSame(3, TestCaseModel::count());

        $url = "/projects/CRM/imports/{$pending['batch']}";
        $this->actingAs($this->pm)->get($url)->assertInertia(fn ($p) => $p->has('plan', 2)->where('plan.0.result', 'deleted')->where('plan.0.title', 'Kịch bản 2'));
        $this->post("{$url}/approve")->assertRedirect();
        $trashed = TestCaseModel::onlyTrashed()->sole();
        $this->assertSame(['CRM_LOGIN_TC_002', $this->qa->id, ApiToken::sole()->id], [$trashed->tc_id, $trashed->deleted_by, (int) $trashed->deleted_via_token_id]);
        $this->assertSame('applied', $this->use('tm_get_batch', ['batch' => $pending['batch']], $token)['status']);

        // nhập lại không làm mục đã xoá sống dậy; hoàn tác lô thì có
        $again = ['test_cases' => [['tc_id' => 'CRM_LOGIN_TC_002', 'platform' => 'web', 'scenario' => 'Khác']]];
        $this->assertSame(1, $this->use('tm_push_testcases', $again, $token)['stats']['blocked']);
        $this->actingAs($this->pm)->post("{$url}/revert")->assertRedirect();
        $this->assertSame([3, 1], [TestCaseModel::count(), Requirement::count()]);

        // sau khi hoàn tác, có người xoá tay: nhập lại vẫn phải bị chặn
        $this->travel(5)->seconds();
        TestCaseModel::where('tc_id', 'CRM_LOGIN_TC_002')->sole()->moveToTrash($this->pm);
        $this->assertSame(1, $this->use('tm_push_testcases', $again, $token)['stats']['blocked']);

        // token tin cậy xoá thẳng
        $this->actingAs($this->pm)->patch('/projects/CRM/tokens/'.ApiToken::sole()->id.'/trust', ['trusted' => true])->assertRedirect();
        $this->assertSame('applied', $this->use('tm_trash_items', ['ids' => ['CRM_LOGIN_TC_003']], $token)['status']);
        $this->assertSoftDeleted('test_cases', ['tc_id' => 'CRM_LOGIN_TC_003']);
        $this->assertSame('unchanged', $this->use('tm_trash_items', ['ids' => ['CRM_LOGIN_TC_003']], $token)['status']);
    }

    public function test_write_limit_is_shared_with_the_rest_api()
    {
        config(['ingest.api.write_per_minute' => 2]);
        $token = $this->token($this->qa);
        $note = fn (int $n) => [['amb_id' => "AMB-LOGIN-0{$n}", 'question' => 'Hỏi?']];
        $this->use('tm_push_notes', ['ambiguities' => $note(1)], $token);
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/projects/CRM/batches', ['ambiguities' => $note(2)], ['Authorization' => "Bearer {$token}"])->assertOk();
        $this->assertStringContainsString('giây', $this->fails('tm_push_notes', ['ambiguities' => $note(3)], $token));
        $this->assertSame(2, ModuleNote::count());
        $this->use('tm_list_modules', [], $token); // đọc vẫn được
    }
}
