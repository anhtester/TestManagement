<?php

namespace Tests\Feature\Projects;

use App\Automation\AutomationStatus;
use App\Automation\EvidenceStore;
use App\Automation\PlaywrightReport;
use App\Enums\ProjectRole;
use App\Models\Attachment;
use App\Models\AutomationResult;
use App\Models\AutomationRun;
use App\Models\IngestBatch;
use App\Models\Project;
use App\Models\TestCase as TestCaseModel;
use App\Models\User;
use App\Models\WorkItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;
use ZipArchive;

/** Nhận kết quả CI: JUnit, Playwright JSON, Allure; nối theo TC ID, gộp shard, phát hiện flaky, hoàn tác. */
class AutomationTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private Project $project;

    private User $qa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = $this->project();
        $this->qa = $this->member($this->project, ['qa']);
        $module = $this->project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập']);

        foreach (['001' => 'yes', '002' => 'yes', '003' => 'no', '004' => 'partial'] as $n => $automation) {
            (new TestCaseModel(['project_id' => $this->project->id, 'module_id' => $module->id]))
                ->applyVersioned(['tc_id' => "CRM_LOGIN_TC_{$n}", 'platform' => 'web', 'scenario' => "Kịch bản {$n}", 'automation' => $automation], 'upload');
        }
    }

    /** @param  array<string, mixed>  $data */
    private function send(string $name, string $content, array $data = [], ?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? $this->qa)->post('/projects/CRM/automation', ['file' => UploadedFile::fake()->createWithContent($name, $content), ...$data]);
    }

    /** @param  array<string, string>  $results  TC ID hoặc tên test => pass | fail | skipped */
    private function junit(array $results, string $at = '2026-12-20T01:00:00'): string
    {
        $cases = '';

        foreach ($results as $name => $result) {
            $cases .= "<testcase name=\"{$name} - đăng nhập\" classname=\"LoginTest\" time=\"1.5\">".match ($result) {
                'fail' => '<failure message="Expected 200">at LoginTest password: Zx9!kLm27q</failure>', 'skipped' => '<skipped/>', default => '',
            }.'</testcase>';
        }

        return "<?xml version=\"1.0\"?><testsuites><testsuite name=\"Login\" timestamp=\"{$at}\">{$cases}</testsuite></testsuites>";
    }

    public function test_junit_file_becomes_a_run_linked_by_tc_id()
    {
        $this->send('results.xml', $this->junit(['CRM_LOGIN_TC_001' => 'pass', 'CRM_LOGIN_TC_002' => 'fail', 'Không có mã' => 'pass', 'CRM_LOGIN_TC_099' => 'skipped']))
            ->assertSessionHasNoErrors()->assertRedirect('/projects/CRM/automation/CRM-A1');

        $run = AutomationRun::sole();
        $this->assertSame(['junit', 'web', 6000, 'CRM-A1'], [$run->format, $run->platform?->value, $run->duration_ms, $run->key()]);
        $this->assertSame(['CRM_LOGIN_TC_001', 'CRM_LOGIN_TC_002', null, 'CRM_LOGIN_TC_099'], AutomationResult::orderBy('id')->pluck('tc_key')->all());
        $error = (string) AutomationResult::where('result', 'fail')->sole()->error;
        $this->assertStringContainsString('Expected 200', $error);
        $this->assertStringNotContainsString('Zx9!kLm27q', $error); // mật khẩu trong log của CI bị che

        $this->get('/projects/CRM/automation/CRM-A1?show=unlinked')->assertInertia(fn ($p) => $p->where('results.total', 1)->where('stats.unlinked', 1)->where('stats.fail', 1));
        $this->get('/projects/CRM/automation/cases')->assertInertia(fn ($p) => $p
            ->where('summary', ['total' => 4, 'automated' => 2, 'planned' => 1, 'manual' => 1, 'flaky' => 0, 'failing' => 1, 'deprecated' => 0])
            ->where('cases.data.0.state.last', 'pass')->where('cases.data.2.state', null));
        $this->get('/projects/CRM/automation/cases?kind=planned')->assertInertia(fn ($p) => $p->where('cases.total', 1)->where('cases.data.0.key', 'CRM_LOGIN_TC_004'));
        $this->get('/projects/CRM')->assertInertia(fn ($p) => $p->where('progress.automated', 2));
        $this->get('/projects/CRM/automation/cases?kind=automated')->assertInertia(fn ($p) => $p->where('cases.total', 2));

        // Deprecated còn script: không tính vào số trên thẻ thì cũng không nằm trong danh sách mở từ thẻ
        TestCaseModel::where('tc_id', 'CRM_LOGIN_TC_002')->update(['is_deprecated' => true]);
        $this->get('/projects/CRM')->assertInertia(fn ($p) => $p->where('progress.automated', 1));
        $this->get('/projects/CRM/automation/cases?kind=automated')->assertOk()->assertInertia(fn ($p) => $p->where('cases.total', 1)->where('summary.automated', 1)->where('summary.deprecated', 1));
        $this->get('/projects/CRM/automation/cases?last=fail')->assertInertia(fn ($p) => $p->where('cases.total', 0)->where('summary.failing', 0));
        $this->get('/projects/CRM/automation/cases')->assertInertia(fn ($p) => $p->where('cases.total', 4));
    }

    public function test_playwright_json_reads_annotations_allure_labels_and_retries()
    {
        $label = base64_encode((string) json_encode(['type' => 'metadata', 'data' => ['labels' => [['name' => 'testId', 'value' => 'CRM_LOGIN_TC_002']]]]));
        $test = fn (string $status, array $results, array $notes = []) => ['projectName' => 'chromium', 'status' => $status, 'annotations' => $notes, 'results' => $results];
        $result = fn (string $status, ?string $error = null, array $files = []) => ['status' => $status, 'duration' => 100, 'startTime' => '2026-12-20T01:00:00.000Z', 'attachments' => $files] + ($error ? ['error' => ['message' => "\e[31m{$error}\e[39m"]] : []);
        $json = ['stats' => ['startTime' => '2026-12-20T01:00:00.000Z', 'duration' => 900], 'suites' => [['title' => 'login.spec.ts', 'file' => 'login.spec.ts', 'specs' => [], 'suites' => [[
            'title' => 'Đăng nhập', 'file' => 'login.spec.ts', 'specs' => [
                ['title' => 'đúng mật khẩu', 'file' => 'login.spec.ts', 'tests' => [$test('expected', [$result('passed')], [['type' => 'testId', 'description' => 'CRM_LOGIN_TC_001']])]],
                ['title' => 'sai mật khẩu', 'file' => 'login.spec.ts', 'tests' => [$test('flaky', [$result('failed', 'Timeout'), $result('passed', null, [['name' => 'm', 'contentType' => 'application/vnd.allure.message+json', 'body' => $label]])])]],
            ],
        ]]]]];
        $this->send('results.json', (string) json_encode($json), ['run_id' => 'gh-1', 'branch' => 'main'])->assertRedirect('/projects/CRM/automation/CRM-A1');

        [$first, $second] = AutomationResult::orderBy('id')->get()->all();
        $this->assertSame(['CRM_LOGIN_TC_001', 'Đăng nhập › đúng mật khẩu', 'chromium', 'pass', false], [$first->tc_key, $first->title, $first->variant, $first->result, $first->is_flaky]);
        $this->assertSame(['CRM_LOGIN_TC_002', 'pass', 1, true, 'Timeout'], [$second->tc_key, $second->result, $second->retries, $second->is_flaky, $second->error]);
        $this->assertSame('2026-12-20 01:00:00', AutomationRun::sole()->started_at->toDateTimeString());
        $this->assertTrue(AutomationStatus::for($this->project)['CRM_LOGIN_TC_002']['flaky']);
    }

    public function test_allure_zip_uses_the_test_id_label_and_last_attempt()
    {
        $zip = new ZipArchive;
        $zip->open($path = (string) tempnam(sys_get_temp_dir(), 'tm'), ZipArchive::OVERWRITE);
        $row = fn (string $status, int $start) => (string) json_encode(['uuid' => "u{$start}", 'name' => 'Đăng nhập đúng', 'fullName' => 'LoginTest.ok', 'status' => $status, 'start' => $start, 'stop' => $start + 50, 'labels' => [['name' => 'testId', 'value' => 'CRM_LOGIN_TC_001']]]);
        $zip->addFromString('b-result.json', $row('passed', 1766192500000));
        $zip->addFromString('a-result.json', $row('broken', 1766192400000));
        $zip->addFromString('x-container.json', '{"uuid":"c","children":[]}');
        $zip->close();

        $this->send('allure.zip', (string) file_get_contents($path))->assertSessionHasNoErrors();
        unlink($path);
        $result = AutomationResult::sole();
        $this->assertSame(['pass', 1, true], [$result->result, $result->retries, $result->is_flaky]);
    }

    /** @param  array<string, string>  $files */
    private function allureZip(array $files): string
    {
        $zip = new ZipArchive;
        $zip->open($path = (string) tempnam(sys_get_temp_dir(), 'tm'), ZipArchive::OVERWRITE);

        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }

        $zip->close();
        $data = (string) file_get_contents($path);
        unlink($path);

        return $data;
    }

    public function test_evidence_of_failed_allure_tests_is_kept_with_the_result_and_copied_to_the_bug()
    {
        Storage::fake('local');
        ob_start();
        imagepng(imagecreatetruecolor(4, 3));
        $png = (string) ob_get_clean();
        $file = fn (string $name, string $source) => ['name' => $name, 'source' => $source, 'type' => 'x'];
        $row = fn (string $id, string $status, array $files, array $steps = []) => (string) json_encode(['uuid' => $id, 'name' => $id, 'status' => $status, 'start' => 1766192400000, 'stop' => 1766192400050,
            'labels' => [['name' => 'testId', 'value' => $id]], 'attachments' => $files, 'steps' => $steps]);
        $zip = $this->allureZip([
            'a-result.json' => $row('CRM_LOGIN_TC_001', 'failed', [$file('Ảnh cuối', '1-attachment.png'), $file('trace', '3-attachment.zip'), $file('mã độc', '4-attachment.html'), $file('thiếu', '9-attachment.png'), $file('leo thư mục', '../b-result.json')],
                [['name' => 'Bước 1', 'status' => 'failed', 'attachments' => [$file('console log', '2-attachment.txt')]]]),
            'b-result.json' => $row('CRM_LOGIN_TC_002', 'passed', [$file('Ảnh cuối', '5-attachment.png')]),
            '1-attachment.png' => $png, '2-attachment.txt' => 'login password: Zx9!kLm27q', '3-attachment.zip' => "PK\x05\x06".str_repeat("\0", 18),
            '4-attachment.html' => '<!doctype html><html><script>1</script></html>', '5-attachment.png' => $png, '6-attachment.json' => '{"uuid":"x","status":"failed"}',
        ]);
        $this->send('allure.zip', $zip, ['run_id' => 'r1'])->assertSessionHasNoErrors();

        $this->assertSame(2, AutomationResult::count());
        $failed = AutomationResult::where('result', 'fail')->sole();
        $this->assertSame(['Ảnh cuối.png', 'console log.txt'], $failed->attachments->pluck('original_name')->all());
        $this->assertSame(2, Attachment::count());
        $this->assertStringNotContainsString('Zx9!kLm27q', (string) Storage::disk('local')->get($failed->attachments[1]->path));

        // gửi lại cùng kết quả: không nhân đôi file
        $this->send('allure.zip', $zip, ['run_id' => 'r1']);
        $this->assertSame(2, Attachment::count());

        $evidence = $this->get('/projects/CRM/automation/CRM-A1?show=fail')->inertiaProps('results.data.0.evidence');
        $this->assertSame([true, false], array_column($evidence, 'image'));
        $this->get($evidence[0]['url'])->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->actingAs(User::factory()->create())->get($evidence[0]['url'])->assertForbidden();

        $this->actingAs($this->qa)->post('/projects/CRM/tickets', ['type' => 'bug', 'title' => 'Không đăng nhập được', 'severity' => 'major', 'automation_result_id' => $failed->id])->assertSessionHasNoErrors();
        $bug = WorkItem::sole();
        $this->assertSame(['Ảnh cuối.png', 'console log.txt'], $bug->attachments->pluck('original_name')->all());
        $this->assertNotSame($failed->attachments[0]->path, $bug->attachments[0]->path);

        // vượt số lần giữ thì bỏ evidence của lần cũ, bản chép trong bug còn nguyên
        $this->send('new.xml', $this->junit(['CRM_LOGIN_TC_001' => 'pass'], '2026-12-21T01:00:00'));
        EvidenceStore::prune($bug->project_id, 1);
        $this->assertSame([0, 2], [$failed->attachments()->count(), $bug->attachments()->count()]);
        $this->assertCount(2, Storage::disk('local')->allFiles('attachments'));
    }

    public function test_playwright_html_report_gives_results_evidence_and_a_report_in_one_file()
    {
        Storage::fake('local');
        ob_start();
        imagepng(imagecreatetruecolor(4, 3));
        $png = (string) ob_get_clean();
        $shot = ['name' => 'screenshot', 'contentType' => 'image/png', 'path' => 'data/abc1.png'];
        $trace = ['name' => 'trace', 'contentType' => 'application/zip', 'path' => 'data/abc2.zip'];
        $log = ['name' => 'console log', 'contentType' => 'text/plain', 'body' => 'dòng log'];
        $context = ['name' => 'error-context', 'contentType' => 'text/markdown', 'path' => 'data/abc3.md'];
        $try = fn (string $status, array $files, array $errors = []) => ['status' => $status, 'duration' => 100, 'startTime' => '2026-12-20T01:00:00.000Z', 'errors' => $errors, 'attachments' => $files,
            'steps' => [['title' => 'Bấm Đăng nhập', 'steps' => [], 'attachments' => [0], ...($errors === [] ? [] : ['error' => 'x'])]]];
        $test = fn (string $title, string $outcome, array $results) => ['title' => $title, 'path' => ['Đăng nhập'], 'projectName' => 'chromium', 'location' => ['file' => 'login.spec.ts'], 'tags' => [], 'annotations' => [], 'outcome' => $outcome, 'results' => $results];
        $tests = [
            $test('CRM_LOGIN_TC_001 đúng', 'expected', [$try('passed', [$shot])]),
            $test('CRM_LOGIN_TC_002 sai', 'unexpected', [$try('timedOut', [$shot, $trace, $log, $context], [['message' => "\e[31mTimeout 800ms\e[39m"]])]),
            $test('CRM_LOGIN_TC_003 chập chờn', 'flaky', [$try('failed', [$log], ['lỗi kiểu cũ']), $try('passed', [])]),
        ];
        $inner = $this->allureZip(['f1.json' => (string) json_encode(['fileName' => 'login.spec.ts', 'tests' => $tests]), 'report.json' => (string) json_encode(['startTime' => 1766192400000, 'duration' => 900, 'files' => [['tests' => $tests]]])]);
        $html = '<!DOCTYPE html><html><head><title>Playwright Test Report</title><script>var a="data:application/zip;base64,"</script></head><body><template id="playwrightReportBase64">data:application/zip;base64,'.base64_encode($inner).'</template></body></html>';
        $zip = $this->allureZip(['playwright-report/trace/index.html' => '<!doctype html><html></html>', 'playwright-report/index.html' => $html, 'playwright-report/data/abc1.png' => $png, 'playwright-report/data/abc2.zip' => $this->allureZip(['0-trace.trace' => '{}', 'trace.network' => '']), 'playwright-report/data/abc3.md' => 'mật khẩu']);

        $this->send('playwright-report.zip', $zip)->assertSessionHasNoErrors();
        $run = AutomationRun::sole();
        $this->assertSame(['playwright', 900], [$run->format, $run->duration_ms]);
        $this->assertSame(['pass', 'fail', 'pass'], AutomationResult::orderBy('tc_key')->pluck('result')->all());
        $failed = AutomationResult::where('result', 'fail')->sole();
        $this->assertSame(['Timeout 800ms', 'broken', 'Bấm Đăng nhập', 'chromium'], [$failed->error, $failed->failure_type, $failed->step, $failed->variant]);
        $this->assertSame(['screenshot.png', 'trace.zip', 'console log.txt'], $failed->attachments->pluck('original_name')->all());

        // trace mở bằng trình xem trong app; tệp khác thì không, người ngoài dự án cũng không
        $files = $failed->attachments;
        $this->get("/projects/CRM/automation/traces/{$files[1]->id}")->assertOk()->assertInertia(fn ($page) => $page->component('projects/automation/trace')->where('tc', 'CRM_LOGIN_TC_002')->where('file', 'trace.zip'));
        $this->get("/projects/CRM/automation/traces/{$files[0]->id}")->assertNotFound();
        $this->actingAs(User::factory()->create())->get("/projects/CRM/automation/traces/{$files[1]->id}")->assertForbidden();

        // bug mang theo đủ evidence, kể cả trace; mở trace từ bug thì quay lại bug
        $this->actingAs($this->qa)->post('/projects/CRM/tickets', ['type' => 'bug', 'title' => 'Hết giờ', 'severity' => 'major', 'automation_result_id' => $failed->id])->assertSessionHasNoErrors();
        $bug = WorkItem::sole();
        $this->assertSame(['screenshot.png', 'trace.zip', 'console log.txt'], $bug->attachments->pluck('original_name')->all());
        $this->get("/projects/CRM/automation/traces/{$bug->attachments[1]->id}")->assertOk()->assertInertia(fn ($page) => $page->where('back', "/projects/CRM/ticket/{$bug->key()}"));

        // người bị tắt quyền xem lần chạy: thấy bug, mở được ảnh, không mở được trace
        $dev = $this->member($this->project, ['developer']);
        $keep = array_values(array_diff(ProjectRole::from('developer')->permissions(), ['test_case.view', 'requirement.view']));
        $this->actingAs($this->admin())->patch('/admin/roles', ['roles' => ['developer' => $keep]])->assertSessionHasNoErrors();
        [$shot, $trace] = $bug->attachments->map(fn (Attachment $a) => $a->url($this->project))->all();
        $this->actingAs($dev->fresh())->get($shot)->assertOk();
        $this->get($trace)->assertForbidden();
        $this->get("/projects/CRM/automation/traces/{$bug->attachments[1]->id}")->assertForbidden();
        $this->actingAs($this->qa);
        $flaky = AutomationResult::where('is_flaky', true)->sole();
        $this->assertSame(['lỗi kiểu cũ', 1, ['console log.txt']], [$flaky->error, $flaky->retries, $flaky->attachments->pluck('original_name')->all()]);

        // report mở được một mình: ảnh nằm trong file, trace ẩn đi nhưng thứ tự tệp giữ nguyên
        $saved = (string) Storage::disk('local')->get((string) $run->report_path);
        $files = PlaywrightReport::data($saved)['f1.json']['tests'][1]['results'][0]['attachments'];
        $this->assertSame('data:image/png;base64,'.base64_encode($png), $files[0]['path']);
        $this->assertSame(['_trace', 'console log'], [$files[1]['name'], $files[2]['name']]);
        $this->assertStringStartsWith('data:text/markdown;base64,', $files[3]['path']);
        $this->get('/projects/CRM/automation/CRM-A1/report/file')->assertOk();

        // một file index.html lẻ: vẫn đủ kết quả và report, chỉ thiếu ảnh
        $this->send('index.html', $html, ['run_id' => 'r2'])->assertSessionHasNoErrors();
        $this->assertNotNull(AutomationRun::where('external_code', 'r2')->sole()->report_path);
        $this->send('index.html', '<!doctype html><html><body>trang khác</body></html>')->assertSessionHasErrors('file');
    }

    public function test_trace_viewer_only_opens_traces_of_this_system()
    {
        $this->actingAs($this->qa)->get('/trace-viewer/index.html?trace='.urlencode(url('/projects/CRM/attachments/5?signature=x')))->assertOk();
        $csp = (string) $this->get('/trace-viewer/sw.bundle.js')->assertOk()->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("connect-src 'self' data: blob:", $csp);

        foreach (['https://evil.example/projects/CRM/attachments/5?x', '//evil.example/a.zip', url('/storage/a.zip'), url('/projects/CRM/attachments/5')] as $trace) {
            $this->get('/trace-viewer/index.html?trace='.urlencode($trace))->assertNotFound();
        }

        $this->get('/trace-viewer/index.html?trace[]=https://evil.example')->assertNotFound();
        $this->assertFileDoesNotExist(public_path('trace-viewer/index.html'));
        $this->post('/logout');
        $this->get('/trace-viewer/index.html')->assertRedirect('/login');
    }

    public function test_undoing_a_file_removes_its_evidence()
    {
        Storage::fake('local');
        $zip = $this->allureZip(['a-result.json' => (string) json_encode(['uuid' => 'a', 'name' => 'CRM_LOGIN_TC_001', 'status' => 'broken', 'attachments' => [['name' => 'log', 'source' => '1-attachment.txt']]]), '1-attachment.txt' => 'hết giờ']);
        $this->send('allure.zip', $zip);
        $this->assertSame(1, Attachment::count());
        $this->post('/projects/CRM/imports/'.IngestBatch::sole()->code.'/revert');
        $this->assertSame([0, []], [Attachment::withTrashed()->count(), Storage::disk('local')->allFiles('attachments')]);
    }

    public function test_shards_of_one_run_are_merged_and_each_file_can_be_undone()
    {
        $this->send('1.xml', $this->junit(['CRM_LOGIN_TC_001' => 'fail']), ['run_id' => 'gh-7']);
        $this->send('2.xml', $this->junit(['CRM_LOGIN_TC_001' => 'pass', 'CRM_LOGIN_TC_002' => 'pass']), ['run_id' => 'gh-7']);
        $this->assertSame([1, 2], [AutomationRun::count(), AutomationResult::count()]);
        $this->assertTrue(AutomationResult::where('tc_key', 'CRM_LOGIN_TC_001')->sole()->is_flaky);

        [$first, $second] = IngestBatch::orderBy('id')->get()->all();
        $this->post("/projects/CRM/imports/{$second->code}/revert")->assertRedirect();
        $left = AutomationResult::sole();
        $this->assertSame(['fail', false], [$left->result, $left->is_flaky]);

        $this->post("/projects/CRM/imports/{$first->code}/revert");
        $this->assertSame([0, 1], [AutomationRun::count(), AutomationRun::onlyTrashed()->count()]);

        // gửi lại sau khi hoàn tác thì được; người dùng đã xoá thì không tự sống lại
        $this->send('1.xml', $this->junit(['CRM_LOGIN_TC_001' => 'pass']), ['run_id' => 'gh-7'])->assertSessionHasNoErrors();
        $this->delete('/projects/CRM/automation/CRM-A1')->assertRedirect('/projects/CRM/automation');
        $this->send('1.xml', $this->junit(['CRM_LOGIN_TC_001' => 'pass']), ['run_id' => 'gh-7'])->assertSessionHasErrors('file');
        $this->get('/projects/CRM/trash')->assertInertia(fn ($p) => $p->where('items.0.key', 'CRM-A1'));
        $this->post('/projects/CRM/trash/automation_run/'.AutomationRun::onlyTrashed()->sole()->id.'/restore');
        $this->assertSame(1, AutomationRun::count());
    }

    public function test_flipping_results_across_runs_are_flaky()
    {
        foreach (['pass', 'fail', 'pass'] as $i => $result) {
            $this->send('r.xml', $this->junit(['CRM_LOGIN_TC_001' => $result, 'CRM_LOGIN_TC_002' => $i === 0 ? 'pass' : 'fail'], '2026-12-1'.$i.'T01:00:00'));
        }

        $state = AutomationStatus::for($this->project);
        $this->assertSame([true, 2, 'pass'], [$state['CRM_LOGIN_TC_001']['flaky'], $state['CRM_LOGIN_TC_001']['flips'], $state['CRM_LOGIN_TC_001']['last']]);
        $this->assertSame([false, 1, 'fail'], [$state['CRM_LOGIN_TC_002']['flaky'], $state['CRM_LOGIN_TC_002']['flips'], $state['CRM_LOGIN_TC_002']['last']]); // hỏng thật, không phải flaky
    }

    public function test_bad_files_and_missing_permission_are_refused()
    {
        $this->send('x.xml', '<?xml version="1.0"?><!DOCTYPE a [<!ENTITY x SYSTEM "file:///etc/passwd">]><testsuite><testcase name="&x;"/></testsuite>')->assertSessionHasErrors('file');
        $this->send('x.xml', '<testsuite')->assertSessionHasErrors('file');
        $this->send('x.json', '{"a":1}')->assertSessionHasErrors('file');
        $this->send('x.txt', 'abc')->assertSessionHasErrors('file');
        $this->send('ok.xml', $this->junit(['CRM_LOGIN_TC_001' => 'pass']), user: $this->member($this->project, ['developer']))->assertForbidden();
        $this->assertSame([0, 0], [AutomationRun::count(), IngestBatch::where('status', 'applied')->count()]);
    }

    public function test_ci_sends_results_with_a_token()
    {
        $token = (string) $this->actingAs($this->qa)->postJson('/projects/CRM/tokens', ['name' => 'CI', 'write' => true, 'days' => 30])->json('token');
        $this->app['auth']->forgetGuards();
        $send = fn (string $key) => $this->withToken($token)->post('/api/v1/projects/CRM/automation', [
            'file' => UploadedFile::fake()->createWithContent('r.xml', $this->junit(['CRM_LOGIN_TC_001' => 'pass', 'CRM_LOGIN_TC_002' => 'fail'])), 'run_id' => 'gh-9', 'ci_url' => 'https://ci.example.com/9',
        ], ['Accept' => 'application/json', 'Idempotency-Key' => $key]);

        $send('k1')->assertOk()->assertJsonPath('data.run', 'CRM-A1')->assertJsonPath('data.stats.fail', 1)->assertJsonPath('meta.replayed', false);
        $send('k1')->assertOk()->assertJsonPath('meta.replayed', true);
        $this->withToken($token)->getJson('/api/v1/projects/CRM/automation')->assertJsonPath('data.0.key', 'CRM-A1')->assertJsonPath('data.0.stats.pass', 1);
        $this->withToken($token)->getJson('/api/v1/projects/CRM/automation/cases?last=fail')->assertJsonPath('data.0.tc_id', 'CRM_LOGIN_TC_002')->assertJsonPath('meta.total', 1);

        $result = $this->withToken($token)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'tm_search_automation', 'arguments' => ['kind' => 'automated']]],
            ['Accept' => 'application/json, text/event-stream'])->json('result.content.0.text');
        $this->assertSame(2, json_decode((string) $result, true)['total']);
    }

    public function test_history_puts_many_runs_side_by_side_and_matches_each_run(): void
    {
        $runs = [
            ['2026-12-20', ['CRM_LOGIN_TC_001' => 'pass', 'CRM_LOGIN_TC_002' => 'pass', 'Không mã' => 'fail']],
            ['2026-12-21', ['CRM_LOGIN_TC_001' => 'fail', 'CRM_LOGIN_TC_002' => 'pass']],
            ['2026-12-22', ['CRM_LOGIN_TC_001' => 'pass', 'CRM_LOGIN_TC_003' => 'skipped']],
        ];

        foreach ($runs as [$day, $results]) {
            $this->send('r.xml', $this->junit($results, "{$day}T01:00:00"), ['branch' => $day === '2026-12-22' ? 'dev' : 'main'])->assertRedirect();
        }

        $this->get('/projects/CRM/automation/history')->assertInertia(fn ($p) => $p->component('projects/automation/history')
            ->has('runs', 3)->where('runs.0.stats.pass', 2)->where('runs.0.stats.fail', 1)->where('runs.0.stats.unlinked', 1)->where('runs.2.stats.skipped', 1)
            ->where('summary', ['cases' => 3, 'failed' => 1, 'flaky' => 1])->where('cases.total', 3)
            // hay hỏng nhất lên đầu; ô cùng thứ tự với các lần chạy, null = lần đó không chạy
            ->where('cases.data.0.key', 'CRM_LOGIN_TC_001')->where('cases.data.0.cells', [['result' => 'pass', 'flaky' => false], ['result' => 'fail', 'flaky' => false], ['result' => 'pass', 'flaky' => false]])->where('cases.data.0.fail', 1)->where('cases.data.0.ran', 3)
            ->where('cases.data.1.cells', [['result' => 'pass', 'flaky' => false], ['result' => 'pass', 'flaky' => false], null])->where('cases.data.2.cells', [null, null, ['result' => 'skipped', 'flaky' => false]])
            ->where('branches', ['dev', 'main']));
        // số trên thẻ bằng số dòng của danh sách; lọc nhánh thì chỉ còn lần chạy của nhánh đó
        $this->get('/projects/CRM/automation/history?show=fail')->assertInertia(fn ($p) => $p->where('cases.total', 1)->where('summary.cases', 3));
        $this->get('/projects/CRM/automation/history?show=flaky')->assertInertia(fn ($p) => $p->where('cases.total', 1));
        $this->get('/projects/CRM/automation/history?branch=main')->assertInertia(fn ($p) => $p->has('runs', 2)->where('summary.flaky', 0)->where('cases.data.0.cells', [['result' => 'pass', 'flaky' => false], ['result' => 'fail', 'flaky' => false]]));
        $this->get('/projects/CRM/automation/history?last=10&module=LOGIN&sort=rate&dir=asc')->assertInertia(fn ($p) => $p->where('cases.data.0.key', 'CRM_LOGIN_TC_001'));
        $this->get('/projects/CRM/automation/history?last=7')->assertSessionHasErrors('last');
    }
}
