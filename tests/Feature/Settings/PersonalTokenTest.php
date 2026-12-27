<?php

namespace Tests\Feature\Settings;

use App\Models\ApiToken;
use App\Models\IngestBatch;
use App\Models\Project;
use App\Models\User;
use App\Services\MembershipService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Token cá nhân (người dùng yêu cầu 26-12-2026): một token cho mọi dự án mình tham gia, không vượt quyền của chủ. */
class PersonalTokenTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private Project $crm;

    private Project $bk;

    private User $qa;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->crm, $this->bk] = [$this->project(), $this->project('BK')];
        $this->project('KHAC');
        $this->qa = $this->member($this->crm, ['qa']);
        app(MembershipService::class)->setRoles($this->bk, $this->qa, ['developer'], null);
        $this->crm->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập']);
        $this->bk->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập']);
    }

    private function token(bool $write = true): string
    {
        return (string) $this->actingAs($this->qa)->postJson('/settings/tokens', ['name' => 'Của tôi', 'agent' => 'claude-code', 'write' => $write, 'days' => 30])->assertCreated()->json('token');
    }

    /** @param  array<string, mixed>  $data */
    private function api(string $method, string $path, string $token, array $data = [], ?string $key = null): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->json($method, $path, $data, ['Authorization' => "Bearer {$token}", ...($key ? ['Idempotency-Key' => $key] : [])]);
    }

    public function test_one_token_reaches_every_project_of_its_owner_and_nothing_else()
    {
        $token = $this->token();
        $this->assertSame([null, ApiToken::PERSONAL], [ApiToken::sole()->project_id, ApiToken::sole()->kind]);

        $me = $this->api('GET', '/api/v1/me', $token)->assertOk();
        $this->assertSame([null, ['BK', 'CRM']], [$me->json('data.project'), $me->json('data.projects.*.code')]);
        $this->api('GET', '/api/v1/me?project=crm', $token)->assertOk()->assertJsonPath('data.project.code', 'CRM');
        $this->api('GET', '/api/v1/projects/CRM/modules', $token)->assertOk();
        $this->api('GET', '/api/v1/projects/BK/modules', $token)->assertOk();
        // dự án không tham gia, dự án không có: cùng một câu trả lời
        $this->api('GET', '/api/v1/projects/KHAC/modules', $token)->assertNotFound();
        $this->api('GET', '/api/v1/me?project=KHAC', $token)->assertNotFound();
        $this->api('GET', '/api/v1/me?project=KHONGCO', $token)->assertNotFound();
        $this->api('POST', '/api/v1/runner/hello', $token)->assertForbidden();
    }

    public function test_expiry_is_a_chosen_day_and_lasts_until_the_end_of_it()
    {
        // 23:30 ngày 27 giờ UTC đã là ngày 28 ở Việt Nam
        $this->travelTo('2026-12-27 23:30:00');
        $create = fn (string $day) => $this->actingAs($this->qa)->postJson('/settings/tokens', ['name' => 'Của tôi', 'write' => true, 'expires_on' => $day]);

        $create('2027-02-14')->assertCreated();
        $this->assertSame('2027-02-14 16:59:59', ApiToken::sole()->expires_at?->utc()->format('Y-m-d H:i:s'));

        foreach (['2026-12-27', '2027-12-30', '14/02/2027', ''] as $wrong) {
            $create($wrong)->assertUnprocessable()->assertJsonValidationErrors('expires_on');
        }
        $this->assertSame('Chọn hạn dùng từ hôm nay đến tối đa 365 ngày tới.', $create('2027-12-30')->json('errors.expires_on.0'));
        $create('2027-12-28')->assertCreated();

        // token của dự án dùng chung luật này
        $this->postJson('/projects/CRM/tokens', ['name' => 'Máy QA', 'write' => true, 'expires_on' => '2027-12-30'])->assertJsonValidationErrors('expires_on');
        $this->postJson('/projects/CRM/tokens', ['name' => 'Máy QA', 'write' => true, 'expires_on' => '2027-02-14'])->assertCreated();
        $this->assertSame(3, ApiToken::query()->count());
    }

    public function test_it_follows_the_role_in_each_project_and_stops_when_the_owner_leaves()
    {
        $token = $this->token();
        $case = fn (string $code): array => ['test_cases' => [['tc_id' => "{$code}_LOGIN_TC_001", 'module' => 'LOGIN', 'platform' => 'web', 'scenario' => 'Đăng nhập đúng', 'steps' => 'Mở trang', 'expected' => 'Vào được']]];

        // QA ở CRM ghi được, Developer ở BK thì không
        $this->api('POST', '/api/v1/projects/CRM/batches', $token, $case('CRM'), 'khoa-1')->assertSuccessful();
        $this->assertGreaterThanOrEqual(400, $this->api('POST', '/api/v1/projects/BK/batches', $token, $case('BK'), 'khoa-2')->status());
        // khoá đã dùng ở CRM không được trả lô của CRM cho lần gọi vào BK
        $this->assertSame('CRM', IngestBatch::sole()->project->code);
        $this->api('POST', '/api/v1/projects/BK/batches', $token, $case('CRM'), 'khoa-1')->assertStatus(409);

        app(MembershipService::class)->setRoles($this->bk, $this->qa, [], null);
        $this->api('GET', '/api/v1/projects/BK/modules', $token)->assertNotFound();
        // Project Manager tắt quyền tạo token: token cá nhân cũng hết vào được
        app(MembershipService::class)->setPermission($this->crm, $this->qa, 'token.create', false, null);
        $this->api('GET', '/api/v1/projects/CRM/modules', $token)->assertForbidden();

        $this->qa->forceFill(['disabled_at' => now()])->save();
        $this->api('GET', '/api/v1/me', $token)->assertUnauthorized();
    }

    public function test_mcp_needs_the_project_in_the_address()
    {
        $token = $this->token();
        $body = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'tm_list_modules', 'arguments' => []]];

        $this->api('POST', '/mcp', $token, $body)->assertUnprocessable();
        $this->api('POST', '/mcp?project=KHAC', $token, $body)->assertNotFound();
        $answer = $this->api('POST', '/mcp?project=CRM', $token, $body)->assertOk();
        $this->assertFalse($answer->json('result.isError'), (string) $answer->getContent());
        $this->assertStringContainsString('"CRM"', (string) $answer->json('result.content.0.text'));
    }

    public function test_only_the_owner_sees_and_revokes_it()
    {
        $plain = $this->token();
        $token = ApiToken::sole();
        $this->get('/settings/tokens')->assertOk()->assertInertia(fn ($p) => $p->component('settings/tokens')->has('tokens', 1)->has('projects', 2));
        $pm = $this->member($this->crm, ['project_manager']);

        $this->actingAs($pm)->get('/settings/tokens')->assertInertia(fn ($p) => $p->has('tokens', 0));
        $this->actingAs($pm)->get('/projects/CRM/tokens')->assertInertia(fn ($p) => $p->has('tokens', 0));
        $this->actingAs($pm)->post("/settings/tokens/{$token->id}/revoke")->assertNotFound();
        // không đánh dấu tin cậy được qua dự án
        $this->actingAs($pm)->patch("/projects/CRM/tokens/{$token->id}/trust", ['trusted' => true])->assertNotFound();

        $this->actingAs($this->qa)->post("/settings/tokens/{$token->id}/revoke")->assertSessionHasNoErrors();
        $this->api('GET', '/api/v1/me', $plain)->assertUnauthorized();
    }
}
