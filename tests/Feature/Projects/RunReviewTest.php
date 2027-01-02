<?php

namespace Tests\Feature\Projects;

use App\Automation\AutomationStatus;
use App\Models\ApiToken;
use App\Models\Attachment;
use App\Models\AutomationResult;
use App\Models\AutomationRun;
use App\Models\IngestBatch;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Runner;
use App\Models\TestCase as TestCaseModel;
use App\Models\TestRun;
use App\Models\User;
use App\TestRuns\TestRunService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;
use ZipArchive;

/** Lần chạy, automation, job AI: lỗi tìm thấy khi rà lần hai ngày 03-01-2027 (docs/BUGS.md) đã sửa thì không quay lại */
class RunReviewTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private const AT = '2026-12-20T01:00:00.000Z';

    private const INSTANCE = '0b0e7a52-7a3b-4c55-9d0f-0a1b2c3d4e5f';

    private Project $project;

    private User $pm;

    /** @var array<int, TestCaseModel> */
    private array $cases = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo('2026-12-24 03:00:00');
        $this->project = $this->project();
        $this->pm = $this->member($this->project, ['project_manager']);
        $module = $this->project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập', 'folder' => 'login']);

        foreach ([1, 2, 3] as $n) {
            $this->cases[$n] = new TestCaseModel(['project_id' => $this->project->id, 'module_id' => $module->id]);
            $this->cases[$n]->applyVersioned(['tc_id' => "CRM_LOGIN_TC_00{$n}", 'platform' => 'web', 'scenario' => "Kịch bản {$n}"], 'upload');
        }

        $this->actingAs($this->pm);
    }

    private function zip(array $files): string
    {
        $zip = new ZipArchive;
        $zip->open($path = (string) tempnam(sys_get_temp_dir(), 'tm'), ZipArchive::OVERWRITE);
        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();
        $content = (string) file_get_contents($path);
        unlink($path);

        return $content;
    }

    private function send(string $name, string $content, array $data = []): void
    {
        $this->post('/projects/CRM/automation', ['file' => UploadedFile::fake()->createWithContent($name, $content), ...$data])->assertSessionHasNoErrors();
    }

    private function api(string $path, array $data): TestResponse
    {
        $plain = $this->pm->generateTokenString();
        $token = $this->pm->tokens()->create(['project_id' => $this->project->id, 'kind' => 'agent', 'name' => 'Agent', 'agent' => 'claude-code', 'token' => hash('sha256', $plain), 'abilities' => ApiToken::ABILITIES, 'expires_at' => now()->addYear()]);
        $this->app['auth']->forgetGuards();
        $r = $this->postJson("/api/v1/projects/CRM/{$path}", $data, ['Authorization' => "Bearer {$token->id}|{$plain}"]);
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->pm);

        return $r;
    }

    private function newRun(array $n): TestRun
    {
        return app(TestRunService::class)->create($this->project, $this->pm, ['name' => 'R', 'platform' => 'web'], array_map(fn ($i) => $this->cases[$i]->id, $n));
    }

    private function record(TestRun $run, int $n, array $data): void
    {
        $id = $run->results()->where('test_case_id', $this->cases[$n]->id)->value('id');
        $this->patch("/projects/CRM/run/CRM-R{$run->number}/results/{$id}", $data)->assertSessionHasNoErrors();
    }

    private function runner(): Runner
    {
        $this->postJson('/projects/CRM/jobs/runners', ['name' => 'Laptop', 'shared' => false])->assertCreated();
        $runner = Runner::sole();
        $runner->update(['agents' => [['id' => 'claude-code', 'version' => '1', 'auth' => null, 'logged_in' => true]], 'workflows' => ['execute-test-cases'], 'version' => '1.3.0', 'instance' => self::INSTANCE, 'last_seen_at' => now()]);

        return $runner;
    }

    private function allure(string $host, string $status, string $id = 'a'): string
    {
        return $this->zip(["{$id}-result.json" => (string) json_encode(['uuid' => $id, 'name' => 'login ok', 'fullName' => 'LoginTest.ok', 'status' => $status, 'start' => 1766192400000, 'stop' => 1766192400050,
            'labels' => [['name' => 'testId', 'value' => 'CRM_LOGIN_TC_001'], ['name' => 'host', 'value' => $host]]])]);
    }

    public function test_editing_an_automation_run_keeps_its_trashed_milestone(): void
    {
        $m = Milestone::create(['project_id' => $this->project->id, 'slug' => 'r1', 'name' => 'Release 1']);
        $this->send('a.zip', $this->allure('pc', 'passed'), ['milestone' => 'r1']);
        $run = AutomationRun::sole();
        $this->assertSame($m->id, $run->milestone_id);
        $m->moveToTrash($this->pm);

        // như edit-run.tsx: mốc không hiện nên gửi rỗng, chỉ báo đã sửa report_url
        $seen = $this->get('/projects/CRM/automation/CRM-A1')->inertiaProps('run.seen');
        $this->patch('/projects/CRM/automation/CRM-A1', ['milestone_id' => null, 'report_url' => 'https://ci.example.com/r', 'seen' => $seen, 'changed' => ['report_url']])->assertSessionHasNoErrors();
        $this->assertSame('https://ci.example.com/r', $run->refresh()->report_url);
        $this->assertSame($m->id, $run->milestone_id);
    }

    public function test_allure_rerun_on_another_ci_machine_replaces_the_result(): void
    {
        $this->send('1.zip', $this->allure('runner-aa', 'failed'), ['run_id' => 'x']);
        $this->send('2.zip', $this->allure('runner-bb', 'passed', 'b'), ['run_id' => 'x']);
        $this->assertSame('pass', AutomationStatus::for($this->project)['CRM_LOGIN_TC_001']['last']);
        $this->assertSame(1, AutomationResult::count());
    }

    public function test_copied_junit_files_are_not_retries(): void
    {
        $xml = '<testsuite name="Login" timestamp="2026-12-20T01:00:00"><testcase name="CRM_LOGIN_TC_001" classname="LoginTest" time="1"/></testsuite>';
        $this->send('surefire.zip', $this->zip(['surefire-reports/TEST-TestSuite.xml' => $xml, 'surefire-reports/junitreports/TEST-LoginTest.xml' => $xml]));
        $this->assertSame([1, 0], [AutomationResult::count(), AutomationResult::sole()->retries]);
    }

    public function test_evidence_of_a_run_in_the_trash_is_kept(): void
    {
        $zip = $this->zip(['a-result.json' => (string) json_encode(['uuid' => 'a', 'name' => 'CRM_LOGIN_TC_001', 'status' => 'failed', 'attachments' => [['name' => 'log', 'source' => '1-attachment.txt']]]), '1-attachment.txt' => 'hết giờ']);
        $this->send('a.zip', $zip);
        $this->assertSame(1, Attachment::count());
        $run = AutomationRun::sole();
        $this->delete('/projects/CRM/automation/CRM-A1');
        $this->send('b.zip', str_replace('xx', 'xx', $this->zip(['b-result.json' => (string) json_encode(['uuid' => 'b', 'name' => 'CRM_LOGIN_TC_002', 'status' => 'failed', 'attachments' => [['name' => 'log', 'source' => '1-attachment.txt']]]), '1-attachment.txt' => 'hết giờ nữa'])));
        $this->post("/projects/CRM/trash/automation_run/{$run->id}/restore")->assertSessionHasNoErrors();
        $this->assertSame(2, AutomationRun::count());
        $this->assertSame(1, AutomationResult::where('automation_run_id', $run->id)->sole()->attachments()->count());
    }

    public function test_undoing_an_ai_batch_does_not_wipe_a_later_confirmation(): void
    {
        $run = $this->newRun([1]);
        $this->api('runs/CRM-R1/results', ['results' => [['tc_id' => 'CRM_LOGIN_TC_001', 'result' => 'pass']]])->assertOk();
        $batch = IngestBatch::latest('id')->first();
        $this->travel(1)->days();
        $this->cases[1]->applyVersioned(['scenario' => 'Kịch bản mới'], 'web');
        $this->record($run, 1, ['result' => 'pass']);
        $r = $run->results()->sole();
        $this->assertSame(['web', '2026-12-25 03:00:00'], [$r->source, $r->executed_at->toDateTimeString()]);
        $this->post("/projects/CRM/imports/{$batch->code}/revert");
        $this->assertSame('pass', $run->results()->first()?->result?->value);
    }

    public function test_an_agent_that_runs_the_new_version_with_the_same_result_is_recorded(): void
    {
        $run = $this->newRun([1]);
        $this->api('runs/CRM-R1/results', ['results' => [['tc_id' => 'CRM_LOGIN_TC_001', 'result' => 'pass']]])->assertOk();
        $this->travel(1)->days();
        $this->cases[1]->applyVersioned(['scenario' => 'Kịch bản mới'], 'web');
        $this->api('runs/CRM-R1/results', ['results' => [['tc_id' => 'CRM_LOGIN_TC_001', 'result' => 'pass']]])->assertOk();
        $r = $run->results()->sole();
        $this->assertSame([2, '2026-12-25 03:00:00'], [$r->test_case_version, $r->executed_at->toDateTimeString()]);
    }

    public function test_a_job_is_not_given_for_a_test_case_in_the_trash(): void
    {
        $runner = $this->runner();
        $run = $this->newRun([1]);
        $this->record($run, 1, ['result' => 'fail']);
        $this->cases[1]->moveToTrash($this->pm);
        $this->post('/projects/CRM/jobs', ['run' => 1, 'cases' => 'failed', 'runner_id' => $runner->id, 'workflow' => 'execute-test-cases', 'agent' => 'claude-code', 'timeout_minutes' => 60])->assertSessionHasErrors('workflow');
    }

    public function test_an_untested_job_is_not_given_for_deprecated_or_trashed_cases(): void
    {
        $runner = $this->runner();
        $this->newRun([1, 2]);
        $this->cases[1]->moveToTrash($this->pm);
        $this->cases[2]->applyVersioned(['is_deprecated' => true], 'web');
        $this->post('/projects/CRM/jobs', ['run' => 1, 'runner_id' => $runner->id, 'workflow' => 'execute-test-cases', 'agent' => 'claude-code', 'timeout_minutes' => 60])->assertSessionHasErrors('workflow');
    }

    public function test_two_html_reports_start_at_the_first(): void
    {
        $html = fn (string $tc, int $at): string => '<!DOCTYPE html><html><head></head><body><script id="playwrightReportBase64" type="application/zip">data:application/zip;base64,'.base64_encode($this->zip([
            'report.json' => (string) json_encode(['startTime' => $at, 'duration' => 1000, 'files' => []]),
            'a.json' => (string) json_encode(['fileName' => "{$tc}.spec.ts", 'tests' => [['title' => $tc, 'projectName' => 'chromium', 'outcome' => 'expected', 'path' => [], 'results' => [['status' => 'passed', 'duration' => 1, 'startTime' => date('c', intdiv($at, 1000))]]]]]),
        ])).'</script></body></html>';
        $first = strtotime('2026-12-20T01:00:00Z') * 1000;
        $this->send('r.zip', $this->zip(['web/index.html' => $html('CRM_LOGIN_TC_001', $first), 'api/index.html' => $html('CRM_LOGIN_TC_002', $first + 7200000)]));
        $this->assertSame('2026-12-20 01:00:00', AutomationRun::sole()->started_at->toDateTimeString());
    }

    public function test_last_chunk_after_the_run_went_to_the_trash(): void
    {
        $run = $this->newRun([1]);
        $id = $run->results()->value('id');
        $url = $this->postJson("/projects/CRM/run/CRM-R1/results/{$id}/evidence", ['name' => 'a.txt', 'size' => 5])->assertOk()->json('url');
        $run->moveToTrash($this->pm);
        $this->assertLessThan(500, $this->call('PUT', $url.'&offset=0', [], [], [], ['HTTP_ACCEPT' => 'application/json'], 'hello')->status());
    }
}
