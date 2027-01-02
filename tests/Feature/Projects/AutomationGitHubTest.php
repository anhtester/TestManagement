<?php

namespace Tests\Feature\Projects;

use App\Models\AuditLog;
use App\Models\AutomationFetch;
use App\Models\AutomationRun;
use App\Models\AutomationSource;
use App\Models\Project;
use App\Models\TestCase as TestCaseModel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;
use ZipArchive;

/** Tự lấy kết quả từ GitHub Actions: nối repo, lấy artifact, bỏ test của dự án khác, báo khi fail (GitHub giả bằng Http::fake). */
class AutomationGitHubTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private const API = 'https://api.github.com';

    private const REPO = self::API.'/repos/acme/e2e';

    private const TOKEN = 'github_pat_FAKE_0000';

    private Project $project;

    private User $pm;

    /** @var list<array<string, mixed>> lượt chạy GitHub đang có, mới trước */
    private array $runs = [];

    /** @var array<int, list<array<string, mixed>>> artifact theo lượt chạy */
    private array $artifacts = [];

    /** @var array<int, string> nội dung .zip theo artifact */
    private array $zips = [];

    /** @var list<int> artifact đang tải là đứt mạng */
    private array $broken = [];

    /** @var int mã trả về của mọi lệnh gọi, để giả token hỏng */
    private int $status = 200;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-23 03:00:00');
        $this->project = $this->project();
        $this->pm = $this->member($this->project, ['project_manager']);
        $module = $this->project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập'])->id;

        foreach ([1, 2] as $n) {
            (new TestCaseModel(['project_id' => $this->project->id, 'module_id' => $module]))->applyVersioned(['tc_id' => "CRM_LOGIN_TC_00{$n}", 'platform' => 'web', 'scenario' => "Kịch bản {$n}"], 'upload');
        }

        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);

            return match (true) {
                $this->status !== 200 => Http::response(['message' => 'x'], $this->status),
                $path === '/user' => Http::response(['login' => 'tester-bot']),
                $path === '/repos/acme/e2e' => Http::response(['full_name' => 'acme/e2e']),
                str_ends_with($path, '/actions/workflows') => Http::response(['workflows' => [['name' => 'Playwright', 'path' => '.github/workflows/playwright.yml']]]),
                preg_match('~/actions/(workflows/playwright\.yml/)?runs$~', $path) === 1 => Http::response(['workflow_runs' => array_values(array_filter($this->runs, fn ($r) => $r['created_at'] >= ltrim((string) ($request->data()['created'] ?? ''), '>=')))]),
                preg_match('~/runs/(\d+)/artifacts$~', $path, $m) === 1 => Http::response(['artifacts' => $this->artifacts[(int) $m[1]] ?? []]),
                preg_match('~/artifacts/(\d+)/zip$~', $path, $m) === 1 => in_array((int) $m[1], $this->broken, true) ? Http::failedConnection() : Http::response($this->zips[(int) $m[1]]),
                $path === '/repos/acme/e2e/contents/src/tests/login.spec.ts' && $request->data() === ['ref' => 'abc1234'] => Http::response("import x;\n\ntest('a', async () => {\n  await login();\n});\n"),
                default => Http::response(['message' => 'Not Found'], 404),
            };
        });
    }

    /** @param  array<string, mixed>  $data */
    private function ghRun(int $id, array $data = []): void
    {
        array_unshift($this->runs, [
            'id' => $id, 'run_attempt' => 1, 'run_number' => $id, 'name' => 'Playwright', 'head_branch' => 'main', 'head_sha' => 'abc123', 'conclusion' => 'failure',
            'html_url' => "https://github.com/acme/e2e/actions/runs/{$id}", 'created_at' => '2026-12-23T01:00:00Z', 'run_started_at' => '2026-12-23T01:00:00Z', ...$data,
        ]);
    }

    /**
     * @param  array<string, string>  $files
     * @param  array<string, mixed>  $data
     */
    private function artifact(int $run, int $id, array $files, array $data = []): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'tm');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);

        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }

        $zip->close();
        $this->zips[$id] = (string) file_get_contents($path);
        unlink($path);
        $this->artifacts[$run][] = ['id' => $id, 'name' => "results-{$id}", 'size_in_bytes' => strlen($this->zips[$id]), 'expired' => false, 'created_at' => '2026-12-23T01:10:00Z', ...$data];
    }

    /** @param  array<string, string>  $tests  TC ID => pass, fail */
    private function junit(array $tests): string
    {
        $cases = array_map(fn ($id, $result) => "<testcase name=\"{$id} mở trang\" time=\"1\">".($result === 'fail' ? '<failure message="sai"/>' : '').'</testcase>', array_keys($tests), $tests);

        return '<testsuites><testsuite name="s" timestamp="2026-12-23T01:00:00">'.implode('', $cases).'</testsuite></testsuites>';
    }

    /** @param  array<string, mixed>  $data */
    private function connect(array $data = []): AutomationSource
    {
        $this->actingAs($this->pm)->put('/projects/CRM/automation/github', ['repo' => 'acme/e2e', 'token' => self::TOKEN, 'with_report' => true, ...$data])->assertSessionHasNoErrors();

        return AutomationSource::sole();
    }

    public function test_the_project_manager_connects_once_and_the_newest_run_arrives_filtered_to_the_project()
    {
        $this->ghRun(10, ['created_at' => '2026-12-22T01:00:00Z']);
        $this->ghRun(11);
        // chia hai máy, repo dùng chung với dự án khác
        $this->artifact(11, 1, ['a/junit.xml' => $this->junit(['CRM_LOGIN_TC_001' => 'fail', 'BK_AUTH_TC_001' => 'pass']), 'a/log.txt' => 'x']);
        $this->artifact(11, 2, ['b/junit.xml' => $this->junit(['CRM_LOGIN_TC_002' => 'pass', 'mở trang chủ' => 'pass'])]);

        $qa = $this->member($this->project, ['qa']);
        $dev = $this->member($this->project, ['developer']);
        $this->actingAs($qa)->put('/projects/CRM/automation/github', ['repo' => 'acme/e2e', 'token' => self::TOKEN, 'with_report' => true])->assertForbidden();
        $source = $this->connect(['repo' => 'https://github.com/acme/e2e.git', 'workflow' => 'Playwright']);

        $this->assertSame(['acme/e2e', 'playwright.yml', 'tester-bot', null], [$source->repo, $source->workflow, $source->github_login, $source->error]);
        $this->assertStringNotContainsString(self::TOKEN, (string) DB::table('automation_sources')->value('token'));
        $this->assertTrue(AuditLog::query()->where('event', 'github_connected')->exists());

        $run = AutomationRun::sole();
        $this->assertSame(['11-1', 'github', 'main', 'https://github.com/acme/e2e/actions/runs/11'], [$run->external_code, $run->source, $run->branch, $run->ci_url]);
        $this->assertEqualsCanonicalizing(['fail', 'pass'], $run->results()->pluck('result')->map(fn ($r) => $r->value ?? $r)->all());

        $page = $this->get('/projects/CRM/automation/github')->assertOk();
        $this->assertStringNotContainsString(self::TOKEN, (string) $page->getContent());
        $page->assertInertia(fn ($p) => $p->component('projects/automation/github')->where('source.repo', 'acme/e2e')->where('source.token_hint', '…0000')
            ->has('fetches.data', 1)->where('fetches.data.0.status', 'imported')->where('fetches.data.0.run', 'CRM-A1')->where('fetches.data.0.kept', 2)->where('fetches.data.0.dropped', 2));

        // có test fail: người quản lý lần chạy nhận thông báo, dev thì không; mở lần chạy là đã đọc
        $this->assertSame([1, 1, 0], [$this->pm->unreadNotifications()->count(), $qa->unreadNotifications()->count(), $dev->unreadNotifications()->count()]);
        $this->getJson('/notifications')->assertOk()->assertJsonFragment(['kind' => 'automation_failed', 'key' => 'CRM-A1', 'count' => 1]);
        $this->get('/projects/CRM/automation/CRM-A1')->assertOk();
        $this->assertSame(0, $this->pm->unreadNotifications()->count());
    }

    public function test_the_failed_line_of_allure_results_gets_its_source_code_at_that_commit()
    {
        $result = fn (string $id, string $file) => (string) json_encode(['uuid' => $id, 'name' => "{$id} mở trang", 'status' => 'failed', 'start' => 1766451600000, 'stop' => 1766451601000,
            'statusDetails' => ['message' => 'Error: sai', 'trace' => "Error: sai\n    at /home/runner/work/e2e/e2e/src/tests/{$file}:4:9"]]);
        $this->ghRun(1, ['head_sha' => 'abc1234']);
        $this->artifact(1, 10, ['a-result.json' => $result('CRM_LOGIN_TC_001', 'login.spec.ts'), 'b-result.json' => $result('CRM_LOGIN_TC_002', 'secret.spec.ts')]);
        $this->connect();

        $this->get('/projects/CRM/automation/CRM-A1')->assertInertia(fn ($page) => $page
            ->where('results.data.0.point.path', 'src/tests/login.spec.ts')->where('results.data.0.point.code.1', ['line' => 3, 'text' => "test('a', async () => {", 'bad' => false])
            ->where('results.data.0.point.code.2', ['line' => 4, 'text' => '  await login();', 'bad' => true])->where('results.data.0.trace', 'at /home/runner/work/e2e/e2e/src/tests/login.spec.ts:4:9')
            // không đọc được mã nguồn thì vẫn có chỗ hỏng và link
            ->where('results.data.1.point.code', [])->where('results.data.1.point.url', 'https://github.com/acme/e2e/blob/abc1234/src/tests/secret.spec.ts#L4'));
    }

    public function test_a_playwright_report_artifact_brings_results_evidence_trace_and_the_report()
    {
        Storage::fake('local');
        $make = function (array $files): string {
            $path = (string) tempnam(sys_get_temp_dir(), 'tm');
            $zip = new ZipArchive;
            $zip->open($path, ZipArchive::OVERWRITE);
            array_walk($files, fn (string $content, string $name) => $zip->addFromString($name, $content));
            $zip->close();
            $content = (string) file_get_contents($path);
            unlink($path);

            return $content;
        };
        $shard = function (string $id) use ($make): array {
            $attempt = ['status' => 'failed', 'duration' => 100, 'startTime' => '2026-12-23T01:00:00.000Z', 'errors' => [['message' => 'sai']], 'steps' => [], 'attachments' => [
                ['name' => 'log', 'contentType' => 'text/plain', 'path' => "data/{$id}.txt"], ['name' => 'trace', 'contentType' => 'application/zip', 'path' => "data/{$id}.zip"]]];
            $tests = [['title' => "{$id} mở trang", 'path' => [], 'projectName' => 'chromium', 'location' => ['file' => 'a.spec.ts'], 'tags' => [], 'annotations' => [], 'outcome' => 'unexpected', 'results' => [$attempt]]];
            $inner = $make(['f.json' => (string) json_encode(['fileName' => 'a.spec.ts', 'tests' => $tests]), 'report.json' => (string) json_encode(['startTime' => 1766451600000, 'duration' => 100, 'files' => []])]);

            return ['index.html' => '<!DOCTYPE html><html><head></head><body><template id="playwrightReportBase64">data:application/zip;base64,'.base64_encode($inner).'</template></body></html>',
                "data/{$id}.txt" => "log của {$id}", "data/{$id}.zip" => $make(['0-trace.trace' => '{}']), 'trace/index.html' => '<!doctype html><html></html>'];
        };
        // CI chia hai máy: mỗi máy một artifact playwright-report
        $this->ghRun(1);
        $this->artifact(1, 10, $shard('CRM_LOGIN_TC_001'));
        $this->artifact(1, 11, $shard('CRM_LOGIN_TC_002'));
        $this->connect();

        $run = AutomationRun::sole();
        $this->assertSame('playwright', $run->format);
        $this->assertNotNull($run->report_path);
        $results = $run->results()->orderBy('tc_key')->get();
        $this->assertSame(['CRM_LOGIN_TC_001', 'CRM_LOGIN_TC_002'], $results->pluck('tc_key')->all());

        foreach ($results as $r) {
            $this->assertSame(['log.txt', 'trace.zip'], $r->attachments->pluck('original_name')->all());
            $this->assertSame("log của {$r->tc_key}", Storage::disk('local')->get($r->attachments[0]->path));
        }
    }

    public function test_artifacts_left_out_are_reported_instead_of_silently_missing()
    {
        $this->ghRun(10);
        $this->artifact(10, 1, ['junit.xml' => $this->junit(['CRM_LOGIN_TC_001' => 'pass'])]);
        $this->artifact(10, 2, ['junit.xml' => $this->junit(['CRM_LOGIN_TC_002' => 'fail'])], ['size_in_bytes' => 9 * 1024 ** 3]);
        $this->connect();
        $this->artisan('automation:fetch')->assertSuccessful();

        $fetch = AutomationFetch::query()->sole();
        $this->assertSame('imported', $fetch->status);
        $this->assertStringContainsString('1 artifact', (string) $fetch->message);
    }

    public function test_the_scheduler_takes_each_run_once_and_a_rerun_only_uses_its_own_artifacts()
    {
        $this->ghRun(10);
        $this->artifact(10, 1, ['junit.xml' => $this->junit(['CRM_LOGIN_TC_001' => 'pass'])]);
        $this->connect();
        $this->artisan('automation:fetch')->assertSuccessful();
        $this->assertSame(1, AutomationRun::count());

        // chạy lại: GitHub vẫn trả artifact của lần đầu
        $this->runs = [];
        $this->ghRun(10, ['run_attempt' => 2, 'run_started_at' => '2026-12-23T02:00:00Z']);
        $this->artifact(10, 2, ['junit.xml' => $this->junit(['CRM_LOGIN_TC_002' => 'pass'])], ['created_at' => '2026-12-23T02:10:00Z']);
        $this->ghRun(12, ['conclusion' => 'cancelled']);
        $this->ghRun(13);
        $this->ghRun(14);
        $this->artifact(14, 3, ['junit.xml' => $this->junit(['BK_AUTH_TC_001' => 'pass'])]);
        $this->ghRun(15);
        $this->artifact(15, 4, ['readme.json' => '{}']);
        $this->ghRun(16);
        $this->artifact(16, 5, ['junit.xml' => 'x'], ['expired' => true]);
        $this->artisan('automation:fetch')->assertSuccessful();

        $second = AutomationRun::query()->where('external_code', '10-2')->sole();
        $this->assertSame(['CRM_LOGIN_TC_002'], $second->results()->pluck('tc_key')->all());
        $this->assertSame(['12' => 'not_finished', '13' => 'no_artifact', '14' => 'no_match', '15' => 'no_results', '16' => 'expired'],
            AutomationSource::sole()->fetches()->where('status', 'skipped')->orderBy('run_id')->pluck('reason', 'run_id')->mapWithKeys(fn ($r, $id) => [(string) $id => $r])->all());
        $this->assertSame(2, AutomationRun::count());
    }

    public function test_a_run_already_sent_by_ci_or_moved_to_the_trash_is_not_taken_again()
    {
        $this->ghRun(10);
        $this->artifact(10, 1, ['junit.xml' => $this->junit(['CRM_LOGIN_TC_001' => 'pass'])]);
        $this->connect();
        AutomationRun::sole()->delete();
        AutomationSource::sole()->fetches()->delete();
        $this->artisan('automation:fetch')->assertSuccessful();
        $this->assertSame([0, 'exists'], [AutomationRun::count(), AutomationSource::sole()->fetches()->value('status')]);
    }

    public function test_a_broken_token_is_shown_once_and_pausing_stops_the_calls()
    {
        $this->ghRun(10, ['conclusion' => 'success']);
        $this->connect();
        $this->status = 401;
        $this->artisan('automation:fetch')->assertSuccessful();
        $this->artisan('automation:fetch')->assertSuccessful();
        $this->assertSame('token_invalid', AutomationSource::sole()->error);
        $this->assertSame(1, AuditLog::query()->where('event', 'github_fetch_failed')->count());
        $this->get('/projects/CRM/automation')->assertInertia(fn ($p) => $p->where('githubError', fn (string $text) => str_contains($text, 'GitHub không nhận token')));

        $this->patch('/projects/CRM/automation/github', ['is_active' => false])->assertSessionHasNoErrors();
        $sent = count(Http::recorded());
        $this->artisan('automation:fetch')->assertSuccessful();
        $this->assertCount($sent, Http::recorded());

        // sửa lại: để trống token là giữ token cũ
        $this->status = 200;
        $this->put('/projects/CRM/automation/github', ['repo' => 'acme/e2e', 'token' => '', 'with_report' => false])->assertSessionHasNoErrors();
        $this->assertSame([self::TOKEN, null, false], [AutomationSource::sole()->token, AutomationSource::sole()->error, AutomationSource::sole()->with_report]);

        $this->actingAs($this->member($this->project, ['qa']))->delete('/projects/CRM/automation/github')->assertForbidden();
        $this->actingAs($this->pm)->delete('/projects/CRM/automation/github')->assertSessionHasNoErrors();
        $this->assertSame([0, 0], [AutomationSource::count(), DB::table('automation_fetches')->count()]);
        $this->post('/projects/CRM/automation/github/fetch')->assertNotFound();
    }

    public function test_wrong_input_says_what_to_enter()
    {
        $this->actingAs($this->pm);
        $send = fn (array $data) => $this->put('/projects/CRM/automation/github', ['repo' => 'acme/e2e', 'token' => self::TOKEN, 'with_report' => true, ...$data]);
        $send(['repo' => 'khong-dung'])->assertSessionHasErrors('repo');
        $send(['token' => ''])->assertSessionHasErrors('token');
        $send(['repo' => 'acme/other'])->assertSessionHasErrors('repo');
        $send(['workflow' => 'sai.yml'])->assertSessionHasErrors(['workflow' => __('automation.github.error.workflow', ['name' => 'sai.yml', 'list' => 'playwright.yml'])]);
        $this->status = 401;
        $send([])->assertSessionHasErrors(['token' => __('automation.github.error.token_invalid')]);
        $this->assertSame(0, AutomationSource::count());
    }

    public function test_a_run_that_cannot_be_downloaded_is_skipped_after_a_few_tries()
    {
        $this->connect();
        $this->ghRun(11, ['created_at' => '2026-12-23T04:00:00Z']);
        $this->artifact(11, 1, ['junit.xml' => $this->junit(['CRM_LOGIN_TC_001' => 'pass'])]);
        $this->ghRun(12, ['created_at' => '2026-12-23T05:00:00Z']);
        $this->artifact(12, 2, ['junit.xml' => $this->junit(['CRM_LOGIN_TC_001' => 'pass'])]);
        $this->broken = [1];

        // hai lần đầu còn chờ: có thể chỉ là mạng chập chờn
        foreach ([1, 2] as $_) {
            $this->artisan('automation:fetch')->assertSuccessful();
            $this->assertSame('connection', AutomationSource::sole()->error);
        }

        $this->assertSame(0, AutomationRun::count());
        $this->artisan('automation:fetch')->assertSuccessful();
        $this->assertSame(['12-1'], AutomationRun::pluck('external_code')->all());
        $this->assertNull(AutomationSource::sole()->error);
        $this->assertDatabaseHas('automation_fetches', ['status' => 'failed', 'reason' => 'download']);

        // mạng ổn lại, bấm Lấy ngay thì lượt cũ cũng về
        $this->broken = [];
        $this->post('/projects/CRM/automation/github/fetch')->assertRedirect();
        $this->assertEqualsCanonicalizing(['11-1', '12-1'], AutomationRun::pluck('external_code')->all());
    }

    public function test_a_dead_token_never_marks_runs_as_failed()
    {
        $this->connect();
        $this->ghRun(11, ['created_at' => '2026-12-23T04:00:00Z']);
        $this->artifact(11, 1, ['junit.xml' => $this->junit(['CRM_LOGIN_TC_001' => 'pass'])]);
        $this->status = 401;

        foreach (range(1, 5) as $_) {
            $this->artisan('automation:fetch');
        }

        $this->assertDatabaseCount('automation_fetches', 0);
    }
}
