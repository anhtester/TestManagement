<?php

namespace Tests\Feature\Api;

use App\Models\ApiToken;
use App\Models\Project;
use App\Models\Runner;
use App\Models\User;
use App\Notify\Channels;
use App\Notify\NoticePresenter;
use App\Runners\RunnerService;
use App\Services\ApiTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Token sắp hết hạn, hết hạn: báo chủ token, và API nói rõ vì sao từ chối. */
class TokenExpiryTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private Project $crm;

    private User $qa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-27 03:00:00');
        $this->crm = $this->project();
        $this->qa = $this->member($this->crm, ['qa']);
    }

    private function create(?Project $project, string $day, string $name = 'Máy QA'): string
    {
        return app(ApiTokenService::class)->create($this->qa, $project, ['name' => $name, 'write' => true, 'expires_on' => $day]);
    }

    /** @return list<array<string, mixed>> */
    private function notices(): array
    {
        return array_map(
            fn (array $row): array => array_intersect_key($row, array_flip(['kind', 'key', 'title', 'count', 'url'])),
            NoticePresenter::rows($this->qa, $this->qa->notifications()->get()),
        );
    }

    private function me(string $token): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->getJson('/api/v1/me', ['Authorization' => "Bearer {$token}"]);
    }

    public function test_the_owner_is_told_once_before_and_once_after_the_expiry()
    {
        $this->create($this->crm, '2027-02-14');
        $this->artisan('tokens:remind')->assertSuccessful();
        $this->assertSame([], $this->notices());

        $this->travelTo('2027-02-09 03:00:00');
        $this->artisan('tokens:remind');
        $this->artisan('tokens:remind');
        $this->assertSame([['kind' => 'token_expiring', 'count' => 5, 'key' => 'Máy QA', 'title' => 'CRM · '.$this->crm->name, 'url' => '/projects/CRM/tokens']], $this->notices());

        // số ngày tính lúc đọc, theo ngày ở Việt Nam
        $this->travelTo('2027-02-14 03:00:00');
        $this->assertSame('token_today', $this->notices()[0]['kind']);
        $message = NoticePresenter::message($this->qa, $this->qa->notifications()->sole());
        $this->assertSame('Token "Máy QA" hết hạn hôm nay', $message['text'] ?? null);

        $this->travelTo('2027-02-15 03:00:00');
        $this->artisan('tokens:remind');
        $this->artisan('tokens:remind');
        $this->assertSame(2, $this->qa->notifications()->count());
        $this->assertSame(['token_expired'], array_values(array_unique(array_column($this->notices(), 'kind'))));

        // mở trang token là đã đọc; thu hồi thì tin tự hết
        $this->actingAs($this->qa)->get('/projects/CRM/tokens')->assertOk();
        $this->assertSame(0, $this->qa->unreadNotifications()->count());
        ApiToken::query()->update(['revoked_at' => now()]);
        $this->assertSame([], $this->notices());
    }

    public function test_personal_and_runner_tokens_point_to_their_own_page()
    {
        $this->create(null, '2027-02-14', 'Của tôi');
        app(RunnerService::class)->register($this->crm, $this->qa, 'may-lan', false);
        ApiToken::query()->where('kind', 'runner')->update(['expires_at' => '2027-02-14 16:59:59']);

        $this->travelTo('2027-02-10 03:00:00');
        $this->artisan('tokens:remind');
        $urls = array_column($this->notices(), 'url', 'key');
        ksort($urls);
        $this->assertSame(['Của tôi' => '/settings/tokens', 'may-lan' => '/projects/CRM/jobs/runners'], $urls);

        // cấp lại token runner: tin về token cũ hết
        app(RunnerService::class)->renewToken(Runner::query()->sole(), $this->qa);
        $this->assertSame(['Của tôi'], array_column($this->notices(), 'key'));
    }

    public function test_it_stays_quiet_when_nobody_needs_the_reminder()
    {
        $this->create($this->crm, '2026-12-30');                    // vừa chọn hạn 3 ngày
        $this->create($this->crm, '2027-02-14');
        $this->artisan('tokens:remind');
        $this->assertSame(0, $this->qa->notifications()->count());

        $this->travelTo('2027-02-10 03:00:00');
        $this->qa->forceFill(['muted_notifications' => ['token_expiring']])->save();
        $this->artisan('tokens:remind');
        $this->qa->forceFill(['muted_notifications' => [], 'disabled_at' => now()])->save();
        $this->artisan('tokens:remind');
        $this->assertSame(0, $this->qa->notifications()->count());

        // hết hạn đã lâu: không dồn tin cũ
        $this->qa->forceFill(['disabled_at' => null])->save();
        $this->travelTo('2027-03-20 03:00:00');
        $this->artisan('tokens:remind');
        $this->assertSame(0, $this->qa->notifications()->count());
        $this->assertSame('token_expiring', Channels::kindKey('token_expired'));
    }

    public function test_the_api_says_why_a_token_is_refused()
    {
        $token = $this->create($this->crm, '2027-02-14');
        $this->me($token)->assertOk();

        $wrong = 'Token không đúng. Kiểm tra lại token đã chép đủ, hoặc tạo token mới trên web.';
        $this->me('1|khong-dung')->assertUnauthorized()->assertExactJson(['message' => $wrong]);
        // đoán đúng số đầu token mà sai phần bí mật thì không được biết gì thêm
        $this->me(strtok($token, '|').'|doan-mo')->assertUnauthorized()->assertExactJson(['message' => $wrong]);

        $this->travelTo('2027-02-15 03:00:00');
        $this->me($token)->assertUnauthorized()->assertExactJson(['message' => 'Token đã hết hạn ngày 14-02-2027. Tạo token mới trên web rồi thay vào.']);
        $this->app['auth']->forgetGuards();
        $mcp = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], ['Authorization' => "Bearer {$token}"])->assertUnauthorized();
        $this->assertStringContainsString('hết hạn', (string) $mcp->json('message'));
        $this->assertStringContainsString('Bearer', (string) $mcp->headers->get('WWW-Authenticate'));

        ApiToken::query()->update(['revoked_at' => now()]);
        $this->me($token)->assertUnauthorized()->assertExactJson(['message' => 'Token đã bị thu hồi. Tạo token mới trên web rồi thay vào.']);
    }
}
