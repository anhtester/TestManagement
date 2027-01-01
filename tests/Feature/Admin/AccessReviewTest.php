<?php

namespace Tests\Feature\Admin;

use App\Backup\DatabaseRestore;
use App\Models\AgentJob;
use App\Models\ApiToken;
use App\Models\AuditLog;
use App\Models\Project;
use App\Models\Role;
use App\Models\Runner;
use App\Models\SocialAccount;
use App\Models\SystemSetting;
use App\Models\TestCase as TestCaseModel;
use App\Models\TestResult;
use App\Models\User;
use App\Models\UserChannel;
use App\Models\WorkItem;
use App\Notify\Channels;
use App\Runners\JobService;
use App\Runners\RunnerService;
use App\Services\RolePermissionService;
use App\Support\AuditTrail;
use App\TestRuns\TestRunService;
use App\WorkItems\WorkItemService;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;
use ZipArchive;

/** Lỗi về quyền, tài khoản, bí mật và job tìm thấy khi rà hệ thống ngày 01-01-2027 (docs/BUGS.md) */
class AccessReviewTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private Project $project;

    private User $pm;

    /** @var list<int> */
    private array $cases = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = $this->project();
        $this->pm = $this->member($this->project, ['project_manager']);
        $module = $this->project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập', 'folder' => 'login']);

        foreach ([1, 2] as $n) {
            $case = new TestCaseModel(['project_id' => $this->project->id, 'module_id' => $module->id]);
            $case->applyVersioned(['tc_id' => "CRM_LOGIN_TC_00{$n}", 'platform' => 'web', 'scenario' => "Kịch bản {$n}"], 'upload');
            $this->cases[] = $case->id;
        }
    }

    // --- APP_KEY khác: bản sao lưu của máy chủ khác -----------------------------------------------------------------

    private function otherServer(): Encrypter
    {
        return new Encrypter(random_bytes(32), 'AES-256-CBC');
    }

    public function test_unreadable_recaptcha_secret_does_not_lock_everyone_out(): void
    {
        Http::fake();
        $log = Log::spy();
        SystemSetting::put('recaptcha.on', '1');
        SystemSetting::put('recaptcha.site_key', 'site');
        SystemSetting::put('recaptcha.secret', $this->otherServer()->encryptString('secret'));

        $this->get('/login')->assertOk()->assertInertia(fn ($p) => $p->where('captcha', null));
        $this->post('/login', ['email' => $this->pm->email, 'password' => 'password'])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($this->pm);
        Http::assertNothingSent();
        $log->shouldHaveReceived('warning')->withArgs(fn (string $m): bool => str_contains($m, 'recaptcha.secret'));

        // Admin thấy khoá cần nhập lại; bật mà chưa nhập thì bị từ chối
        $this->actingAs($this->admin())->get('/admin/sso')->assertOk()
            ->assertInertia(fn ($p) => $p->where('recaptcha.secret_hint', null)->hasFlash('toast.type', 'warning'));
        $this->put('/admin/sso/recaptcha', ['on' => true, 'site_key' => 'site'])->assertSessionHasErrors('secret');
    }

    public function test_unreadable_mail_and_telegram_secrets_can_be_entered_again(): void
    {
        foreach (['mail.host' => 'smtp.example.com', 'mail.port' => '587', 'mail.encryption' => 'tls', 'mail.username' => 'u', 'mail.from' => 'a@example.com', 'notify.telegram' => '1', 'telegram.token_hint' => '…abcd'] as $key => $value) {
            SystemSetting::put($key, $value);
        }

        SystemSetting::put('mail.password', $this->otherServer()->encryptString('secret'));
        SystemSetting::put('telegram.token', $this->otherServer()->encryptString('1:x'));

        $this->actingAs($this->admin())->get('/admin/notifications')->assertOk()->assertInertia(fn ($p) => $p
            ->where('email.server.has_password', false)->where('telegram.token_hint', null)->hasFlash('toast.type', 'warning'));
        $this->assertFalse(Channels::systemOn('telegram'));

        $form = ['email' => true, 'telegram' => false, 'slack' => false, 'mail_host' => 'smtp.example.com', 'mail_port' => 587, 'mail_encryption' => 'tls', 'mail_username' => 'u', 'mail_from' => 'a@example.com'];
        $this->put('/admin/notifications', $form)->assertSessionHasErrors('mail_password');
        $this->put('/admin/notifications', [...$form, 'mail_password' => 'mật khẩu mới'])->assertSessionHasNoErrors();
        $this->assertSame('mật khẩu mới', SystemSetting::secret('mail.password'));
    }

    public function test_unreadable_sso_secret_turns_the_button_off(): void
    {
        SystemSetting::put('sso.github.on', '1');
        SystemSetting::put('sso.github.client_id', 'x');
        SystemSetting::put('sso.github.secret', $this->otherServer()->encryptString('secret'));

        $this->get('/login')->assertInertia(fn ($p) => $p->where('sso', []));
        $this->get('/auth/github/redirect')->assertNotFound();
    }

    public function test_unreadable_slack_address_counts_as_not_linked(): void
    {
        SystemSetting::put('notify.slack', '1');
        DB::table('user_channels')->insert(['user_id' => $this->pm->id, 'channel' => 'slack', 'address' => $this->otherServer()->encryptString('x'), 'label' => '…x', 'linked_at' => now(), 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($this->pm)->get('/settings/notifications')->assertOk()->assertInertia(fn ($p) => $p->where('channels.slack.linked', false));
        $this->assertNotContains('slack', Channels::targets($this->pm, 'assigned'));

        // nối lại được
        Http::fake(['hooks.slack.com/*' => Http::response('ok')]);
        $this->put('/settings/notifications/slack', ['webhook' => 'https://hooks.slack.com/services/T00000000/B00000000/'.str_repeat('x', 24)])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTrue(UserChannel::query()->sole()->linked());
    }

    public function test_unreadable_two_factor_key_is_explained_and_never_skipped(): void
    {
        $other = $this->otherServer();
        $this->pm->forceFill(['two_factor_secret' => $other->encrypt('ABCDEFGHIJKLMNOP'), 'two_factor_recovery_codes' => $other->encrypt('["ma-du-phong"]'), 'two_factor_confirmed_at' => now()])->save();
        $this->post('/login', ['email' => $this->pm->email, 'password' => 'password'])->assertRedirect('/two-factor-challenge');

        $this->post('/two-factor-challenge', ['code' => '123456'])->assertSessionHasErrors(['code' => __('auth.two_factor_unreadable')]);
        $this->post('/two-factor-challenge', ['recovery_code' => 'ma-du-phong'])->assertSessionHasErrors(['recovery_code' => __('auth.two_factor_unreadable')]);
        $this->assertGuest();
    }

    public function test_restore_can_tell_the_data_came_from_another_server(): void
    {
        SystemSetting::putSecret('mail.password', 'secret');
        $this->assertFalse(DatabaseRestore::otherKey());

        SystemSetting::put('mail.password', $this->otherServer()->encryptString('secret'));
        $this->assertTrue(DatabaseRestore::otherKey());

        SystemSetting::put('mail.password', null);
        $this->pm->forceFill(['two_factor_secret' => $this->otherServer()->encrypt('x')])->save();
        $this->assertTrue(DatabaseRestore::otherKey());
    }

    // --- Xoá tài khoản chủ runner -----------------------------------------------------------------------------------

    private function runnerOf(User $owner): Runner
    {
        $runner = app(RunnerService::class)->register($this->project, $owner, 'Laptop', true)['runner'];
        $runner->update(['version' => '1.3.0', 'agents' => [['id' => 'claude-code', 'version' => null]], 'workflows' => ['execute-test-cases'], 'last_seen_at' => now()]);

        return $runner;
    }

    private function jobOn(Runner $runner): AgentJob
    {
        $run = app(TestRunService::class)->create($this->project, $this->pm, ['name' => 'Smoke', 'platform' => 'web'], $this->cases)->setRelation('project', $this->project);

        return app(JobService::class)->create($this->project, $this->pm, $run, ['runner_id' => $runner->id, 'workflow' => 'execute-test-cases', 'agent' => 'claude-code', 'timeout_minutes' => 60]);
    }

    public function test_deleting_an_account_keeps_the_jobs_other_people_gave_to_its_machine(): void
    {
        $tester = $this->member($this->project, ['qa']);
        $runner = $this->runnerOf($tester);
        [$done, $running, $queued] = [$this->jobOn($runner), $this->jobOn($runner), $this->jobOn($runner)];
        $done->update(['status' => 'done', 'summary' => 'Xong', 'finished_at' => now()]);
        $done->events()->create(['seq' => 1, 'type' => 'info', 'text' => 'log', 'at' => now()]);
        $running->update(['status' => 'running', 'started_at' => now(), 'heartbeat_at' => now()]);

        $this->actingAs($tester)->delete('/settings/profile', ['password' => 'password'])->assertSessionHasNoErrors()->assertRedirect('/');

        $this->assertNull(User::find($tester->id));
        $this->assertSame(['done', 'failed', 'failed'], AgentJob::query()->orderBy('number')->pluck('status')->all());
        $this->assertSame(['runner_removed', 'runner_removed'], [$running->refresh()->error, $queued->refresh()->error]);
        $this->assertSame(1, $done->events()->count());
        $this->assertSame(2, $this->pm->notifications()->count()); // người giao được báo
        $this->assertNotNull(ApiToken::query()->where('kind', 'runner')->sole()->revoked_at);
        $this->assertSame([null, true], [$runner->refresh()->user_id, $runner->revoked_at !== null]);

        // mọi trang đọc chủ máy vẫn mở được
        $this->actingAs($this->pm)->get('/projects/CRM/jobs')->assertOk()->assertInertia(fn ($p) => $p->has('jobs.data', 3));
        $this->get("/projects/CRM/job/{$done->key()}")->assertOk()->assertInertia(fn ($p) => $p->where('job.can.again', false)->where('job.runner_state', 'revoked'));
        $this->get('/projects/CRM/jobs/runners')->assertOk()->assertInertia(fn ($p) => $p->count('runners', 0));
        $this->getJson('/projects/CRM/jobs/options')->assertOk()->assertJsonCount(0, 'runners');
        $this->get('/projects/CRM/audit')->assertOk();
    }

    // --- Job chạy "mọi mục chưa có kết quả" -------------------------------------------------------------------------

    public function test_a_job_that_recorded_nothing_is_not_done(): void
    {
        $jobs = app(JobService::class);
        $runner = $this->runnerOf($this->member($this->project, ['qa']));
        $finish = function (AgentJob $job) use ($jobs): array {
            $jobs->finish($job->refresh(), ['status' => 'done', 'summary' => 'Xong']);

            return [$job->refresh()->status, $job->error];
        };

        $silent = $this->jobOn($runner);
        $jobs->claim($runner);
        $this->assertSame(['failed', 'no_result'], $finish($silent));

        // người khác đã chấm hết trong lúc đó: không còn gì để chạy
        $graded = $this->jobOn($runner);
        $jobs->claim($runner);
        TestResult::query()->where('test_run_id', $graded->test_run_id)->get()->each(fn (TestResult $r) => app(TestRunService::class)->record($r, $this->pm, ['result' => 'pass']));
        $this->assertSame(['done', null], $finish($graded));

        // ghi được một mục, còn một mục: vẫn là xong, giao tiếp được
        $partly = $this->jobOn($runner);
        $token = (string) ($jobs->claim($runner)['token'] ?? '');
        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'tm_report_result', 'arguments' => ['run' => $partly->testRun?->setRelation('project', $this->project)->key(), 'results' => [['tc_id' => 'CRM_LOGIN_TC_001', 'result' => 'pass']]]]],
            ['Accept' => 'application/json, text/event-stream', 'Authorization' => "Bearer {$token}"])->assertOk()->assertJsonPath('result.isError', false);
        $this->assertSame(['done', null], $finish($partly));
    }

    // --- Người không xem được test case -----------------------------------------------------------------------------

    /** Developer bị Admin tắt quyền xem test case */
    private function blindDeveloper(): User
    {
        app(RolePermissionService::class)->update(Role::query()->where('name', 'developer')->sole(), ['task.create', 'comment.create', 'token.create'], $this->admin());

        return $this->member($this->project, ['developer']);
    }

    private function bugFromRun(): WorkItem
    {
        $tickets = app(WorkItemService::class);
        $run = app(TestRunService::class)->create($this->project, $this->pm, ['name' => 'Smoke', 'platform' => 'web'], [$this->cases[0]]);
        $result = $run->results()->sole();
        app(TestRunService::class)->record($result, $this->pm, ['result' => 'fail']);
        $bug = $tickets->create($this->project, $this->pm, ['type' => 'bug', 'title' => 'Lỗi đăng nhập', 'platform' => 'web', 'severity' => 'major']);
        $tickets->update($bug, $this->pm, ['test_result_id' => $result->id]);
        $tickets->retest($bug, $this->pm, ['result' => 'not_fixed', 'test_result_id' => $result->id]);

        return $bug;
    }

    private static function zipText(mixed $response): string
    {
        self::assertInstanceOf(BinaryFileResponse::class, $response);

        return self::unzip($response->getFile()->getPathname());
    }

    /** Mọi chữ trong gói zip, kể cả trong file Excel */
    private static function unzip(string $path): string
    {
        $zip = new ZipArchive;
        $zip->open($path);
        $text = '';

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            $body = (string) $zip->getFromIndex($i);

            if (str_ends_with($name, '.xlsx')) {
                file_put_contents($temp = (string) tempnam(sys_get_temp_dir(), 'tm-'), $body);
                $body = self::unzip($temp);
                unlink($temp);
            }

            $text .= "{$name}\n{$body}\n";
        }

        $zip->close();

        return $text;
    }

    public function test_project_zip_and_ticket_export_hide_test_cases_from_roles_that_cannot_see_them(): void
    {
        $this->bugFromRun();
        $runCode = '/run_\d{8}/';
        $export = fn (string $path): string => self::zipText($this->get("/projects/CRM/{$path}")->assertOk()->baseResponse);

        $this->actingAs($this->pm);
        $this->assertStringContainsString('CRM_LOGIN_TC_001', $export('export.zip'));
        $this->assertMatchesRegularExpression($runCode, $export('tickets/export?format=md'));

        $this->actingAs($this->blindDeveloper());

        foreach (['export.zip', 'tickets/export?format=md'] as $path) {
            $text = $export($path);
            $this->assertStringContainsString('Lỗi đăng nhập', $text);
            $this->assertStringNotContainsString('CRM_LOGIN_TC_001', $text);
            $this->assertDoesNotMatchRegularExpression($runCode, $text);
        }
    }

    public function test_ticket_history_hides_test_cases_from_roles_that_cannot_see_them(): void
    {
        $bug = $this->bugFromRun();
        app(WorkItemService::class)->testCase($bug, TestCaseModel::query()->findOrFail($this->cases[1]), true, $this->pm);
        $url = "/projects/CRM/history/work_item/{$bug->id}";
        $this->actingAs($this->pm)->getJson($url)->assertOk()->assertSee('CRM_LOGIN_TC_001')->assertSee('CRM_LOGIN_TC_002')->assertSee('CRM-R1');

        $this->actingAs($this->blindDeveloper())->getJson($url)->assertOk()->assertSee('not_fixed')
            ->assertDontSee('CRM_LOGIN_TC_')->assertDontSee('CRM-R1');

        $token = $this->postJson('/projects/CRM/tokens', ['name' => 'Agent', 'write' => false, 'days' => 30])->assertCreated()->json('token');
        $this->app['auth']->forgetGuards();
        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'tm_get_history', 'arguments' => ['type' => 'work_item', 'key' => "CRM-{$bug->number}"]]],
            ['Accept' => 'application/json, text/event-stream', 'Authorization' => "Bearer {$token}"])->assertOk()
            ->assertJsonPath('result.isError', false)->assertSee('not_fixed')->assertDontSee('CRM_LOGIN_TC_')->assertDontSee('CRM-R1');
    }

    // --- Quản trị ---------------------------------------------------------------------------------------------------

    public function test_a_refused_sso_form_changes_nothing(): void
    {
        SystemSetting::put('sso.gitlab.host', 'https://git.old.example');
        SocialAccount::query()->create(['user_id' => $this->pm->id, 'provider' => 'gitlab', 'provider_id' => '7', 'email' => $this->pm->email, 'nickname' => 'x', 'last_login_at' => now()]);
        $off = ['on' => false, 'client_id' => null, 'secret' => null];
        $form = ['domains' => '', 'google' => [...$off, 'on' => true], 'microsoft' => [...$off, 'tenant' => null], 'github' => $off, 'gitlab' => [...$off, 'host' => 'https://git.new.example']];

        $this->actingAs($this->admin())->put('/admin/sso', $form)->assertSessionHasErrors('google.client_id');
        $this->assertSame([1, 'https://git.old.example'], [SocialAccount::query()->count(), SystemSetting::get('sso.gitlab.host')]);

        $this->put('/admin/sso', [...$form, 'google' => $off])->assertSessionHasNoErrors();
        $this->assertSame([0, 'https://git.new.example'], [SocialAccount::query()->count(), SystemSetting::get('sso.gitlab.host')]);
        $this->assertSame(1, AuditLog::query()->where('event', 'sso_settings_updated')->count());
    }

    public function test_an_admin_who_never_accepted_the_invitation_does_not_count_as_the_last_admin(): void
    {
        $admin = $this->admin();
        $invited = User::factory()->create(['is_admin' => true, 'invited_at' => now(), 'invitation_accepted_at' => null]);

        $this->actingAs($admin)->delete('/settings/profile', ['password' => 'password'])->assertSessionHasErrors('account');
        $this->assertNotNull($admin->fresh());

        $invited->forceFill(['invitation_accepted_at' => now()])->save();
        $this->delete('/settings/profile', ['password' => 'password'])->assertSessionHasNoErrors();
        $this->assertNull($admin->fresh());
    }

    public function test_the_only_active_admin_can_remove_admin_from_someone_who_cannot_sign_in(): void
    {
        $this->actingAs($this->admin());
        $disabled = User::factory()->create(['is_admin' => true, 'disabled_at' => now()]);
        $this->post("/admin/users/{$disabled->id}/toggle-admin")->assertRedirect();

        $invited = User::factory()->create(['is_admin' => true, 'invited_at' => now(), 'invitation_accepted_at' => null]);
        $this->post("/admin/users/{$invited->id}/toggle-disabled")->assertRedirect();
        $this->assertSame([false, true], [$disabled->fresh()?->is_admin, $invited->fresh()?->isDisabled()]);
    }

    public function test_emptying_the_trash_can_be_filtered_in_the_audit_log(): void
    {
        $this->actingAs($this->pm)->delete('/projects/CRM/trash')->assertRedirect();
        $this->assertContains('trash_emptied', AuditTrail::EVENTS['trash']);
        $this->get('/projects/CRM/audit?log=trash&event=trash_emptied')->assertOk()->assertInertia(fn ($p) => $p->has('logs.data', 1));
    }
}
