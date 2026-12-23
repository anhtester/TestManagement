<?php

namespace Tests\Feature\Projects;

use App\AiChat\WebSync;
use App\Models\AiChatSetting;
use App\Models\AuditLog;
use App\Models\Project;
use App\Models\TestCase as TestCaseModel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Tự đưa bản sửa trên web về repo skills: chờ người dùng sửa yên rồi gọi workflow, không gọi lặp, dừng khi không ăn thua. */
class WebSyncTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private const DISPATCH = 'https://api.github.com/repos/acme/skills/actions/workflows/tm-pull.yml/dispatches';

    private Project $project;

    private User $pm;

    private AiChatSetting $setting;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = $this->project();
        $this->pm = $this->member($this->project, ['project_manager']);
        $this->setting = AiChatSetting::query()->create([
            'project_id' => $this->project->id, 'repo' => 'acme/skills', 'branch' => 'main', 'token' => 'github_pat_FAKE',
            'token_hint' => '…FAKE', 'updated_by' => $this->pm->id, 'sync_web' => true,
        ]);
    }

    /** Một test case tạo trên web, file ở repo chưa có */
    private function edit(string $scenario): void
    {
        $this->project->modules()->firstOrCreate(['prefix' => 'LOGIN'], ['name' => 'Đăng nhập', 'folder' => 'login']);
        $this->actingAs($this->pm)->post('/projects/CRM/test-cases', [
            'module' => 'LOGIN', 'platform' => 'web', 'scenario' => $scenario, 'steps' => '1. Mở trang', 'expected_result' => 'Vào được',
        ])->assertSessionHasNoErrors();
    }

    private function poll(int $minutes = 5): void
    {
        $this->travel($minutes)->minutes();
        $this->artisan('repo:sync-web')->assertSuccessful();
        $this->setting->refresh();
    }

    public function test_the_workflow_is_started_once_after_edits_settle_and_again_for_new_edits()
    {
        Http::fake([self::DISPATCH => Http::response('', 204)]);
        $this->poll();
        $this->assertSame(0, $this->setting->web_pending);

        $this->edit('Đăng nhập đúng');
        $this->poll();
        $this->assertSame(1, $this->setting->web_pending);
        Http::assertNothingSent(); // vừa thấy: chờ thêm một lượt

        $this->edit('Đăng nhập sai');
        $this->poll();
        Http::assertNothingSent(); // còn đang sửa

        $this->poll();
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => $r->url() === self::DISPATCH && $r['ref'] === 'main');
        $this->assertSame(2, AuditLog::query()->where('event', 'chat_web_sync')->sole()->properties['count']);

        $this->poll();
        Http::assertSentCount(1); // đang chờ workflow

        // workflow đã kéo về và báo lại: hết mục chờ, xoá dấu
        TestCaseModel::query()->each(fn (TestCaseModel $tc) => $tc->forceFill(['pulled_version' => $tc->version])->saveQuietly());
        $this->poll();
        $this->assertSame([0, null, null, 0], [$this->setting->web_pending, $this->setting->web_seen, $this->setting->web_sent, $this->setting->web_attempts]);

        $this->edit('Khoá tài khoản');
        $this->poll();
        $this->poll();
        Http::assertSentCount(2);
    }

    public function test_items_that_never_arrive_stop_after_three_tries_with_one_warning()
    {
        Http::fake([self::DISPATCH => Http::response('', 204)]);
        $this->edit('Đăng nhập đúng');

        for ($i = 0; $i < 7; $i++) {
            $this->poll(WebSync::RETRY_MINUTES + 1);
        }

        Http::assertSentCount(WebSync::MAX_ATTEMPTS);
        $this->assertSame('stuck', $this->setting->web_error);
        $this->assertSame(1, AuditLog::query()->where('event', 'chat_web_sync_failed')->count());

        // bấm tay thì thử lại, và người quản lý khác đọc được lý do trên trang
        $this->actingAs($this->pm)->post("/projects/CRM/chat/settings/{$this->setting->id}/sync")->assertSessionHasNoErrors();
        Http::assertSentCount(WebSync::MAX_ATTEMPTS + 1);
        $this->assertNull($this->setting->refresh()->web_error);
        $this->get('/projects/CRM/chat')->assertInertia(fn ($p) => $p->where('settings.0.web.pending', 1)->where('settings.0.web.error', null));
    }

    public function test_a_token_without_actions_permission_is_explained()
    {
        Http::fake([self::DISPATCH => Http::response(['message' => 'Resource not accessible by personal access token'], 403)]);
        $this->edit('Đăng nhập đúng');
        $url = "/projects/CRM/chat/settings/{$this->setting->id}/sync";
        $this->actingAs($this->member($this->project, ['qa']))->post($url)->assertForbidden();
        $this->actingAs($this->pm)->post($url);
        $this->assertSame(__('ai_chat.web.error.forbidden'), session('inertia.flash_data.toast.message'));
        $this->assertSame('forbidden', $this->setting->refresh()->web_error);
    }

    public function test_network_errors_do_not_use_up_the_tries()
    {
        Http::fake([self::DISPATCH => Http::response('', 429)]);
        $this->edit('Đăng nhập đúng');

        for ($i = 0; $i < 6; $i++) {
            $this->poll(WebSync::RETRY_MINUTES + 1);
        }

        $this->assertGreaterThan(WebSync::MAX_ATTEMPTS, count(Http::recorded()));
        $this->assertSame('rate_limited', $this->setting->web_error);
    }

    public function test_it_stays_quiet_when_off_or_when_the_person_who_connected_left()
    {
        Http::fake();
        $this->edit('Đăng nhập đúng');
        $this->setting->update(['sync_web' => false]);
        $this->poll();
        $this->assertNull($this->setting->web_checked_at);

        $this->setting->update(['sync_web' => true]);
        $this->pm->forceFill(['disabled_at' => now()])->save();
        $this->poll();
        $this->poll();
        $this->assertSame('no_editor', $this->setting->web_error);
        $this->assertSame(1, AuditLog::query()->where('event', 'chat_web_sync_failed')->count());
        Http::assertNothingSent();
    }
}
