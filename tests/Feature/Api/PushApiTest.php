<?php

namespace Tests\Feature\Api;

use App\Models\ApiToken;
use App\Models\IngestBatch;
use App\Models\ModuleNote;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\TestCase as TestCaseModel;
use App\Models\User;
use App\Models\WorkItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** REST API và token: phạm vi, ghi theo lô, idempotent, hàng chờ duyệt (docs/PLAN.md mục 6.2, 9.1). */
class PushApiTest extends TestCase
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

    /** Tạo token đúng như trên web; trả về chuỗi token */
    private function token(User $user, bool $write = true, int $days = 30): string
    {
        return (string) $this->actingAs($user)->postJson('/projects/CRM/tokens', ['name' => 'Máy của '.$user->name, 'agent' => 'claude-code', 'write' => $write, 'days' => $days])
            ->assertCreated()->json('token');
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $headers
     * @return TestResponse<JsonResponse>
     */
    private function api(string $method, string $path, string $token, array $data = [], array $headers = []): TestResponse
    {
        $this->app['auth']->forgetGuards(); // mỗi lần gọi API là một người lạ cầm token

        return $this->json($method, '/api/v1/'.$path, $data, ['Authorization' => "Bearer {$token}", ...$headers]);
    }

    /** @return array<string, mixed> */
    private function tc(int $n, array $data = []): array
    {
        return ['tc_id' => sprintf('CRM_LOGIN_TC_%03d', $n), 'platform' => 'web', 'scenario' => "Kịch bản {$n}", ...$data];
    }

    /** @param  callable(int): array<string, mixed>  $row */
    private function rows(int $count, callable $row): array
    {
        return ['test_cases' => array_map($row, range(1, $count))];
    }

    public function test_agent_pushes_a_batch_and_reads_it_back()
    {
        $token = $this->token($this->qa);
        $this->assertStringContainsString('|tm_', $token);
        $response = $this->api('POST', 'projects/CRM/batches', $token, [
            'model' => 'claude-opus',
            'stories' => [['code' => 'STORY-LOGIN-01', 'title' => 'Giao diện']],
            'requirements' => [['req_id' => 'REQ-LOGIN-01', 'title' => 'Mở trang', 'story' => 'STORY-LOGIN-01', 'platforms' => ['web']]],
            'test_cases' => [
                $this->tc(1, ['req_ids' => ['REQ-LOGIN-01'], 'steps' => "1. Mở trang\n2. Nhìn", 'priority' => 'High', 'tags' => ['@Smoke']]),
                $this->tc(2, ['priorty' => 'High']),
                ['tc_id' => 'sai'],
            ],
        ])->assertOk();

        $this->assertSame(['created' => 3, 'updated' => 0, 'unchanged' => 0, 'blocked' => 2], $response->json('data.stats'));
        $this->assertSame(['created', 'created', 'created', 'blocked', 'blocked'], $response->json('data.results.*.result'));
        $this->assertStringContainsString('priorty', $response->json('data.results.3.message'));

        $case = TestCaseModel::sole();
        // xuống dòng lưu như một ô bảng Markdown
        $this->assertSame(['1. Mở trang<br>2. Nhìn', 'high', $this->qa->id], [$case->steps, $case->priority->value, $case->created_by]);
        $this->assertSame('STORY-LOGIN-01', Requirement::sole()->story->external_code);
        $this->assertSame(1, $case->requirements()->count());

        $batch = IngestBatch::sole();
        $this->assertSame(['api', 'claude-code', 'claude-opus', $this->qa->id, ApiToken::sole()->id], [$batch->source, $batch->agent, $batch->model, $batch->user_id, $batch->token_id]);
        $this->assertSame('api', $case->versions()->sole()->change_source);
        $log = DB::table('activity_log')->where('event', 'batch_applied')->sole();
        $this->assertSame([$this->qa->id, 'api'], [(int) $log->causer_id, json_decode($log->properties, true)['via']]);

        $item = $this->api('GET', 'projects/CRM/test-cases/CRM_LOGIN_TC_001', $token)->assertOk()->json('data');
        $this->assertSame(['LOGIN', ['REQ-LOGIN-01'], 1], [$item['module'], $item['req_ids'], $item['version']]);
        $this->assertSame(['CRM_LOGIN_TC_001'], $this->api('GET', 'projects/CRM/test-cases?tag=@Smoke&q=kich ban', $token)->assertOk()->json('data.*.tc_id'));
        $this->assertSame(['CRM_LOGIN_TC_001'], $this->api('GET', 'projects/CRM/requirements/REQ-LOGIN-01', $token)->assertOk()->json('data.test_cases'));
        $this->assertSame([1, 1], [$this->api('GET', 'projects/CRM/modules', $token)->json('data.0.test_cases'), $this->api('GET', 'projects/CRM/stories', $token)->json('data.0.requirements')]);
        $this->assertSame($batch->code, $this->api('GET', "projects/CRM/batches/{$batch->code}", $token)->assertOk()->json('data.batch'));
    }

    public function test_resending_is_safe_and_partial_rows_keep_other_fields()
    {
        $token = $this->token($this->qa);
        $body = ['test_cases' => [$this->tc(1, ['steps' => 'Bước', 'priority' => 'low'])]];
        $first = $this->api('POST', 'projects/CRM/batches', $token, $body, ['Idempotency-Key' => 'a1'])->assertOk();
        $again = $this->api('POST', 'projects/CRM/batches', $token, $body, ['Idempotency-Key' => 'a1'])->assertOk();
        $this->assertSame([$first->json('data'), true], [$again->json('data'), $again->json('meta.replayed')]);
        $this->api('POST', 'projects/CRM/batches', $token, ['test_cases' => [$this->tc(2)]], ['Idempotency-Key' => 'a1'])->assertStatus(409);

        // cùng nội dung, không có khoá: không tạo phiên bản, không để lại lô
        $same = $this->api('POST', 'projects/CRM/batches', $token, $body)->assertOk();
        $this->assertSame([null, ['unchanged']], [$same->json('data.batch'), $same->json('data.results.*.result')]);
        $this->assertSame([1, 1], [IngestBatch::count(), TestCaseModel::sole()->version]);

        // chỉ gửi trường cần sửa: trường khác giữ nguyên; null thì xoá trống. Token tin cậy vì 1/1 test case là vượt 30%
        ApiToken::query()->update(['is_trusted' => true]);
        $this->api('POST', 'projects/CRM/batches', $token, ['test_cases' => [['tc_id' => 'CRM_LOGIN_TC_001', 'priority' => 'high', 'steps' => null]]])->assertOk();
        $case = TestCaseModel::sole();
        $this->assertSame([2, 'high', null, 'Kịch bản 1'], [$case->version, $case->priority->value, $case->steps, $case->scenario]);
    }

    public function test_token_is_limited_to_its_project_ability_and_owner()
    {
        $other = $this->project('BK');
        $read = $this->token($this->qa, write: false);
        $this->api('GET', 'me', $read)->assertOk()->assertJsonPath('data.project.code', 'CRM')->assertJsonPath('data.abilities', ['read']);
        $this->api('POST', 'projects/CRM/batches', $read, ['test_cases' => [$this->tc(1)]])->assertForbidden();
        $this->api('GET', 'projects/BK/modules', $read)->assertNotFound();
        $this->api('GET', 'me', 'tm_khong-co-that')->assertUnauthorized();

        // phiên đăng nhập web không dùng được cho API
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->pm, 'web')->getJson('/api/v1/me')->assertUnauthorized();

        // Developer tạo được token nhưng không có quyền nhập
        $dev = $this->member($this->project, ['developer']);
        $this->api('POST', 'projects/CRM/batches', $this->token($dev), ['test_cases' => [$this->tc(1)]])->assertForbidden();
        $this->assertSame(0, TestCaseModel::count());

        // hết hạn, chủ bị khoá, chủ rời dự án: token hết tác dụng
        ApiToken::query()->where('tokenable_id', $this->qa->id)->update(['expires_at' => now()->subMinute()]);
        $this->api('GET', 'me', $read)->assertUnauthorized();
        $fresh = $this->token($this->qa);
        $this->qa->forceFill(['disabled_at' => now()])->save();
        $this->api('GET', 'me', $fresh)->assertUnauthorized();
        $this->qa->forceFill(['disabled_at' => null])->save();
        DB::table('model_has_roles')->where('model_id', $this->qa->id)->delete();
        $this->api('GET', 'me', $fresh)->assertForbidden();
        $this->assertNotNull($other->id);
    }

    public function test_answers_keep_accented_text_and_slashes_readable()
    {
        $this->project->update(['name' => 'Bán hàng / CRM']);

        $this->assertStringContainsString('Bán hàng / CRM', $this->api('GET', 'me', $this->token($this->qa))->assertOk()->getContent());
        // cả câu báo lỗi, do bộ xử lý lỗi trả về
        $this->assertStringNotContainsString('\\u', $this->api('GET', 'me', 'tm_khong-co-that')->assertUnauthorized()->getContent());
    }

    public function test_batch_frame_is_validated()
    {
        $token = $this->token($this->qa);
        config(['ingest.api.max_rows' => 2, 'ingest.api.max_kb' => 1]);
        $this->api('POST', 'projects/CRM/batches', $token, [])->assertUnprocessable();
        $this->api('POST', 'projects/CRM/batches', $token, ['testcases' => []])->assertUnprocessable();
        $this->api('POST', 'projects/CRM/batches', $token, ['test_cases' => ['a' => 1]])->assertUnprocessable();
        $this->api('POST', 'projects/CRM/batches', $token, $this->rows(3, fn ($n) => ['tc_id' => "x{$n}"]))->assertUnprocessable();
        $this->api('POST', 'projects/CRM/batches', $token, ['test_cases' => [$this->tc(1, ['steps' => str_repeat('a', 2000)])]])->assertStatus(413);
        $this->assertSame(0, IngestBatch::count());
    }

    public function test_secrets_are_blocked_and_never_stored()
    {
        $token = $this->token($this->qa);
        $response = $this->api('POST', 'projects/CRM/batches', $token, ['test_cases' => [
            $this->tc(1, ['test_data' => 'Password: Xk29mPq7Lz']), // nghi ngờ: API không có bước xác nhận nên cũng chặn
            $this->tc(2, ['test_data' => $token]),                 // dán nhầm chính token của hệ thống
        ]])->assertOk();
        $this->assertSame(['blocked', 'blocked'], $response->json('data.results.*.result'));
        $this->assertSame(0, TestCaseModel::count());
        $this->assertStringNotContainsString('Xk29mPq7Lz', (string) json_encode([DB::table('ingest_batches')->get(), DB::table('ingest_batch_items')->get(), DB::table('activity_log')->get()]));
    }

    public function test_dangerous_batch_waits_for_review_and_is_written_after_approval()
    {
        $token = $this->token($this->qa);
        $this->api('POST', 'projects/CRM/batches', $token, $this->rows(40, fn ($n) => $this->tc($n)))->assertOk();

        // 9 mục Deprecated: ghi thẳng (dưới 10 mục và dưới 30% module)
        $deprecate = fn (int $n) => ['tc_id' => sprintf('CRM_LOGIN_TC_%03d', $n), 'tags' => ['@Deprecated']];
        $this->api('POST', 'projects/CRM/batches', $token, $this->rows(9, $deprecate))->assertOk();
        $this->assertSame(9, TestCaseModel::where('is_deprecated', true)->count());

        $payload = ['test_cases' => [...array_map(fn ($n) => $deprecate($n + 10), range(1, 10)), $this->tc(50, ['test_data' => 'Password: Xk29mPq7Lz'])]];
        $pending = $this->api('POST', 'projects/CRM/batches', $token, $payload)->assertStatus(202);
        $this->assertSame(['pending_review', 'bulk_deprecate', 'pending'], [$pending->json('data.status'), $pending->json('data.review_reason'), $pending->json('data.results.0.result')]);
        $this->assertSame(9, TestCaseModel::where('is_deprecated', true)->count());
        $batch = IngestBatch::where('status', 'pending_review')->sole();
        $this->assertStringNotContainsString('Xk29mPq7Lz', (string) DB::table('ingest_batches')->where('id', $batch->id)->value('payload'));

        // QA xem được lô của mình nhưng không duyệt được
        $url = "/projects/CRM/imports/{$batch->code}";
        $this->actingAs($this->qa)->get($url)->assertOk()->assertInertia(fn ($p) => $p->where('batch.can_review', false)->has('plan', 10)->where('plan.0.title', 'Kịch bản 11'));
        $this->actingAs($this->qa)->post("{$url}/approve")->assertForbidden();

        $this->actingAs($this->pm)->post("{$url}/approve")->assertRedirect();
        $this->assertSame(19, TestCaseModel::where('is_deprecated', true)->count());
        $batch->refresh();
        $this->assertSame(['applied', null, $this->pm->id, 10], [$batch->status, $batch->payload, $batch->reviewed_by, $batch->stats['updated']]);
        $this->assertSame($this->qa->id, TestCaseModel::where('tc_id', 'CRM_LOGIN_TC_011')->sole()->updated_by); // đứng tên chủ token
        $this->actingAs($this->pm)->post("{$url}/approve")->assertStatus(422);

        // lô đã duyệt vẫn hoàn tác được
        $this->actingAs($this->pm)->post("{$url}/revert")->assertRedirect();
        $this->assertSame(9, TestCaseModel::where('is_deprecated', true)->count());
    }

    public function test_large_change_waits_unless_the_token_is_trusted()
    {
        $token = $this->token($this->qa, days: 365);
        $this->api('POST', 'projects/CRM/batches', $token, $this->rows(40, fn ($n) => $this->tc($n)))->assertOk();
        $edit = fn (int $count, string $to) => $this->rows($count, fn ($n) => $this->tc($n, ['scenario' => "{$to} {$n}"]));

        $this->api('POST', 'projects/CRM/batches', $token, $edit(12, 'Đúng 30%'))->assertOk();
        $this->api('POST', 'projects/CRM/batches', $token, $edit(13, 'Trên 30%'))->assertStatus(202)->assertJsonPath('data.review_reason', 'over_threshold');

        // từ chối: không ghi gì
        $batch = IngestBatch::where('status', 'pending_review')->sole();
        $this->actingAs($this->pm)->post("/projects/CRM/imports/{$batch->code}/reject")->assertRedirect();
        $this->assertSame(['rejected', null, ['rejected']], [$batch->refresh()->status, $batch->payload, $batch->items()->distinct()->pluck('result')->all()]);
        $this->assertSame(0, TestCaseModel::where('scenario', 'like', 'Trên%')->count());

        // chỉ Project Manager đánh dấu tin cậy; hạn dùng rút còn 90 ngày
        $id = ApiToken::sole()->id;
        $this->actingAs($this->qa)->patch("/projects/CRM/tokens/{$id}/trust", ['trusted' => true])->assertForbidden();
        $this->actingAs($this->pm)->patch("/projects/CRM/tokens/{$id}/trust", ['trusted' => true])->assertRedirect();
        $this->assertTrue(ApiToken::sole()->expires_at->lessThanOrEqualTo(now()->addDays(90)));
        $this->api('POST', 'projects/CRM/batches', $token, $edit(13, 'Tin cậy'))->assertOk();
        $this->assertSame(13, TestCaseModel::where('scenario', 'like', 'Tin cậy%')->count());
    }

    public function test_project_manager_sets_review_limits_for_the_project()
    {
        $token = $this->token($this->qa);
        $limits = ['updated_rows' => 200, 'module_percent' => 30, 'module_min_rows' => 2, 'deprecated_rows' => 10];
        $edit = fn (int $count, string $to) => $this->rows($count, fn ($n) => $this->tc($n, ['scenario' => "{$to} {$n}"]));
        $this->api('POST', 'projects/CRM/batches', $token, $edit(3, 'Mới'))->assertOk();

        // mức chung: module nhỏ sửa hết vẫn ghi thẳng vì chưa đủ 10 test case
        $this->api('POST', 'projects/CRM/batches', $token, $edit(3, 'Lần hai'))->assertOk();

        $this->actingAs($this->qa)->patch('/projects/CRM/review-limits', $limits)->assertForbidden();
        $this->actingAs($this->pm)->patch('/projects/CRM/review-limits', ['module_percent' => 0, 'updated_rows' => 'x'])
            ->assertSessionHasErrors(['module_percent', 'updated_rows', 'module_min_rows', 'deprecated_rows']);
        $this->actingAs($this->pm)->patch('/projects/CRM/review-limits', array_map(strval(...), $limits))->assertSessionHasNoErrors();
        $this->assertEquals($limits, $this->project->refresh()->review_limits);
        $this->actingAs($this->pm)->get('/projects/CRM/tokens')->assertInertia(fn ($p) => $p->where('limits.module_min_rows', 2)->where('defaultLimits.module_min_rows', 10));
        $this->assertSame(2, $this->api('GET', 'me', $token)->json('data.limits.review.module_min_rows'));

        $this->api('POST', 'projects/CRM/batches', $token, $edit(1, 'Một mục'))->assertOk();
        $this->api('POST', 'projects/CRM/batches', $token, $edit(2, 'Hai mục'))->assertStatus(202);
        $this->assertStringContainsString('review_limits', (string) DB::table('activity_log')->where('log_name', 'project')->latest('id')->value('attribute_changes'));

        // về mức chung thì không giữ mức riêng
        $this->actingAs($this->pm)->patch('/projects/CRM/review-limits', [...$limits, 'module_min_rows' => 10])->assertSessionHasNoErrors();
        $this->assertNull($this->project->refresh()->review_limits);
    }

    public function test_agent_pushes_ambiguities_risks_and_change_log()
    {
        $token = $this->token($this->qa);
        $body = [
            'ambiguities' => [['amb_id' => 'AMB-LOGIN-01', 'question' => 'Khoá tài khoản sau mấy lần sai?', 'level' => 'high'], ['amb_id' => 'AMB-LOGIN-02', 'level' => 'low'], ['amb_id' => 'LOGIN-3', 'question' => 'x']],
            'risks' => [['risk_id' => 'RISK-LOGIN-01', 'title' => 'Dữ liệu dùng chung', 'mitigation' => "Tách\nmôi trường"]],
            'changes' => [['module' => 'LOGIN', 'date' => '2026-12-21', 'summary' => 'Thêm khoá tài khoản', 'type' => 'Thêm'], ['module' => 'LOGIN', 'date' => '21-12-2026', 'summary' => 'x']],
        ];
        $response = $this->api('POST', 'projects/CRM/batches', $token, $body)->assertOk();
        $this->assertSame(['created', 'blocked', 'blocked', 'created', 'created', 'blocked'], $response->json('data.results.*.result'));
        $this->assertStringContainsString('question', $response->json('data.results.1.message'));
        $this->assertSame('notes', IngestBatch::sole()->kind);

        $amb = $this->api('GET', 'projects/CRM/ambiguities?status=open&q=khoa', $token)->assertOk()->json('data.0');
        $this->assertSame(['AMB-LOGIN-01', 'LOGIN', 'open', 'high', null], [$amb['amb_id'], $amb['module'], $amb['status'], $amb['level'], $amb['conclusion']]);
        $this->assertSame('Tách<br>môi trường', $this->api('GET', 'projects/CRM/risks', $token)->assertOk()->json('data.0.mitigation'));
        $this->assertSame(['2026-12-21'], $this->api('GET', 'projects/CRM/changes?module=LOGIN', $token)->assertOk()->json('data.*.date'));

        // trả lời: chỉ gửi trường cần sửa; gửi lại thì không đổi gì
        $answer = ['ambiguities' => [['amb_id' => 'AMB-LOGIN-01', 'status' => 'answered', 'conclusion' => '5 lần']]];
        $this->assertSame(2, $this->api('POST', 'projects/CRM/batches', $token, $answer)->assertOk()->json('data.results.0.version'));
        $this->assertNull($this->api('POST', 'projects/CRM/batches', $token, $answer)->assertOk()->json('data.batch'));
        $this->assertSame('Khoá tài khoản sau mấy lần sai?', ModuleNote::where('code', 'AMB-LOGIN-01')->sole()->title);
    }

    public function test_syncs_markdown_files_with_the_same_rules_as_the_import_screen()
    {
        $token = $this->token($this->qa);
        $row = fn (int $n, string $scenario, string $data = '—') => sprintf('| CRM_LOGIN_TC_%03d | REQ-LOGIN-01 | LOGIN | High | %s | — | 1. Mở | %s | Thấy | High | Yes | UI | @Smoke |', $n, $scenario, $data);
        $cases = fn (array $rows) => implode("\n", [
            '# Test Cases — `LOGIN` · Web', '', 'Ghi chú: password: Xk29mPq7Lz', '', '## Nhóm A — Giao diện', '',
            '| TC ID | REQ ID | Module | Risk Level | Test Scenario | Pre-Condition | Test Steps | Test Data | Expected Result | Priority | Automation | Auto Type | Tags |',
            '|---|---|---|---|---|---|---|---|---|---|---|---|---|', ...$rows,
        ]);
        $send = fn (string $content, bool $dry = false) => $this->api('POST', 'projects/CRM/files', $token, ['dry_run' => $dry, 'files' => [
            ['path' => 'docs/testcases/login/web/test_cases_login_web.md', 'content' => $content],
            ['path' => 'docs/testcases/_book-api/x.md', 'content' => $content],
            ['path' => 'docs/README.md', 'content' => '# Không có bảng'],
        ]])->assertOk()->json('data');

        $first = $cases(array_map(fn ($n) => $row($n, "Kịch bản {$n}"), range(1, 12)));
        $this->assertSame(12, collect($send($first, true))->firstWhere('status', 'ready')['stats']['created']);
        $this->assertSame(0, TestCaseModel::count());

        $done = collect($send($first))->keyBy('path');
        $this->assertSame(['applied', 'ignored', 'ignored'], [$done['docs/testcases/login/web/test_cases_login_web.md']['status'], $done['docs/testcases/_book-api/x.md']['status'], $done['docs/README.md']['status']]);
        $this->assertSame([12, 'A', 'web'], [TestCaseModel::count(), TestCaseModel::first()->group_code, TestCaseModel::first()->platform->value]);
        $batch = IngestBatch::sole();
        $this->assertSame(['api', 'docs/testcases/login/web/test_cases_login_web.md', 'claude-code'], [$batch->source, $batch->file_name, $batch->agent]);
        $this->assertSame('unchanged', collect($send($first))->firstWhere('status', '!=', 'ignored')['status']);

        // sửa hết 12 test case: riêng file này chờ duyệt; nội dung cất lại không có dòng nào chứa mật khẩu
        $second = $cases([...array_map(fn ($n) => $row($n, "Đã sửa {$n}"), range(1, 12)), $row(13, 'Sai mật khẩu', 'Password: Xk29mPq7Lz')]);
        $held = collect($send($second))->firstWhere('status', 'pending_review');
        $this->assertSame(['over_threshold', 1, 21], [$held['review_reason'], $held['stats']['blocked'], $held['blocked'][0]['line']]);
        $this->assertSame('Kịch bản 1', TestCaseModel::first()->scenario);
        $this->assertStringNotContainsString('Xk29mPq7Lz', (string) DB::table('ingest_batches')->where('code', $held['batch'])->value('payload'));

        $url = "/projects/CRM/imports/{$held['batch']}";
        $this->actingAs($this->pm)->get($url)->assertInertia(fn ($p) => $p->has('plan', 12)->where('plan.0.line', 9));
        $this->post("{$url}/approve")->assertRedirect();
        $this->assertSame([12, 'Đã sửa 1'], [TestCaseModel::count(), TestCaseModel::first()->scenario]);

        $this->api('POST', 'projects/CRM/files', $this->token($this->qa, write: false), ['files' => []])->assertForbidden();
        $this->api('POST', 'projects/CRM/files', $token, ['files' => [['path' => 'a.exe', 'content' => 'x']]])->assertStatus(422);
    }

    public function test_revoking_a_token_stops_it_and_rejects_its_pending_batches()
    {
        $token = $this->token($this->qa);
        $this->project->update(['review_limits' => ['module_min_rows' => 1]]);
        $this->api('POST', 'projects/CRM/batches', $token, ['test_cases' => [$this->tc(1)]])->assertOk();
        $this->api('POST', 'projects/CRM/batches', $token, ['test_cases' => [$this->tc(1, ['scenario' => 'Khác'])]])->assertStatus(202);
        $id = ApiToken::sole()->id;

        $stranger = $this->member($this->project, ['ba']);
        $this->actingAs($stranger)->post("/projects/CRM/tokens/{$id}/revoke")->assertForbidden();
        $this->actingAs($stranger)->get('/projects/CRM/tokens')->assertInertia(fn ($p) => $p->has('tokens', 0)->where('seesAll', false));
        $this->actingAs($this->pm)->get('/projects/CRM/tokens')->assertInertia(fn ($p) => $p->has('tokens', 1)->missing('tokens.0.token'));

        $this->actingAs($this->qa)->post("/projects/CRM/tokens/{$id}/revoke")->assertRedirect();
        $this->api('GET', 'me', $token)->assertUnauthorized();
        $this->assertSame(0, IngestBatch::where('status', 'pending_review')->count());

        // token không bao giờ nằm trong cơ sở dữ liệu hay nhật ký
        $secret = explode('|', $token)[1];
        $this->assertStringNotContainsString($secret, (string) json_encode([DB::table('api_tokens')->get(), DB::table('activity_log')->get()]));
        $this->assertSame(['token_created', 'token_revoked'], DB::table('activity_log')->where('log_name', 'token')->orderBy('id')->pluck('event')->all());
        $this->actingAs($this->pm)->get('/projects/CRM/audit?log=token')->assertOk()->assertInertia(fn ($p) => $p->has('logs.data', 2)->where('logs.data.0.subject_type', 'token'));
    }

    public function test_write_calls_are_rate_limited()
    {
        config(['ingest.api.write_per_minute' => 2]);
        $token = $this->token($this->qa);
        $push = fn () => $this->api('POST', 'projects/CRM/batches', $token, ['test_cases' => [$this->tc(1)]]);
        $push()->assertOk();
        $push()->assertOk();
        $this->assertNotNull($push()->assertStatus(429)->headers->get('Retry-After'));
        $this->api('GET', 'me', $token)->assertOk(); // đọc có giới hạn riêng
    }

    public function test_story_and_review_status_can_be_changed_on_the_web()
    {
        $r = new Requirement(['project_id' => $this->project->id, 'module_id' => $this->project->modules()->sole()->id]);
        $r->applyVersioned(['req_id' => 'REQ-LOGIN-01', 'title' => 'x', 'status' => 'active'], 'upload', $this->qa);
        $story = WorkItem::create(['project_id' => $this->project->id, 'number' => 1, 'type' => 'story', 'external_code' => 'STORY-LOGIN-01', 'title' => 'S']);
        $foreign = WorkItem::create(['project_id' => $this->project('BK')->id, 'number' => 1, 'type' => 'story', 'external_code' => 'STORY-BK-01', 'title' => 'S']);
        $url = '/projects/CRM/requirements/REQ-LOGIN-01/story';

        $this->actingAs($this->member($this->project, ['developer']))->patch($url, ['story_id' => $story->id])->assertForbidden();
        $this->actingAs($this->qa)->patch($url, ['story_id' => $foreign->id])->assertSessionHasErrors('story_id');
        $this->actingAs($this->qa)->patch($url, ['story_id' => $story->id])->assertSessionHasNoErrors();
        $this->assertSame([$story->id, 2, 'web'], [$r->refresh()->story_id, $r->version, $r->versions()->first()->change_source]);
        $this->actingAs($this->qa)->patch($url, ['story_id' => null])->assertSessionHasNoErrors();
        $this->assertNull($r->refresh()->story_id);

        $t = new TestCaseModel(['project_id' => $this->project->id, 'module_id' => $r->module_id]);
        $t->applyVersioned($this->tc(1), 'upload', $this->qa);
        $review = '/projects/CRM/test-cases/CRM_LOGIN_TC_001/review';
        $this->actingAs($this->member($this->project, ['developer']))->patch($review, ['review_status' => 'approved'])->assertForbidden();
        $this->actingAs($this->qa)->patch($review, ['review_status' => 'sai'])->assertSessionHasErrors('review_status');
        $this->actingAs($this->qa)->patch($review, ['review_status' => 'approved'])->assertSessionHasNoErrors();
        $this->assertSame(['approved', 1], [$t->refresh()->review_status->value, $t->version]);
        $this->assertDatabaseHas('activity_log', ['log_name' => 'test_case', 'event' => 'updated', 'subject_id' => $t->id, 'causer_id' => $this->qa->id]);
    }
}
