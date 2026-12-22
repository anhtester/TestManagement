<?php

namespace Tests\Feature\Api;

use App\Models\Attachment;
use App\Models\BugRetest;
use App\Models\IngestBatch;
use App\Models\Project;
use App\Models\TestCase as TestCaseModel;
use App\Models\TestResult;
use App\Models\TestRun;
use App\Models\User;
use App\Models\WorkItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Cổng AI cho lần chạy và bug, qua MCP và REST: đúng quyền, hoàn tác được, test case đã chạy thì không xoá được. */
class RunApiTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private Project $project;

    private User $qa;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->project = $this->project();
        $this->qa = $this->member($this->project, ['qa']);
        $module = $this->project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập']);

        foreach (['001' => 'web', '002' => 'web', '003' => 'mobile'] as $n => $platform) {
            (new TestCaseModel(['project_id' => $this->project->id, 'module_id' => $module->id]))
                ->applyVersioned(['tc_id' => "CRM_LOGIN_TC_{$n}", 'platform' => $platform, 'scenario' => "Kịch bản {$n}", 'tags' => ['@Smoke']], 'upload');
        }

        $this->token = $this->token($this->qa);
    }

    private function token(User $user): string
    {
        return (string) $this->actingAs($user)->postJson('/projects/CRM/tokens', ['name' => 'Agent', 'agent' => 'claude-code', 'write' => true, 'days' => 30])->assertCreated()->json('token');
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function use(string $tool, array $arguments, ?string $token = null): array
    {
        $this->app['auth']->forgetGuards();
        $result = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => $arguments]],
            ['Accept' => 'application/json, text/event-stream', 'Authorization' => 'Bearer '.($token ?? $this->token)])->assertOk()->json('result');

        return $result['isError'] ? ['error' => $result['content'][0]['text']] : json_decode($result['content'][0]['text'], true);
    }

    /** @param  array<string, mixed>  $arguments */
    private function attachment(array $arguments): array
    {
        $this->app['auth']->forgetGuards();
        $result = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'tm_view_attachment', 'arguments' => $arguments]],
            ['Accept' => 'application/json, text/event-stream', 'Authorization' => 'Bearer '.$this->token])->assertOk()->json('result');

        return [$result['isError'], $result['content'][0]];
    }

    public function test_agent_looks_at_evidence_and_finds_the_bug_already_open()
    {
        $this->use('tm_create_run', ['name' => 'R', 'platform' => 'web', 'filter' => ['tag' => '@Smoke']]);
        $this->use('tm_report_result', ['run' => 'CRM-R1', 'results' => [['tc_id' => 'CRM_LOGIN_TC_001', 'result' => 'fail', 'actual' => 'Trắng']]]);
        $this->use('tm_create_bug', ['title' => 'Trang trắng', 'tc_id' => 'CRM_LOGIN_TC_001', 'run' => 'CRM-R1']);
        $result = TestResult::query()->where('result', 'fail')->sole();
        $file = function (string $name, string $mime, string $content, $owner): void {
            Storage::disk('local')->put("x/{$name}", $content);
            $owner->attachments()->create(['project_id' => $this->project->id, 'path' => "x/{$name}", 'original_name' => $name, 'mime' => $mime, 'size' => strlen($content)]);
        };
        $image = imagecreatetruecolor(3200, 1800);
        ob_start();
        imagepng($image);
        $file('loi.png', 'image/png', (string) ob_get_clean(), $result);
        $file('log.txt', 'text/plain', 'Lỗi 500', $result);
        $file('quay.webm', 'video/webm', 'x', WorkItem::sole());

        [$failed, $content] = $this->attachment(['run' => 'CRM-R1', 'tc_id' => 'CRM_LOGIN_TC_001', 'name' => 'loi.png']);
        $this->assertSame([false, 'image', 'image/jpeg'], [$failed, $content['type'], $content['mimeType']]);
        $this->assertSame([1568, 882], array_slice(getimagesizefromstring(base64_decode($content['data'])), 0, 2));
        $this->assertSame('Lỗi 500', $this->attachment(['run' => 'CRM-R1', 'tc_id' => 'CRM_LOGIN_TC_001', 'name' => 'log.txt'])[1]['text']);
        $this->assertSame(['quay.webm'], $this->use('tm_get_work_item', ['key' => 'CRM-1'])['attachments']);
        $this->assertTrue($this->attachment(['key' => 'CRM-1', 'name' => 'quay.webm'])[0]);
        $this->assertTrue($this->attachment(['key' => 'CRM-1', 'name' => 'loi.png'])[0]); // file của chỗ khác

        $open = fn (array $filter): int => $this->use('tm_search_work_items', ['type' => 'bug', ...$filter])['total'];
        $this->assertSame([1, 0, 0], [$open(['tc_id' => 'CRM_LOGIN_TC_001', 'state' => 'open']), $open(['tc_id' => 'CRM_LOGIN_TC_002']), $open(['tc_id' => 'CRM_LOGIN_TC_001', 'state' => 'closed'])]);
    }

    private function revert(IngestBatch $batch): void
    {
        $this->actingAs($this->qa)->post("/projects/CRM/imports/{$batch->code}/revert")->assertRedirect();
    }

    public function test_agent_runs_tests_attaches_evidence_and_opens_a_bug()
    {
        $made = $this->use('tm_create_run', ['name' => 'Login · Smoke', 'platform' => 'web', 'filter' => ['tag' => '@Smoke']]);
        $this->assertSame('CRM-R1', $made['results'][0]['key']);
        $this->assertSame(2, TestRun::sole()->results()->count()); // chỉ test case cùng nền tảng
        $this->assertStringContainsString('CRM_X_TC_9', $this->use('tm_create_run', ['name' => 'x', 'platform' => 'web', 'tc_ids' => ['CRM_X_TC_9']])['results'][0]['message']);

        $reported = $this->use('tm_report_result', ['run' => 'CRM-R1', 'finish' => true, 'results' => [
            ['tc_id' => 'CRM_LOGIN_TC_001', 'result' => 'fail', 'failed_step' => '2 · b', 'actual' => 'Trang trắng'],
            ['tc_id' => 'CRM_LOGIN_TC_002', 'result' => 'pass'],
            ['tc_id' => 'CRM_LOGIN_TC_003', 'result' => 'pass'],
            ['tc_id' => 'CRM_LOGIN_TC_099', 'result' => 'pass'],
            ['tc_id' => 'CRM_LOGIN_TC_002', 'result' => 'fail', 'note' => 'AKIAABCDEFGHIJKLMNOP'],
        ]]);
        $this->assertSame(['updated', 'updated', 'blocked', 'blocked', 'blocked'], array_column($reported['results'], 'result'));
        $this->assertSame('open', TestRun::sole()->status); // còn dòng hỏng thì chưa đóng
        $this->assertSame(['claude-code', 'ai'], [TestResult::where('result', 'fail')->sole()->agent, TestResult::where('result', 'fail')->sole()->source]);
        $this->assertSame('unchanged', $this->use('tm_report_result', ['run' => 'CRM-R1', 'results' => [['tc_id' => 'CRM_LOGIN_TC_002', 'result' => 'pass']]])['status']);

        // evidence đi thẳng tới URL ký, không qua MCP
        $upload = $this->use('tm_request_upload', ['run' => 'CRM-R1', 'tc_id' => 'CRM_LOGIN_TC_001', 'name' => 'log.txt', 'size' => 5]);
        $this->assertStringContainsString('curl', $upload['command']);
        $this->call('PUT', $upload['url'], server: ['HTTP_ACCEPT' => 'application/json'], content: 'hello')->assertOk()->assertJson(['done' => true]);
        $this->assertSame(TestResult::class, Attachment::sole()->attachable_type);

        $bug = $this->use('tm_create_bug', ['title' => 'Trang trắng', 'severity' => 'major', 'tc_id' => 'CRM_LOGIN_TC_001', 'run' => 'CRM-R1', 'steps' => '1. Mở', 'expected' => 'Vào', 'actual' => 'Trắng']);
        $this->assertSame('CRM-1', $bug['results'][0]['key']);
        $detail = $this->use('tm_get_work_item', ['key' => 'CRM-1'])['bug'];
        $this->assertSame(['CRM_LOGIN_TC_001', 'CRM-R1', false], [$detail['tc_id'], $detail['run'], $detail['confirmed']]);
        $this->actingAs($this->qa)->get('/projects/CRM/tickets/list?confirm=waiting')->assertInertia(fn ($p) => $p->where('items.total', 1)->where('items.data.0.unconfirmed', true));
        $this->post('/projects/CRM/ticket/CRM-1/confirm')->assertRedirect();
        $this->get('/projects/CRM/tickets/list?confirm=waiting')->assertInertia(fn ($p) => $p->where('items.total', 0));

        $this->assertSame('applied', $this->use('tm_retest_bug', ['key' => 'CRM-1', 'result' => 'fixed', 'run' => 'CRM-R1'])['status']);
        $this->assertSame('done', WorkItem::sole()->status);
        $this->assertSame(['pass' => 1, 'fail' => 1], array_intersect_key($this->use('tm_get_run', ['run' => 'CRM-R1'])['stats'], ['pass' => 1, 'fail' => 1]));
        $this->assertSame(1, $this->use('tm_search_runs', ['status' => 'open'])['total']);

        // test case đã có lần chạy: chỉ chuyển Deprecated được
        $this->assertStringContainsString('Deprecated', $this->use('tm_trash_items', ['ids' => ['CRM_LOGIN_TC_001']])['results'][0]['message'] ?? $this->use('tm_trash_items', ['ids' => ['CRM_LOGIN_TC_001']])['error'] ?? '');
    }

    public function test_developers_token_cannot_write_runs()
    {
        $this->use('tm_create_run', ['name' => 'x', 'platform' => 'web']);
        $dev = $this->token($this->member($this->project, ['developer']));
        $this->app['auth']->forgetGuards();
        $this->withToken($dev)->getJson('/api/v1/projects/CRM/runs')->assertOk()->assertJsonPath('data.0.key', 'CRM-R1');
        $this->withToken($dev)->postJson('/api/v1/projects/CRM/runs', ['name' => 'y', 'platform' => 'web'])->assertOk()->assertJsonPath('data.status', 'blocked');
        $this->withToken($dev)->postJson('/api/v1/projects/CRM/runs/CRM-R1/results', ['results' => [['tc_id' => 'CRM_LOGIN_TC_001', 'result' => 'pass']]])->assertOk()->assertJsonPath('data.status', 'blocked');
        $this->withToken($dev)->postJson('/api/v1/projects/CRM/uploads', ['run' => 'CRM-R1', 'tc_id' => 'CRM_LOGIN_TC_001', 'name' => 'a.png', 'size' => 5])->assertForbidden();
        $this->assertSame([1, 0], [TestRun::count(), TestResult::count()]);
    }

    public function test_batches_of_results_and_retests_can_be_undone()
    {
        $this->use('tm_create_run', ['name' => 'x', 'platform' => 'web', 'tc_ids' => ['CRM_LOGIN_TC_001']]);
        $this->use('tm_report_result', ['run' => 'CRM-R1', 'results' => [['tc_id' => 'CRM_LOGIN_TC_001', 'result' => 'pass'], ['tc_id' => 'CRM_LOGIN_TC_002', 'result' => 'pass']]]);
        $this->use('tm_report_result', ['run' => 'CRM-R1', 'results' => [['tc_id' => 'CRM_LOGIN_TC_001', 'result' => 'fail', 'actual' => 'Sai']]]);
        [$create, $first, $second] = IngestBatch::orderBy('id')->get()->all();
        $value = fn () => TestResult::orderBy('id')->get()->map(fn (TestResult $r) => $r->result?->value)->all();

        $this->revert($second);
        $this->assertSame(['pass', 'pass'], $value());
        $this->assertNotNull(TestResult::orderBy('id')->first()->executed_at);

        $this->revert($create); // đã có kết quả: giữ lần chạy
        $this->assertSame('revert_skipped', $create->items()->sole()->result);
        $this->revert($first);
        $this->assertSame([null], $value()); // TC_002 do lô thêm vào thì bỏ ra

        $this->use('tm_create_bug', ['title' => 'B', 'severity' => 'minor', 'steps' => 'x', 'expected' => 'x', 'actual' => 'x']);
        $this->use('tm_retest_bug', ['key' => 'CRM-1', 'result' => 'fixed']);
        $this->revert(IngestBatch::latest('id')->first());
        $this->assertSame(['todo', null, 0], [WorkItem::sole()->status, WorkItem::sole()->bug->resolution, BugRetest::count()]);
    }
}
