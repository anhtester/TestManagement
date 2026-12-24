<?php

namespace Tests\Feature\Projects;

use App\Models\AutomationRun;
use App\Models\AutomationSource;
use App\Models\Project;
use App\Models\TestCase as TestCaseModel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;
use ZipArchive;

/** Tự lấy kết quả từ GitLab CI, gitlab.com và máy chủ tự dựng (GitLab giả bằng Http::fake) */
class AutomationGitLabTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private const TOKEN = 'FAKE-gitlab-token-0000';

    private Project $project;

    private User $pm;

    /** @var list<array<string, mixed>> pipeline, mới trước */
    private array $pipelines = [];

    /** @var array<int, list<array<string, mixed>>> job theo pipeline */
    private array $jobs = [];

    /** @var array<int, string> nội dung .zip theo job */
    private array $zips = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-24 03:00:00');
        $this->project = $this->project();
        $this->pm = $this->member($this->project, ['project_manager']);
        $module = $this->project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập'])->id;

        foreach ([1, 2] as $n) {
            (new TestCaseModel(['project_id' => $this->project->id, 'module_id' => $module]))->applyVersioned(['tc_id' => "CRM_LOGIN_TC_00{$n}", 'platform' => 'web', 'scenario' => "Kịch bản {$n}"], 'upload');
        }

        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            [$url, $query] = [explode('?', $request->url())[0], $request->data()];
            $path = rawurldecode((string) preg_replace('~^https://[^/]+/api/v4/~', '', $url));

            return match (true) {
                ! $request->hasHeader('Authorization', 'Bearer '.self::TOKEN) => Http::response(['message' => '401 Unauthorized'], 401),
                str_starts_with($url, 'https://html.example.com') => Http::response('<html>đăng nhập</html>'),
                $path === 'user' => Http::response(['username' => 'bot']),
                $path === 'projects/qa/e2e' => Http::response(['path_with_namespace' => 'qa/e2e']),
                $path === 'projects/qa/e2e/pipelines' => Http::response(array_values(array_filter($this->pipelines, fn ($p) => $p['updated_at'] >= ($query['updated_after'] ?? '')))),
                preg_match('~pipelines/(\d+)/jobs$~', $path, $m) === 1 => Http::response($this->jobs[(int) $m[1]] ?? []),
                preg_match('~jobs/(\d+)/artifacts$~', $path, $m) === 1 => Http::response($this->zips[(int) $m[1]]),
                default => Http::response(['message' => '404 Not Found'], 404),
            };
        });
    }

    private function pipeline(int $id, string $updated, string $status = 'failed'): void
    {
        $this->pipelines = array_values(array_filter($this->pipelines, fn ($p) => $p['id'] !== $id));
        array_unshift($this->pipelines, ['id' => $id, 'iid' => $id, 'status' => $status, 'ref' => 'main', 'sha' => 'abc', 'web_url' => "https://gitlab.com/qa/e2e/-/pipelines/{$id}", 'created_at' => '2026-12-24T01:00:00Z', 'updated_at' => $updated]);
    }

    /** @param  array<string, string>  $tests  TC ID => pass, fail */
    private function job(int $pipeline, int $id, string $finished, array $tests, string $name = 'e2e', string $stamp = ' timestamp="2026-12-24T01:00:00"'): void
    {
        $cases = array_map(fn ($tc, $r) => "<testcase name=\"{$tc} mở trang\" time=\"1\">".($r === 'fail' ? '<failure message="sai"/>' : '').'</testcase>', array_keys($tests), $tests);
        $path = (string) tempnam(sys_get_temp_dir(), 'tm');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('results/junit.xml', '<testsuites><testsuite name="s"'.$stamp.'>'.implode('', $cases).'</testsuite></testsuites>');
        $zip->close();
        $this->zips[$id] = (string) file_get_contents($path);
        unlink($path);
        $this->jobs[$pipeline] = array_values(array_filter($this->jobs[$pipeline] ?? [], fn ($j) => $j['name'] !== $name));
        $this->jobs[$pipeline][] = ['id' => $id, 'name' => $name, 'created_at' => $finished, 'finished_at' => $finished, 'artifacts_file' => ['filename' => 'artifacts.zip', 'size' => strlen($this->zips[$id])]];
    }

    /** @param  array<string, mixed>  $data */
    private function connect(array $data = []): AutomationSource
    {
        $this->actingAs($this->pm)->put('/projects/CRM/automation/github', ['provider' => 'gitlab', 'repo' => 'https://gitlab.com/qa/e2e/-/pipelines', 'token' => self::TOKEN, 'with_report' => true, ...$data])->assertSessionHasNoErrors();

        return AutomationSource::sole();
    }

    public function test_the_newest_pipeline_arrives_and_a_retried_job_becomes_a_new_run(): void
    {
        $this->pipeline(11, '2026-12-24T01:10:00Z');
        $this->job(11, 101, '2026-12-24T01:09:00Z', ['CRM_LOGIN_TC_001' => 'fail', 'CRM_LOGIN_TC_002' => 'pass']);
        $this->jobs[11][] = ['id' => 102, 'name' => 'deploy', 'created_at' => '2026-12-24T01:05:00Z', 'finished_at' => '2026-12-24T01:06:00Z'];
        $source = $this->connect();
        $this->assertSame(['gitlab', null, 'qa/e2e', 'bot'], [$source->provider, $source->base_url, $source->repo, $source->github_login]);
        $run = AutomationRun::sole();
        $this->assertSame('gitlab', $run->source);
        $this->assertSame(2, $run->results()->count());
        $this->get('/projects/CRM/automation/github')->assertInertia(fn ($p) => $p->where('source.provider', 'gitlab')->where('source.url', 'https://gitlab.com/qa/e2e/-/pipelines')->has('fetches.data', 1));

        // hỏi lại: không có gì mới
        $this->artisan('automation:fetch')->assertSuccessful();
        $this->assertSame(1, AutomationRun::count());

        // bấm Retry ở GitLab: cùng pipeline, job mới
        $this->travelTo('2026-12-24 04:00:00');
        $this->pipeline(11, '2026-12-24T03:30:00Z', 'success');
        $this->job(11, 103, '2026-12-24T03:29:00Z', ['CRM_LOGIN_TC_001' => 'pass']);
        $this->artisan('automation:fetch')->assertSuccessful();
        $this->artisan('automation:fetch')->assertSuccessful();
        $this->assertSame(2, AutomationRun::count());
    }

    /** gitlab.com trả giờ có phần nghìn giây, database chỉ giữ tới giây (gặp khi chạy thật 25-12-2026) */
    public function test_times_with_milliseconds_do_not_invent_a_retry(): void
    {
        $this->pipeline(11, '2026-12-24T01:10:00.912Z');
        $this->job(11, 101, '2026-12-24T01:10:00.480Z', ['CRM_LOGIN_TC_001' => 'fail'], stamp: '');
        $source = $this->connect();
        // file kết quả không ghi giờ: lấy giờ của pipeline, không phải lúc tải về
        $this->assertSame('2026-12-24 01:10:00', AutomationRun::sole()->started_at->utc()->format('Y-m-d H:i:s'));

        $this->artisan('automation:fetch')->assertSuccessful();
        $this->artisan('automation:fetch')->assertSuccessful();
        $this->assertSame([1], $source->fetches()->pluck('attempt')->all());

        // chạy tiếp job deploy: artifact cũ không được nhập lần nữa
        $this->travelTo('2026-12-24 04:00:00');
        $this->pipeline(11, '2026-12-24T03:30:00.250Z', 'success');
        $this->artisan('automation:fetch')->assertSuccessful();
        $this->artisan('automation:fetch')->assertSuccessful();
        $this->assertSame([1, 2], $source->fetches()->orderBy('attempt')->pluck('attempt')->all());
        $this->assertSame(1, AutomationRun::count());
    }

    public function test_a_self_managed_server_needs_its_own_token_and_a_correct_address(): void
    {
        $this->connect(['base_url' => 'gitlab.congty.test', 'repo' => 'qa/e2e']);
        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), 'https://gitlab.congty.test/api/v4/projects/qa%2Fe2e'));
        $body = ['provider' => 'gitlab', 'repo' => 'qa/e2e', 'token' => '', 'with_report' => true];

        // token của máy chủ này không được gửi sang máy chủ khác
        $this->put('/projects/CRM/automation/github', ['base_url' => 'https://evil.example.com'] + $body)->assertSessionHasErrors('token');
        $this->put('/projects/CRM/automation/github', ['provider' => 'github', 'repo' => 'acme/e2e'] + $body)->assertSessionHasErrors('token');
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'evil.example.com') || str_contains($r->url(), 'api.github.com'));

        $this->put('/projects/CRM/automation/github', ['base_url' => 'https://html.example.com', 'token' => self::TOKEN] + $body)->assertSessionHasErrors('base_url');
        $this->put('/projects/CRM/automation/github', ['base_url' => 'http://169.254.169.254', 'token' => self::TOKEN] + $body)->assertSessionHasErrors('base_url');
        $this->put('/projects/CRM/automation/github', ['base_url' => '', 'repo' => 'e2e', 'token' => self::TOKEN] + $body)->assertSessionHasErrors('repo');
        $this->put('/projects/CRM/automation/github', ['base_url' => '', 'token' => 'wrong'] + $body)->assertSessionHasErrors('token');
    }
}
