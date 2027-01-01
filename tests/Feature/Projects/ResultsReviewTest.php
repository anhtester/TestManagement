<?php

namespace Tests\Feature\Projects;

use App\Automation\ArtifactReader;
use App\Automation\AutomationStatus;
use App\Automation\ReportFile;
use App\Export\ChecklistMarkdown;
use App\Export\ReleaseReportMarkdown;
use App\Models\ApiToken;
use App\Models\AutomationFetch;
use App\Models\AutomationResult;
use App\Models\AutomationRun;
use App\Models\AutomationSource;
use App\Models\Checklist;
use App\Models\ChecklistResult;
use App\Models\IngestBatch;
use App\Models\Milestone;
use App\Models\Module;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\TestCase as TestCaseModel;
use App\Models\TestResult;
use App\Models\TestRun;
use App\Models\User;
use App\Queries\LatestResults;
use App\Queries\OverviewQuery;
use App\Reports\ReleaseReport;
use App\TestRuns\TestRunService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;
use ZipArchive;

/** Lỗi ở phần kết quả chạy, automation, báo cáo, checklist tìm thấy khi rà ngày 01-01-2027 (docs/BUGS.md) đã sửa thì không quay lại */
class ResultsReviewTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private const AT = '2026-12-20T01:00:00.000Z';

    private Project $project;

    private User $pm;

    private Module $module;

    /** @var array<int, TestCaseModel> */
    private array $cases = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = $this->project();
        $this->pm = $this->member($this->project, ['project_manager']);
        $this->module = $this->project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập', 'folder' => 'login']);

        foreach ([1, 2, 3] as $n) {
            $this->cases[$n] = new TestCaseModel(['project_id' => $this->project->id, 'module_id' => $this->module->id]);
            $this->cases[$n]->applyVersioned(['tc_id' => "CRM_LOGIN_TC_00{$n}", 'platform' => 'web', 'scenario' => "Kịch bản {$n}", 'expected_result' => "Dòng 1\nDòng 2"], 'upload');
        }

        $this->actingAs($this->pm);
    }

    /** @param  array<string, string>  $data */
    private function send(string $name, string $content, array $data = []): void
    {
        $this->post('/projects/CRM/automation', ['file' => UploadedFile::fake()->createWithContent($name, $content), ...$data])->assertSessionHasNoErrors();
    }

    /** @param  array<string, string>  $files */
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

    /** @param  list<string>  $results  của cùng một test, theo thứ tự trong file */
    private function suite(string $host, array $results, string $inside = ''): string
    {
        return '<testsuite name="login.spec.ts" timestamp="'.self::AT.'" hostname="'.$host.'">'.implode('', array_map(
            fn (string $r): string => '<testcase name="CRM_LOGIN_TC_001 đăng nhập" classname="login.spec.ts" time="1">'.($r === 'fail' ? '<failure message="sai"/>' : $inside).'</testcase>', $results,
        )).'</testsuite>';
    }

    /** @return list<array{string|null, string, int, bool}> trình duyệt, kết quả, số lần chạy lại, không ổn định */
    private function rows(): array
    {
        return array_values(AutomationResult::query()->orderBy('id')->get()->map(fn (AutomationResult $r): array => [$r->variant, $r->result, $r->retries, $r->is_flaky])->all());
    }

    public function test_playwright_junit_keeps_each_browser_apart(): void
    {
        $this->send('junit.xml', '<testsuites>'.$this->suite('chromium', ['fail']).$this->suite('webkit', ['pass']).'</testsuites>');

        $this->assertSame([['chromium', 'fail', 0, false], ['webkit', 'pass', 0, false]], $this->rows());
        $this->assertSame('fail', AutomationStatus::for($this->project)['CRM_LOGIN_TC_001']['last']);
    }

    public function test_the_name_of_a_ci_machine_is_not_a_browser(): void
    {
        $this->send('1.xml', '<testsuites>'.$this->suite('runner-aa', ['fail']).'</testsuites>', ['run_id' => 'a']);
        $this->send('2.xml', '<testsuites>'.$this->suite('runner-bb', ['pass']).'</testsuites>', ['run_id' => 'a']);

        $this->assertSame([[null, 'pass', 1, true]], $this->rows());
        $this->assertSame(sha1('login.spec.ts|CRM_LOGIN_TC_001 đăng nhập||CRM_LOGIN_TC_001'), AutomationResult::sole()->test_hash);
    }

    public function test_a_failed_data_set_is_not_hidden_by_the_next_one_that_passes(): void
    {
        $this->send('testng.xml', $this->suite('', ['pass', 'fail', 'pass']));

        $this->assertSame([[null, 'pass', 0, false], [null, 'fail', 0, false], [null, 'pass', 0, false]], $this->rows());
        $this->assertSame([null, '#2', '#3'], AutomationResult::query()->orderBy('id')->pluck('params')->all());
        $this->assertSame('fail', AutomationStatus::for($this->project)['CRM_LOGIN_TC_001']['last']);
    }

    /** surefire chạy lại: lần hỏng nằm trong chính testcase, không phải testcase khác; file thứ hai chép lại cùng kết quả thì không đếm thêm */
    public function test_real_retries_and_copies_of_a_report_stay_one_row(): void
    {
        $xml = $this->suite('', ['pass'], '<flakyFailure message="chậm"/>');
        $this->send('surefire.zip', $this->zip(['surefire-reports/TEST-Login.xml' => $xml, 'surefire-reports/junitreports/TEST-Login.xml' => $xml]));

        $this->assertSame([null, 'pass', true], [AutomationResult::sole()->variant, AutomationResult::sole()->result, AutomationResult::sole()->is_flaky]);
    }

    public function test_a_zip_with_two_formats_of_the_same_run_counts_each_test_once(): void
    {
        $json = json_encode(['stats' => ['startTime' => self::AT, 'duration' => 900], 'suites' => [['title' => 'login.spec.ts', 'file' => 'login.spec.ts', 'specs' => [
            ['title' => 'CRM_LOGIN_TC_001 đăng nhập', 'file' => 'login.spec.ts', 'tests' => [['projectName' => 'chromium', 'status' => 'expected', 'results' => [['status' => 'passed', 'duration' => 1, 'startTime' => self::AT]]]]],
        ]]]]);
        $this->send('results.zip', $this->zip(['junit.xml' => $this->suite('chromium', ['pass']), 'results.json' => (string) $json]));

        $this->assertSame([['chromium', 'pass', 0, false]], $this->rows());
        $this->assertSame('playwright', AutomationRun::sole()->format);
    }

    public function test_every_playwright_report_in_an_artifact_is_read(): void
    {
        $html = fn (string $tc): string => '<!DOCTYPE html><html><head></head><body><script id="playwrightReportBase64" type="application/zip">data:application/zip;base64,'.base64_encode($this->zip(['a.json' => (string) json_encode([
            'fileName' => "{$tc}.spec.ts", 'tests' => [['title' => $tc, 'projectName' => 'chromium', 'outcome' => 'unexpected', 'path' => [], 'results' => [['status' => 'failed', 'duration' => 1, 'startTime' => self::AT, 'errors' => ['sai']]]]],
        ])])).'</script></body></html>';
        $path = (string) tempnam(sys_get_temp_dir(), 'tm');
        file_put_contents($path, $this->zip(['web/playwright-report/index.html' => $html('CRM_LOGIN_TC_001'), 'api/playwright-report/index.html' => $html('CRM_LOGIN_TC_002')]));
        $reader = new ArtifactReader(false);
        $this->assertTrue($reader->add($path));
        unlink($path);

        $this->assertSame(['CRM_LOGIN_TC_001', 'CRM_LOGIN_TC_002'], array_column((new ReportFile((string) $reader->results(), 'artifact', 'CRM'))->tests, 'tc_key'));
    }

    /** GitLab tự dựng đặt time_zone thì API trả giờ +07:00 */
    public function test_gitlab_times_with_an_offset_are_stored_in_utc(): void
    {
        $this->travelTo('2026-12-24 03:00:00');
        $pipeline = fn (int $id, string $at): array => ['id' => $id, 'iid' => $id, 'status' => 'success', 'ref' => 'main', 'sha' => 'abc', 'web_url' => "https://gitlab.congty.test/qa/e2e/-/pipelines/{$id}", 'created_at' => '2026-12-24T09:00:00.000+07:00', 'updated_at' => $at];
        $pipelines = [$pipeline(11, '2026-12-24T09:10:00.000+07:00')];
        $job = ['id' => 101, 'name' => 'e2e', 'created_at' => '2026-12-24T09:10:00.000+07:00', 'finished_at' => '2026-12-24T09:10:00.000+07:00'];
        $zip = $this->zip(['junit.xml' => '<testsuites><testsuite name="s"><testcase name="CRM_LOGIN_TC_001" time="1"/></testsuite></testsuites>']);
        Http::preventStrayRequests();
        Http::fake(function (Request $request) use (&$pipelines, &$job, $zip) {
            $path = rawurldecode((string) preg_replace('~^https://[^/]+/api/v4/~', '', explode('?', $request->url())[0]));
            $after = (string) ($request->data()['updated_after'] ?? '2000-01-01');

            return Http::response(match (true) {
                $path === 'user' => ['username' => 'bot'],
                $path === 'projects/qa/e2e' => ['path_with_namespace' => 'qa/e2e'],
                str_ends_with($path, '/pipelines') => collect($pipelines)->filter(fn (array $p): bool => strtotime($p['updated_at']) >= strtotime($after))->values()->all(),
                str_ends_with($path, '/jobs') => [[...$job, 'artifacts_file' => ['filename' => 'a.zip', 'size' => strlen($zip)]]],
                default => $zip,
            });
        });
        $this->put('/projects/CRM/automation/github', ['provider' => 'gitlab', 'base_url' => 'https://gitlab.congty.test', 'repo' => 'qa/e2e', 'token' => 'FAKE-gitlab-token-0000', 'with_report' => false])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-24 02:00:00', AutomationSource::sole()->since->toDateTimeString());
        $this->assertSame('2026-12-24 02:10:00', AutomationFetch::sole()->ran_at->toDateTimeString());
        $this->assertSame(1, AutomationRun::count());

        // pipeline mới, rồi bấm Retry ở chính nó, đều trong 7 tiếng đầu
        $this->travelTo('2026-12-24 04:00:00');
        array_unshift($pipelines, $pipeline(12, '2026-12-24T10:40:00.000+07:00'));
        $job = [...$job, 'id' => 102, 'finished_at' => '2026-12-24T10:39:00.000+07:00'];
        Artisan::call('automation:fetch');
        $this->assertSame(2, AutomationRun::count());
        $pipelines[0] = $pipeline(12, '2026-12-24T10:55:00.000+07:00');
        $job = [...$job, 'id' => 103, 'finished_at' => '2026-12-24T10:54:00.000+07:00'];
        Artisan::call('automation:fetch');
        $this->assertSame(3, AutomationRun::count());
    }

    /**
     * Xem trước rồi nhập; hai bước phải nói giống nhau.
     *
     * @return array<string, string> mã => kết quả của dòng
     */
    private function import(string $path, string $content): array
    {
        $files = ['files' => [['path' => $path, 'content' => $content]]];
        $preview = array_column($this->postJson('/projects/CRM/imports/preview', $files)->assertOk()->json('files.0.rows'), 'result', 'key');
        $before = (int) IngestBatch::query()->max('id');
        $this->post('/projects/CRM/imports', $files)->assertSessionHasNoErrors();
        $batch = IngestBatch::query()->where('id', '>', $before)->first();
        $this->assertSame($preview, $batch === null ? array_map(fn (): string => 'unchanged', $preview) : $batch->items()->pluck('result', 'entity_key')->all());

        return $preview;
    }

    /** @param  array<string, mixed>  $data */
    private function record(TestRun $run, int $n, array $data): void
    {
        $id = $run->results()->where('test_case_id', $this->cases[$n]->id)->value('id');
        $this->patch("/projects/CRM/run/CRM-R{$run->number}/results/{$id}", $data)->assertSessionHasNoErrors();
    }

    public function test_importing_a_runs_own_report_changes_nothing_and_an_old_fail_stays_old(): void
    {
        $runs = app(TestRunService::class);
        $this->travelTo('2026-12-24 03:00:00');
        $old = $runs->create($this->project, $this->pm, ['name' => 'Cũ', 'platform' => 'web'], [$this->cases[1]->id, $this->cases[2]->id, $this->cases[3]->id]);
        $this->record($old, 1, ['result' => 'fail', 'failed_step' => '2 · `b`', 'actual' => "Sai\r\nhai dòng", 'step_results' => ['1' => 'pass', '2' => 'fail'], 'duration' => 30]);
        $this->record($old, 2, ['result' => 'blocked', 'actual' => 'Máy chủ | hỏng', 'note' => 'Chờ mở lại']);
        $this->record($old, 3, ['result' => 'pass', 'step_results' => ['1' => 'pass']]);
        $this->travelTo('2026-12-24 05:00:00');
        $new = $runs->create($this->project, $this->pm, ['name' => 'Mới', 'platform' => 'web'], [$this->cases[1]->id]);
        $this->record($new, 1, ['result' => 'pass']);
        $this->travelTo('2026-12-24 09:00:00');
        $runs->setStatus($old, $this->pm, 'done');
        $saved = fn (): array => $old->results()->orderBy('id')->get()->toArray();
        $before = $saved();
        $content = (string) $this->get("/projects/CRM/run/CRM-R{$old->number}/report.md")->assertOk()->getContent();
        $this->assertStringContainsString('| **Actual** | Máy chủ \| hỏng |', $content);

        $this->actingAs($this->member($this->project, ['qa']));
        $path = 'docs/executions/login/web/x/execution_report.md';
        $this->assertSame(['unchanged'], array_values(array_unique($this->import($path, $content))));
        $this->assertSame($before, $saved());

        // bản xuất trước đây không có Actual của mục Blocked: vẫn là không đổi
        $this->assertSame(['unchanged'], array_values(array_unique($this->import($path, (string) preg_replace('/## 4\. Chi tiết TC BLOCKED.*$/s', '', $content)))));
        $this->assertSame($before, $saved());

        // chữa ghi chú trong file: ghi chú đổi, giờ chạy và người chạy giữ nguyên
        $this->assertSame('updated', $this->import($path, str_replace('Chờ mở lại', 'Đã mở lại', $content))['CRM_LOGIN_TC_002']);
        $this->assertSame([...$before[1], 'note' => 'Đã mở lại', 'updated_at' => null], [...$saved()[1], 'updated_at' => null]);
        $this->assertSame('pass', LatestResults::for($this->project)->get($this->cases[1]->id)?->result);

        // kết luận trong file khác thật thì vẫn cập nhật, kết quả từng bước của lần cũ không còn đúng
        $this->assertSame('updated', $this->import($path, str_replace('| ✅ PASS |  |', '| ⏭️ SKIPPED |  |', str_replace('| ✅ PASS | - |', '| ⏭️ SKIPPED | - |', $content)))['CRM_LOGIN_TC_003']);
        $third = $old->results()->where('test_case_id', $this->cases[3]->id)->sole();
        $this->assertSame(['skipped', null, 'import', '2026-12-24 09:00:00'], [$third->result?->value, $third->step_results, $third->source, $third->executed_at?->toDateTimeString()]);
    }

    /** API: gửi lại một test case là thay cả kết quả (docs/API.md), trường không gửi thì trống như trước nay */
    public function test_results_sent_by_api_still_replace_the_whole_result(): void
    {
        $run = app(TestRunService::class)->create($this->project, $this->pm, ['name' => 'R', 'platform' => 'web'], [$this->cases[1]->id]);
        $this->record($run, 1, ['result' => 'fail', 'actual' => 'Sai', 'note' => 'Ghi chú', 'step_results' => ['1' => 'fail']]);
        $this->api("runs/CRM-R{$run->number}/results", ['results' => [['tc_id' => 'CRM_LOGIN_TC_001', 'result' => 'fail']]], $this->pm)->assertOk();

        $result = TestResult::sole();
        $this->assertSame([null, null, null, 'ai'], [$result->actual, $result->note, $result->step_results, $result->source]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return TestResponse<Response>
     */
    private function api(string $path, array $data, User $user): TestResponse
    {
        $plain = $user->generateTokenString();
        $token = $user->tokens()->create(['project_id' => $this->project->id, 'kind' => 'agent', 'name' => 'Agent', 'agent' => 'claude-code', 'token' => hash('sha256', $plain), 'abilities' => ApiToken::ABILITIES, 'expires_at' => now()->addDay()]);
        $this->app['auth']->forgetGuards();

        return $this->postJson("/api/v1/projects/CRM/{$path}", $data, ['Authorization' => "Bearer {$token->id}|{$plain}"]);
    }

    /** Như nút trên web: chạy test thì phải xem được test case */
    public function test_api_needs_the_right_to_see_test_cases_to_write_runs(): void
    {
        $run = app(TestRunService::class)->create($this->project, $this->pm, ['name' => 'R', 'platform' => 'web'], [$this->cases[1]->id]);
        $blind = $this->member($this->project, ['qa']);
        // Admin bỏ quyền xem test case của vai trò QA ở trang Vai trò và quyền
        DB::table('role_has_permissions')->whereIn('permission_id', DB::table('permissions')->where('name', 'test_case.view')->select('id'))
            ->whereIn('role_id', DB::table('roles')->where('name', 'qa')->select('id'))->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $missing = (string) __('perm.test_case.view');

        $this->assertStringContainsString($missing, (string) $this->api('runs', ['name' => 'Lén', 'platform' => 'web', 'filter' => ['module' => 'LOGIN']], $blind)->json('data.results.0.message'));
        $this->assertStringContainsString($missing, (string) $this->api("runs/CRM-R{$run->number}/results", ['results' => [['tc_id' => 'CRM_LOGIN_TC_001', 'result' => 'pass']], 'finish' => true], $blind)->json('data.results.0.message'));
        $this->assertStringContainsString($missing, (string) $this->api('uploads', ['run' => "CRM-R{$run->number}", 'tc_id' => 'CRM_LOGIN_TC_001', 'name' => 'a.png', 'size' => 10], $blind)->assertForbidden()->json('message'));
        $this->assertSame([1, 'open', null], [TestRun::count(), $run->refresh()->status, TestResult::sole()->result]);
    }

    /** @param  array<string, mixed>  $data */
    private function checklist(array $data): Checklist
    {
        $this->post('/projects/CRM/plans/checklists', ['type' => 'smoke', 'platform' => 'web', 'module_id' => null, 'title' => 'Smoke `web`', 'test_cases' => [], ...$data])->assertSessionHasNoErrors();

        return Checklist::query()->latest('id')->firstOrFail();
    }

    public function test_a_checklist_of_the_whole_system_moves_to_another_project(): void
    {
        $checklist = $this->checklist(['test_cases' => [$this->cases[1]->id], 'lines' => 'Mở trang chủ | Thấy logo']);
        $path = ChecklistMarkdown::path($this->project, $checklist);
        $content = ChecklistMarkdown::render($checklist);
        $this->assertSame(['unchanged'], array_values($this->import($path, $content)));

        $checklist->items()->delete();
        $checklist->forceDelete();
        $this->assertSame(['created'], array_values($this->import($path, $content)));
        $this->assertSame([$checklist->code, null, 2], [Checklist::sole()->code, Checklist::sole()->module_id, Checklist::sole()->items()->count()]);
        $this->assertSame('Dòng 1<br>Dòng 2', Checklist::sole()->items()->orderBy('no')->value('expected'));
    }

    public function test_importing_an_exported_checklist_finds_it_and_keeps_its_results(): void
    {
        // mọi mục cùng module LOGIN mà checklist không gắn module; file tải lẻ không nói thư mục
        $checklist = $this->checklist(['test_cases' => [$this->cases[1]->id, $this->cases[2]->id]]);
        $item = $checklist->items()->firstOrFail();
        $this->post("/projects/CRM/plans/checklists/{$checklist->id}/runs", [])->assertRedirect();
        $this->patch("/projects/CRM/plans/checklists/{$checklist->id}/runs/{$checklist->runs()->sole()->id}", ['item' => $item->id, 'result' => 'fail', 'note' => 'Hỏng'])->assertSessionHasNoErrors();
        $content = (string) $this->get("/projects/CRM/plans/checklists/{$checklist->id}/export.md")->getContent();

        $this->assertSame(['unchanged'], array_values($this->import('docs/checklists/login/web/checklist_smoke.md', $content)));
        $this->assertSame(['unchanged'], array_values($this->import('docs/checklists/login/web/checklist_smoke.md', str_replace('<br>', ' ', $content)))); // bản xuất trước đây
        $this->assertSame(1, Checklist::count());

        // chỉ đổi tiêu đề: lần rà đã có không được mất kết quả
        $this->assertSame(['updated'], array_values($this->import('docs/checklists/login/web/checklist_smoke.md', str_replace('## Smoke', '## Khói', $content))));
        $this->assertSame(['Khói web', 'Hỏng'], [Checklist::sole()->title, ChecklistResult::sole()->note]);

        // nội dung khác thật khi đã rà thì vẫn không ghi đè
        $checklist->update(['module_id' => $this->module->id]);
        $this->assertSame(['blocked'], array_values($this->import('docs/checklists/login/web/checklist_smoke.md', str_replace('Kịch bản 1', 'Việc khác', $content))));
    }

    public function test_release_report_file_counts_every_requirement_without_test_cases(): void
    {
        foreach (range(10, 89) as $n) {
            (new Requirement(['project_id' => $this->project->id, 'module_id' => $this->module->id]))->applyVersioned(['req_id' => "REQ-LOGIN-{$n}", 'title' => 'x', 'status' => 'active'], 'api');
        }

        $milestone = Milestone::create(['project_id' => $this->project->id, 'slug' => 'r1', 'name' => 'R1', 'status' => 'active']);
        $markdown = ReleaseReportMarkdown::render($this->project, $milestone, ReleaseReport::build($this->project, $milestone));

        $this->assertStringContainsString('**80 REQ chưa có TC:** REQ-LOGIN-10,', $markdown);
        $this->assertStringContainsString('REQ-LOGIN-59, ….', $markdown);
    }

    public function test_a_run_just_created_is_first_on_the_overview(): void
    {
        $runs = app(TestRunService::class);

        foreach (range(1, 5) as $day) {
            $this->travelTo("2026-12-1{$day} 03:00:00");
            $this->record($runs->create($this->project, $this->pm, ['name' => "R{$day}", 'platform' => 'web'], [$this->cases[1]->id, $this->cases[2]->id]), 1, ['result' => 'pass']);
        }

        $this->travelTo('2026-12-24 03:00:00');
        $runs->create($this->project, $this->pm, ['name' => 'Vừa tạo', 'platform' => 'web'], [$this->cases[1]->id]);

        $this->assertSame(['Vừa tạo', 'R5', 'R4', 'R3', 'R2'], array_column(OverviewQuery::runs($this->pm, collect([$this->project])), 'name'));
    }

    public function test_files_of_one_automation_run_can_be_undone_in_any_order(): void
    {
        foreach (['fail', 'pass', 'fail'] as $i => $result) {
            $this->send("{$i}.xml", $this->suite('', [$result]), ['run_id' => 'a']);
        }

        [$first, $second, $third] = IngestBatch::query()->orderBy('id')->get()->all();

        // bỏ file giữa rồi file cuối: về đúng kết quả của file đầu, không phải của file giữa đã hoàn tác
        $this->post("/projects/CRM/imports/{$second->code}/revert")->assertSessionHasNoErrors();
        $this->post("/projects/CRM/imports/{$third->code}/revert")->assertSessionHasNoErrors();
        $this->assertSame([[null, 'fail', 0, false]], $this->rows());
        $this->assertSame($first->id, AutomationResult::sole()->ingest_batch_id);

        $this->send('4.xml', $this->suite('', ['pass']), ['run_id' => 'a']);
        $this->post("/projects/CRM/imports/{$first->code}/revert")->assertSessionHasNoErrors();
        $this->post('/projects/CRM/imports/'.IngestBatch::query()->latest('id')->firstOrFail()->code.'/revert')->assertSessionHasNoErrors();
        $this->assertSame([0, 0], [AutomationResult::count(), AutomationRun::count()]);
    }
}
