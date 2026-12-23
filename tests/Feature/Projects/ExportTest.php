<?php

namespace Tests\Feature\Projects;

use App\Export\ExcelFile;
use App\Ingest\TableDocument;
use App\Models\Checklist;
use App\Models\IngestBatch;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\TestCase as TestCaseModel;
use App\Models\User;
use App\TestRuns\TestRunService;
use App\WorkItems\WorkItemService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;
use ZipArchive;

/** Xuất Markdown, Excel, CSV và nhập Excel: xuất ra rồi nhập lại phải không đổi gì (docs/PLAN.md mục 2.2). */
class ExportTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private Project $project;

    private User $pm;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = $this->project();
        $this->pm = $this->member($this->project, ['project_manager']);
        $module = $this->project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập', 'folder' => 'login']);
        $base = ['project_id' => $this->project->id, 'module_id' => $module->id];
        $story = $this->project->workItems()->create(['number' => 1, 'type' => 'story', 'external_code' => 'STORY-LOGIN-01', 'title' => 'Giao diện', 'module_id' => $module->id]);

        // cố ý có ô trống, dấu |, xuống dòng, công thức, và mục chỉ có trường tối thiểu
        (new Requirement)->applyVersioned([...$base, 'req_id' => 'REQ-LOGIN-01', 'title' => 'Tab `CRM | Login`', 'acceptance_criteria' => 'Dòng 1<br>Dòng 2', 'platforms' => ['web'], 'story_id' => $story->id, 'source' => '—'], 'api');
        (new Requirement)->applyVersioned([...$base, 'req_id' => 'REQ-LOGIN-02', 'title' => 'Dùng chung', 'platforms' => ['mobile', 'web'], 'status' => 'changed', 'status_note' => '18-08-2026'], 'api');
        (new Requirement)->applyVersioned([...$base, 'req_id' => 'REQ-LOGIN-03', 'title' => 'Tối thiểu'], 'api');
        $this->case($base, 1, ['group_code' => 'A', 'group_name' => 'Giao diện (Vòng 1)', 'round' => 'V1', 'steps' => '1. Mở<br>2. Nhìn', 'priority' => 'high', 'risk_level' => 'critical', 'automation' => 'yes', 'tags' => ['@Smoke', '@Web'], 'req_ids' => ['REQ-LOGIN-01', 'REQ-LOGIN-02']]);
        $this->case($base, 2, ['test_data' => '=1+1']);
        $this->case($base, 3, ['group_name' => 'POST /api/login', 'round' => 'V3', 'platform' => 'api', 'tags' => ['@Deprecated'], 'is_deprecated' => true]);
        $this->project->notes()->create([...$base, 'kind' => 'ambiguity', 'code' => 'AMB-LOGIN-01', 'title' => 'Khoá sau mấy lần?', 'level' => 'elevated', 'status' => 'answered', 'status_note' => 'Đã trả lời 19-09-2026', 'conclusion' => '5 | 10']);
        $this->project->notes()->create([...$base, 'kind' => 'risk', 'code' => 'RISK-LOGIN-01', 'title' => 'Dữ liệu chung']);
        $this->actingAs($this->pm);
    }

    /**
     * @param  array<string, int>  $base
     * @param  array<string, mixed>  $data
     */
    private function case(array $base, int $n, array $data): void
    {
        (new TestCaseModel)->applyVersioned([...$base, 'tc_id' => "CRM_LOGIN_TC_00{$n}", 'platform' => 'web', 'scenario' => "Kịch bản {$n}", ...$data], 'api');
    }

    /** @return array<string, string> tên file => nội dung */
    private function files(TestResponse $response): array
    {
        $response->assertOk();

        if (! $response->baseResponse instanceof BinaryFileResponse) {
            preg_match('/filename="?([^";]+)/', (string) $response->headers->get('Content-Disposition'), $m);

            return [$m[1] => $response->streamedContent()];
        }

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()));
        $files = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $files[(string) $zip->getNameIndex($i)] = (string) $zip->getFromIndex($i);
        }

        $zip->close();

        return $files;
    }

    /**
     * @param  array<string, string>  $files
     * @return array{files: list<array{path: string, content: string}>}
     */
    private function payload(array $files): array
    {
        return ['files' => array_map(
            fn ($path, $content) => ['path' => $path, 'content' => str_ends_with($path, '.xlsx') ? base64_encode($content) : $content], array_keys($files), $files,
        )];
    }

    /**
     * @param  array<string, string>  $files
     * @return array<string, int>
     */
    private function totals(array $files): array
    {
        $totals = [];

        foreach ($this->postJson('/projects/CRM/imports/preview', $this->payload($files))->assertOk()->json('files') as $file) {
            $this->assertSame([], $file['errors'], $file['path']);

            foreach ($file['stats'] as $key => $count) {
                $totals[$key] = ($totals[$key] ?? 0) + $count;
            }
        }

        return $totals;
    }

    public function test_markdown_and_excel_come_back_unchanged()
    {
        $markdown = $this->files($this->get('/projects/CRM/requirements/export?format=md'));
        $this->assertEqualsCanonicalizing(['docs/requirements/login/REQUIREMENTS_LOGIN_SUMMARY.md', 'docs/requirements/login/web/requirements_login_web.md'], array_keys($markdown));
        $this->assertSame(['created' => 0, 'updated' => 0, 'unchanged' => 7, 'blocked' => 0], $this->totals($markdown)); // 3 REQ, Story ở hai file, AMB, RISK

        $markdown = $this->files($this->get('/projects/CRM/test-cases/export?format=md'));
        $this->assertEqualsCanonicalizing(['docs/testcases/login/web/test_cases_login_web.md', 'docs/testcases/login/api/test_cases_login_api.md'], array_keys($markdown));
        $this->assertStringContainsString("## Vòng 3\n\n### POST /api/login", $markdown['docs/testcases/login/api/test_cases_login_api.md']);
        $this->assertSame(['created' => 0, 'updated' => 0, 'unchanged' => 3, 'blocked' => 0], $this->totals($markdown));

        $excel = $this->files($this->get('/projects/CRM/test-cases/export?format=xlsx'));
        $this->assertEqualsCanonicalizing(['test_cases_crm_web.xlsx', 'test_cases_crm_api.xlsx'], array_keys($excel));
        $this->assertSame(3, $this->totals($excel)['unchanged']);
        $this->assertSame(3, $this->totals($this->files($this->get('/projects/CRM/requirements/export?format=xlsx')))['unchanged']);
        // Excel, CSV ghi trạng thái bằng chữ (Excel vẽ 🟢 thành chấm xám); Markdown giữ ký hiệu
        $csv = $this->get('/projects/CRM/requirements/export?format=csv')->streamedContent();
        $this->assertMatchesRegularExpression('/,Active,/', $csv);
        $this->assertDoesNotMatchRegularExpression('/🟢|🟡|🔴|⚪/u', $csv);
        $this->assertStringContainsString('| 🟢 |', implode("\n", $this->files($this->get('/projects/CRM/requirements/export?format=md'))));

        $log = DB::table('activity_log')->where('event', 'exported')->where('log_name', 'test_case')->orderBy('id')->first();
        $this->assertSame(['md', 3], [json_decode($log->properties, true)['format'], json_decode($log->properties, true)['rows']]);
        $this->get('/projects/CRM/audit?event=exported')->assertOk()->assertInertia(fn ($p) => $p->has('logs.data', 6)); // thêm hai lượt xuất CSV, Markdown để kiểm cột trạng thái
    }

    /** AMB, RISK ra Excel, CSV: mức độ, trạng thái ghi bằng chữ, nhập lại không đổi gì */
    public function test_ambiguities_and_risks_export_to_excel_and_come_back_unchanged()
    {
        $excel = $this->files($this->get('/projects/CRM/requirements/ambiguities/export?format=xlsx'));
        $this->assertSame(['ambiguities_crm.xlsx'], array_keys($excel));
        $this->assertSame(['created' => 0, 'updated' => 0, 'unchanged' => 1, 'blocked' => 0], $this->totals($excel));

        $risks = $this->files($this->get('/projects/CRM/requirements/risks/export?format=xlsx'));
        $this->assertSame(1, $this->totals($risks)['unchanged']);

        $csv = $this->get('/projects/CRM/requirements/ambiguities/export?format=csv')->streamedContent();
        $this->assertStringContainsString('AMB-LOGIN-01,"Khoá sau mấy lần?",—,Elevated,—,"Answered Đã trả lời 19-09-2026","5 | 10"', $csv);
        $this->assertStringContainsString('RISK-LOGIN-01', $this->get('/projects/CRM/requirements/risks/export?format=csv')->streamedContent());
        $this->get('/projects/CRM/requirements/risks/export?format=md')->assertSessionHasErrors('format');
    }

    /** Xuất cả dự án: một zip theo cây docs/ của repo skills, phần Markdown nhập lại không đổi */
    public function test_whole_project_exports_to_one_zip_that_imports_back_unchanged()
    {
        $files = $this->files($this->get('/projects/CRM/export.zip'));
        $paths = array_keys($files);
        $this->assertSame('README.md', $paths[0]);
        foreach (['docs/requirements/login/web/requirements_login_web.md', 'docs/testcases/login/web/test_cases_login_web.md', 'docs/bugs/README.md', 'tickets/tickets_crm.xlsx'] as $path) {
            $this->assertContains($path, $paths);
        }
        $this->assertStringContainsString('requirement', $files['README.md']);
        // hai lần chạy tạo cùng một lúc vẫn là hai thư mục riêng
        $service = app(TestRunService::class);
        foreach ([1, 2] as $i) {
            $service->create($this->project, $this->member($this->project, ['qa']), ['name' => "R{$i}", 'platform' => 'web'], [TestCaseModel::query()->value('id')]);
        }
        $reports = preg_grep('#^docs/executions/.+/execution_report\.md$#', array_keys($this->files($this->get('/projects/CRM/export.zip'))));
        $this->assertCount(2, $reports);

        $docs = array_filter($files, fn ($path) => preg_match('#^docs/(requirements|testcases)/#', $path), ARRAY_FILTER_USE_KEY);
        $totals = $this->totals($docs);
        $this->assertSame([0, 0, 0], [$totals['created'], $totals['updated'], $totals['blocked']]);
        $this->assertGreaterThan(0, $totals['unchanged']);
    }

    /**
     * Gói của dự án có thư mục hệ thống (_book-api) nhập trọn vào một dự án trống cùng mã: đủ lần chạy, bug, checklist, tài
     * liệu; trạng thái bug giữ nguyên; nhập lần nữa không đổi gì. Trước đây lần chạy và bug thiếu thư mục hệ thống nên bị bỏ qua.
     */
    public function test_whole_project_zip_fills_an_empty_project()
    {
        $this->project->update(['namespace' => '_book-api']);
        $case = TestCaseModel::query()->where('tc_id', 'CRM_LOGIN_TC_001')->sole();
        $module = $this->project->modules()->sole();
        $service = app(TestRunService::class);

        foreach ([1, 2] as $i) {
            $service->create($this->project, $this->pm, ['name' => "Lần {$i}", 'platform' => 'web'], [$case->id]);
        }

        WorkItemService::nextNumber($this->project->id); // số 1 đã dùng cho Story ở setUp
        $bug = app(WorkItemService::class)->create($this->project, $this->pm, [
            'type' => 'bug', 'title' => 'Nút Lưu không phản hồi', 'severity' => 'major', 'priority' => 'high', 'platform' => 'web', 'test_case_id' => $case->id, 'module_id' => $module->id,
        ]);
        app(WorkItemService::class)->update($bug, $this->pm, ['status' => 'in_progress']);
        $this->post('/projects/CRM/imports', $this->payload([
            'docs/checklists/_book-api/login/web/checklist_smoke_20261222.md' => "## Checklist Smoke\n\n**Mã checklist:** `CL-smoke_20261222`\n\n### Nhóm: Trang đăng nhập\n\n| # | Trạng thái | Hạng mục kiểm tra | Kết quả kỳ vọng | Priority | REQ ID | TC ID liên quan | Execution ID |\n|---|---|---|---|---|---|---|---|\n| 1 | ☐ | Mở trang | Thấy form | P1 | REQ-LOGIN-01 | CRM_LOGIN_TC_001 | — |\n",
            'docs/user-guides/_book-api/login/user_guide_login.md' => "# Hướng dẫn đăng nhập\n\nMở trang.\n",
        ]))->assertSessionHasNoErrors();

        $old = $this->files($this->get('/projects/CRM/export.zip'));
        $docs = array_filter($old, fn ($path) => str_starts_with($path, 'docs/'), ARRAY_FILTER_USE_KEY);

        foreach (['executions', 'bugs', 'checklists', 'user-guides'] as $branch) {
            $this->assertNotEmpty(preg_grep("~^docs/{$branch}/_book-api/~", array_keys($docs)), $branch);
            $this->assertEmpty(preg_grep("~^docs/{$branch}/(?!_book-api/)~", array_keys($docs)), $branch);
        }

        $this->project->update(['code' => 'OLD']);
        $empty = $this->project();
        $empty->update(['namespace' => '_book-api']);
        $this->actingAs($this->member($empty, ['project_manager']));
        $this->post('/projects/CRM/imports', $this->payload($docs))->assertSessionHasNoErrors();

        $this->assertSame([3, 3, 2, 1, 1], [$empty->requirements()->count(), $empty->testCases()->count(), $empty->testRuns()->count(), Checklist::query()->where('project_id', $empty->id)->count(), $empty->documents()->count()]);
        $this->assertSame('in_progress', $empty->workItems()->where('type', 'bug')->sole()->status);
        $this->assertSame(['Lần 1', 'Lần 2'], $empty->testRuns()->orderBy('number')->pluck('name')->all());
        $this->assertEqualsCanonicalizing(array_keys($docs), array_values(preg_grep('~^docs/~', array_keys($this->files($this->get('/projects/CRM/export.zip'))))));

        $again = $this->totals($docs);
        $this->assertSame([0, 0, 0], [$again['created'], $again['updated'], $again['blocked']]);
    }

    public function test_export_follows_filters_and_permission()
    {
        $csv = $this->files($this->get('/projects/CRM/test-cases/export?format=csv&platform=web&q=TC_002'))['test_cases_crm.csv'];
        $lines = array_map(fn ($l) => str_getcsv($l, escape: ''), array_filter(explode("\n", substr($csv, 3))));
        $this->assertSame([TableDocument::TEST_CASE_COLUMNS, 'CRM_LOGIN_TC_002', "'=1+1"], [$lines[0], $lines[1][0], $lines[1][7]]);
        $this->assertCount(2, $lines);

        // đang lọc thì không kèm AMB, RISK của cả module
        $one = $this->files($this->get('/projects/CRM/requirements/export?format=md&status=changed'));
        $this->assertStringNotContainsString('AMB-LOGIN-01', (string) reset($one));
        $this->assertStringContainsString('| REQ-LOGIN-02 | Dùng chung | Mobile · Web |', (string) reset($one));
        $this->assertArrayHasKey('README.md', $this->files($this->get('/projects/CRM/requirements/export?format=md&q=khong co gi')));

        $this->get('/projects/CRM/requirements/export?format=exe')->assertSessionHasErrors('format');
        $this->actingAs(User::factory()->create())->get('/projects/CRM/test-cases/export?format=csv')->assertForbidden();
    }

    public function test_imports_excel_made_from_the_template()
    {
        $files = [];

        foreach (['requirements', 'test_cases'] as $kind) {
            $response = $this->get("/projects/CRM/imports/templates/{$kind}?format=xlsx")->assertOk();
            $files["{$kind}_sample_web.xlsx"] = (string) $response->getContent();
        }

        $this->post('/projects/CRM/imports', $this->payload($files))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(['upload_xlsx'], IngestBatch::query()->distinct()->pluck('source')->all());
        $case = TestCaseModel::where('tc_id', 'CRM_SAMPLE_TC_001')->sole();
        $this->assertSame(['web', '1. Bấm menu `Sản phẩm`<br>2. Nhìn bảng danh sách', ['@Smoke', '@Regression']], [$case->platform->value, $case->steps, $case->tags]);
        $this->get('/projects/CRM/imports?source=upload_xlsx')->assertInertia(fn ($p) => $p->has('batches.data', 2));
    }

    public function test_excel_keeps_what_it_cannot_express_and_needs_a_platform_for_new_cases()
    {
        $row = fn (string $id, string $scenario) => [$id, '', 'LOGIN', 'High', $scenario, '', '', '', '', '', 'No', '', '@Smoke'];
        $file = ExcelFile::content('TestCases', TableDocument::TEST_CASE_COLUMNS, [$row('CRM_LOGIN_TC_001', 'Đã sửa'), $row('CRM_LOGIN_TC_009', 'Mới')]);

        $report = $this->postJson('/projects/CRM/imports/preview', $this->payload(['bo-test.xlsx' => $file]))->json('files.0');
        $this->assertSame([true, 'updated', 'blocked'], [$report['needs_platform'], $report['rows'][0]['result'], $report['rows'][1]['result']]);

        $payload = $this->payload(['bo-test.xlsx' => $file]);
        $payload['files'][0]['platform'] = 'web';
        $this->post('/projects/CRM/imports', $payload)->assertRedirect();
        $case = TestCaseModel::where('tc_id', 'CRM_LOGIN_TC_001')->sole();
        $this->assertSame(['Đã sửa', 'A', 'V1', null], [$case->scenario, $case->group_code, $case->round, $case->priority]);
        $this->assertSame('web', TestCaseModel::where('tc_id', 'CRM_LOGIN_TC_009')->sole()->platform->value);

        // thiếu cột thì báo, không đoán
        $short = ExcelFile::content('TestCases', ['TC ID', 'Test Scenario'], [['CRM_LOGIN_TC_001', 'x']]);
        $this->assertStringContainsString('Test Steps', $this->postJson('/projects/CRM/imports/preview', $this->payload(['a.xlsx' => $short]))->json('files.0.errors.0'));
    }

    public function test_rejects_files_that_are_not_plain_workbooks()
    {
        $send = fn (string $name, string $content) => $this->postJson('/projects/CRM/imports/preview', $this->payload([$name => $content]));
        $send('a.xlsx', 'không phải excel')->assertStatus(422);
        $send('a.php.xlsx', ExcelFile::content('TestCases', TableDocument::TEST_CASE_COLUMNS, []))->assertStatus(422);
        $send('a.xlsm', 'x')->assertStatus(422);

        // có macro bên trong
        $path = (string) tempnam(sys_get_temp_dir(), 'tm-');
        file_put_contents($path, ExcelFile::content('TestCases', TableDocument::TEST_CASE_COLUMNS, []));
        $zip = new ZipArchive;
        $zip->open($path);
        $zip->addFromString('xl/vbaProject.bin', 'macro');
        $zip->close();
        $send('a.xlsx', (string) file_get_contents($path))->assertStatus(422);
        unlink($path);
    }
}
