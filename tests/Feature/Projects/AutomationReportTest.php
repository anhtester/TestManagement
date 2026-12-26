<?php

namespace Tests\Feature\Projects;

use App\Automation\ReportStore;
use App\Models\AutomationResult;
use App\Models\AutomationRun;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\SystemSetting;
use App\Models\TestCase as TestCaseModel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;
use ZipArchive;

/** Allure: bộ dữ liệu, bước hỏng, failed / broken; report một file HTML mở trong khung cách ly và chỉ giữ số bản đã đặt. */
class AutomationReportTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private const HTML = '<!DOCTYPE html><html><head><title>Allure Report</title></head><body><script>1</script></body></html>';

    private Project $project;

    private User $qa;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->project = $this->project();
        $this->qa = $this->member($this->project, ['qa']);
        $module = $this->project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập']);
        (new TestCaseModel(['project_id' => $this->project->id, 'module_id' => $module->id]))
            ->applyVersioned(['tc_id' => 'CRM_LOGIN_TC_001', 'platform' => 'web', 'scenario' => 'Đăng nhập', 'steps' => '1. Mở trang', 'priority' => 'high'], 'upload');
    }

    /** @param  list<array<string, mixed>>  $results */
    private function allure(array $results, array $data = []): TestResponse
    {
        $zip = new ZipArchive;
        $zip->open($path = (string) tempnam(sys_get_temp_dir(), 'tm'), ZipArchive::OVERWRITE);

        foreach ($results as $i => $r) {
            $zip->addFromString("{$i}-result.json", (string) json_encode($r + [
                'uuid' => "u{$i}", 'name' => 'Đăng nhập', 'fullName' => 'login.spec.ts › Đăng nhập', 'status' => 'passed', 'start' => 1766192400000 + $i * 1000, 'stop' => 1766192400050 + $i * 1000,
                'labels' => [['name' => 'testId', 'value' => 'CRM_LOGIN_TC_001'], ['name' => 'host', 'value' => "may-ci-{$i}"]],
            ]));
        }

        $zip->close();
        $content = (string) file_get_contents($path);
        unlink($path);

        return $this->actingAs($this->qa)->post('/projects/CRM/automation', ['file' => UploadedFile::fake()->createWithContent('allure.zip', $content), ...$data])->assertSessionHasNoErrors();
    }

    private function automationRun(string $at = '2026-12-20 01:00:00', array $data = []): AutomationRun
    {
        $number = (int) AutomationRun::withTrashed()->max('number') + 1;

        return AutomationRun::create(['project_id' => $this->project->id, 'number' => $number, 'name' => "Lần {$number}", 'format' => 'allure', 'started_at' => $at, 'duration_ms' => 1, ...$data])
            ->setRelation('project', $this->project);
    }

    private function sendReport(AutomationRun $run, string $html = self::HTML): TestResponse
    {
        $start = $this->actingAs($this->qa)->postJson("/projects/CRM/automation/{$run->key()}/report", ['name' => 'index.html', 'size' => strlen($html)])->assertOk();

        return $this->call('PUT', $start->json('url').'&offset=0', [], [], [], ['HTTP_ACCEPT' => 'application/json'], $html);
    }

    public function test_each_data_set_is_its_own_result_and_retries_still_merge()
    {
        $param = fn (string $role, array $more = []) => ['parameters' => [['name' => 'Project', 'value' => 'crm-chrome'], ['name' => 'Vai trò', 'value' => $role], ...$more]];
        $retry = ['name' => 'Retry', 'value' => '1', 'excluded' => true];
        $this->allure([
            ['status' => 'failed', 'statusDetails' => ['message' => "\e[31mSai tiêu đề\e[39m", 'trace' => "Sai tiêu đề\n    at login.spec.ts:10"], ...$param('admin'), 'steps' => [
                ['name' => 'Mở trang', 'status' => 'passed'], ['name' => 'Đăng nhập', 'status' => 'failed', 'steps' => [['name' => 'Bấm Login', 'status' => 'failed']]],
            ]],
            $param('khách'),
            ['status' => 'broken', 'statusDetails' => ['message' => 'Timeout'], ...$param('sale')],
            $param('sale', [$retry]),
            ['parameters' => [['name' => 'Mật khẩu', 'value' => 'bi-mat', 'mode' => 'masked'], ['name' => 'Ẩn', 'value' => 'x', 'mode' => 'hidden']]],
        ]);

        $rows = AutomationResult::orderBy('id')->get();
        $this->assertSame(['Vai trò: admin', 'Vai trò: khách', 'Vai trò: sale', 'Mật khẩu: ***'], $rows->pluck('params')->all());
        $this->assertSame(['fail', 'pass', 'pass', 'pass'], $rows->pluck('result')->all());
        $this->assertSame(['crm-chrome', 'failed', 'Đăng nhập › Bấm Login', 'Sai tiêu đề', 'at login.spec.ts:10'], [$rows[0]->variant, $rows[0]->failure_type, $rows[0]->step, $rows[0]->error, $rows[0]->trace]);
        $this->assertSame([1, true, 'broken', 'Timeout'], [$rows[2]->retries, $rows[2]->is_flaky, $rows[2]->failure_type, $rows[2]->error]); // lỗi của lần hỏng vẫn đọc được
    }

    public function test_report_is_served_in_a_sandbox_only_to_project_members()
    {
        $run = $this->automationRun();
        $this->sendReport($run)->assertOk()->assertJsonPath('done', true);
        $run->refresh();
        Storage::disk('local')->assertExists((string) $run->report_path);
        $this->assertStringStartsWith("reports/{$this->project->id}/", (string) $run->report_path);

        $this->get('/projects/CRM/automation/CRM-A1/report')->assertOk()->assertInertia(fn ($p) => $p->component('projects/automation/report')->where('run.has_report', true));
        $response = $this->get('/projects/CRM/automation/CRM-A1/report/file')->assertOk();
        $csp = (string) $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString('sandbox allow-scripts', $csp);
        $this->assertStringNotContainsString('allow-same-origin', $csp);
        $this->assertStringContainsString("default-src 'none'", $csp);
        $this->assertSame(self::HTML, $response->streamedContent());
        $this->assertStringContainsString("default-src 'self'", (string) $this->get('/projects/CRM/automation/CRM-A1')->headers->get('Content-Security-Policy'));

        $this->actingAs(User::factory()->create())->get('/projects/CRM/automation/CRM-A1/report/file')->assertForbidden();
        $this->actingAs($this->member($this->project, ['developer']))->deleteJson('/projects/CRM/automation/CRM-A1/report')->assertForbidden();

        // thay report: bản cũ bị xoá; xoá report: kết quả còn
        $old = (string) $run->report_path;
        $this->sendReport($run)->assertOk();
        Storage::disk('local')->assertMissing($old);
        $this->actingAs($this->qa)->delete('/projects/CRM/automation/CRM-A1/report')->assertRedirect('/projects/CRM/automation/CRM-A1');
        $this->assertSame([], Storage::disk('local')->allFiles('reports'));
        $this->get('/projects/CRM/automation/CRM-A1/report')->assertRedirect('/projects/CRM/automation/CRM-A1');
        $this->get('/projects/CRM/automation/CRM-A1')->assertInertia(fn ($p) => $p->where('run.has_report', false)->where('run.report_pruned', true));
    }

    public function test_the_device_of_a_ci_run_is_kept()
    {
        $label = fn (string $device) => ['labels' => [['name' => 'testId', 'value' => 'CRM_LOGIN_TC_001'], ['name' => 'device', 'value' => $device]]];
        $cloud = 'Pixel 10 · Android 17 · Real Device · BrowserStack';
        $this->allure([$label($cloud), $label($cloud)]);
        $this->allure([$label($cloud), $label('iPhone 17')]); // mỗi test một máy: không ghi cho cả lần chạy
        $this->allure([$label('Pixel 9')], ['device' => 'Sauce Labs']);
        $this->assertSame([$cloud, null, 'Sauce Labs'], AutomationRun::orderBy('id')->pluck('device')->all());
    }

    public function test_only_allure_html_is_accepted_as_a_report()
    {
        $run = $this->automationRun();
        $this->sendReport($run, '<!DOCTYPE html><html><body>Trang khác</body></html>')->assertUnprocessable();
        $this->sendReport($run, 'allure không phải html')->assertUnprocessable();
        $this->sendReport($run, '<!DOCTYPE html><html><title>Allure Report</title><script src="assets/index.js"></script></html>')->assertUnprocessable(); // report nhiều file
        $this->assertNull($run->refresh()->report_path);
        $this->assertSame([], Storage::disk('local')->allFiles());

        config(['uploads.report_max_kb' => 1]);
        $this->postJson('/projects/CRM/automation/CRM-A1/report', ['name' => 'index.html', 'size' => 2048])->assertJsonValidationErrors('size');
    }

    public function test_old_reports_are_dropped_but_milestone_runs_keep_theirs()
    {
        SystemSetting::put(ReportStore::SETTING, '2');
        $milestone = Milestone::create(['project_id' => $this->project->id, 'slug' => 'r1', 'name' => 'Release 1']);
        $runs = array_map(fn (int $day) => $this->automationRun("2026-12-0{$day} 01:00:00", $day === 1 ? ['milestone_id' => $milestone->id] : []), [1, 2, 3, 4]);

        foreach ($runs as $run) {
            $this->sendReport($run)->assertOk();
        }

        $this->assertSame([true, false, true, true], array_map(fn (AutomationRun $r) => $r->refresh()->report_path !== null, $runs));
        $this->assertNotNull($runs[1]->report_pruned_at);
        $this->assertCount(3, Storage::disk('local')->allFiles('reports'));
        $this->get('/projects/CRM/plans/r1')->assertInertia(fn ($p) => $p->where('automation.0.key', 'CRM-A1')->where('automation.0.has_report', true));
    }

    public function test_run_is_attached_to_a_milestone_and_failures_prefill_a_bug()
    {
        Milestone::create(['project_id' => $this->project->id, 'slug' => 'r1', 'name' => 'Release 1']);
        $this->allure([['status' => 'failed', 'statusDetails' => ['message' => 'Sai']]], ['milestone' => 'r1', 'report_url' => 'https://ci.example.com/report']);
        $this->assertSame(['Release 1', 'https://ci.example.com/report'], [AutomationRun::sole()->milestone?->name, AutomationRun::sole()->report_url]);
        $case = TestCaseModel::sole();
        $this->get('/projects/CRM/automation/CRM-A1')->assertInertia(fn ($p) => $p->where('createBug', true)
            ->where('results.data.0.case.id', $case->id)->where('results.data.0.case.steps', '1. Mở trang')->where('results.data.0.bugs', []));

        $this->post('/projects/CRM/tickets', ['type' => 'bug', 'title' => 'Sai tiêu đề', 'test_case_id' => $case->id, 'stay' => true])->assertSessionHasNoErrors();
        $this->get('/projects/CRM/automation/CRM-A1')->assertInertia(fn ($p) => $p->where('results.data.0.bugs.0.key', 'CRM-1'));

        $this->patch('/projects/CRM/automation/CRM-A1', ['milestone_id' => null, 'report_url' => null])->assertSessionHasNoErrors();
        $this->assertNull(AutomationRun::sole()->milestone_id);
        $this->patch('/projects/CRM/automation/CRM-A1', ['milestone_id' => 999])->assertSessionHasErrors('milestone_id');
        $this->patch('/projects/CRM/automation/CRM-A1', ['report_url' => 'javascript:alert(1)'])->assertSessionHasErrors('report_url');
        $this->post('/projects/CRM/automation', ['file' => UploadedFile::fake()->createWithContent('r.xml', '<testsuite><testcase name="a"/></testsuite>'), 'milestone' => 'khong-co'])->assertSessionHasErrors('file');
    }

    public function test_ci_sends_the_report_with_a_token()
    {
        $this->automationRun();
        $token = (string) $this->actingAs($this->qa)->postJson('/projects/CRM/tokens', ['name' => 'CI', 'write' => true, 'days' => 30])->json('token');
        $this->app['auth']->forgetGuards();
        $start = $this->withToken($token)->postJson('/api/v1/projects/CRM/automation/CRM-A1/report', ['size' => strlen(self::HTML)])->assertOk();
        $this->assertStringEndsWith('/projects/CRM/automation/CRM-A1/report', $start->json('data.report'));
        $url = (string) $start->json('data.url');
        $half = intdiv(strlen(self::HTML), 2);
        $put = fn (int $offset, string $part) => $this->call('PUT', $url."&offset={$offset}", [], [], [], ['HTTP_ACCEPT' => 'application/json'], $part);
        $put(0, substr(self::HTML, 0, $half))->assertOk()->assertJsonPath('done', false);
        $put($half, substr(self::HTML, $half))->assertOk()->assertJsonPath('done', true);
        $this->withToken($token)->getJson('/api/v1/projects/CRM/automation')->assertJsonPath('data.0.has_report', true);
    }
}
