<?php

namespace Tests\Feature\Projects;

use App\Export\ExcelFile;
use App\Models\BugRetest;
use App\Models\IngestBatch;
use App\Models\Project;
use App\Models\TestCase as TestCaseModel;
use App\Models\TestResult;
use App\Models\TestRun;
use App\Models\User;
use App\Models\WorkItem;
use App\TestRuns\TestRunService;
use App\WorkItems\WorkItemService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Nhập execution_report.md và BUG_*.md của repo skills: đọc đúng, nhập lại không trùng, hoàn tác được. */
class ExecutionImportTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private const REPORT = <<<'MD'
        # Execution Report — Login · Smoke

        | Thông tin | Nội dung |
        |---|---|
        | Run ID | run_1791925499 |
        | Nền tảng | `web` |
        | Môi trường | https://crm.example.test |
        | Trình duyệt | Chrome |
        | Người thực hiện | Anh Tester (agent hỗ trợ) |
        | Bắt đầu → Kết thúc | 14-10-2026 23:50 → 00:10 (~20 phút) |

        ## 2. Kết quả từng TC

        | TC ID | Test Scenario | Kết quả | Bước fail | Ghi chú |
        |---|---|---|---|---|
        | CRM_LOGIN_TC_001 | Mở trang | ✅ PASS | — | — |
        | CRM_LOGIN_TC_002 | Bấm logo | ❌ FAIL | 2, 3 | Xem FAIL #1 |
        | CRM_LOGIN_TC_003 | Đa trình duyệt | ⚠️ BLOCKED | — | Xem mục 4 |
        | CRM_LOGIN_TC_099 | Chưa nhập | ⏭️ SKIPPED | — | — |

        ## 3. Chi tiết TC FAIL

        ### FAIL #1 — CRM_LOGIN_TC_002 · Bấm logo

        | | |
        |---|---|
        | Bước fail | Bước 2 |
        | **Expected** | Về trang chủ |
        | **Actual** | Ra cổng `khách hàng` |

        ## 4. TC BLOCKED

        | TC ID | Nguyên nhân chặn | Cần gì để chạy được |
        |---|---|---|
        | CRM_LOGIN_TC_003 | Chỉ có Chrome | Cài Edge |
        MD;

    private const BUG = <<<'MD'
        # [BUG] Login — Logo dẫn sai trang

        ## Thông tin chung
        - **ID:** BUG_login_1787226513_TC002
        - **Severity:** 🟠 Major
        - **Priority:** P2
        - **Môi trường:** Chrome 150 | Windows 11
        - **Build / Version:** 1.0
        - **Test case liên quan:** `CRM_LOGIN_TC_002`
        - **Execution run:** `run_1791925499`
        - **Ngày phát hiện:** 14-10-2026

        ## Steps to Reproduce
        1. Mở trang đăng nhập
        2. Bấm logo

        ## Expected Result
        Về trang chủ

        ## Actual Result
        Ra cổng khách hàng

        ## Ghi chú thêm
        - **Tần suất:** luôn luôn

        ## Lịch sử retest
        <!-- Dòng mới thêm LÊN ĐẦU -->

        | Ngày | Build | Kết quả | Retest report | Ghi chú |
        |---|---|---|---|---|
        MD;

    private Project $project;

    private User $qa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = $this->project();
        $this->qa = $this->member($this->project, ['qa']);
        $module = $this->project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập']);

        foreach (['001', '002', '003'] as $n) {
            (new TestCaseModel(['project_id' => $this->project->id, 'module_id' => $module->id]))
                ->applyVersioned(['tc_id' => "CRM_LOGIN_TC_{$n}", 'platform' => 'web', 'scenario' => "Kịch bản {$n}"], 'upload');
        }
    }

    /**
     * @param  array<string, string>  $files  đường dẫn => nội dung
     * @return array<string, mixed>
     */
    private function files(array $files): array
    {
        return ['files' => array_map(fn (string $path, string $content) => ['path' => $path, 'content' => $content], array_keys($files), $files)];
    }

    public function test_report_and_bug_are_read_linked_and_never_duplicated()
    {
        // bug đứng trước trong danh sách file nhưng vẫn được nối tới lần chạy trong cùng lần nhập
        $files = $this->files(['docs/bugs/login/web/BUG_login_1787226513_TC002.md' => self::BUG, 'docs/executions/login/web/run_1791925499/execution_report.md' => self::REPORT]);
        $preview = collect($this->actingAs($this->qa)->postJson('/projects/CRM/imports/preview', $files)->assertOk()->json('files'));
        $this->assertSame(0, TestRun::count() + WorkItem::count());
        $this->assertSame([4, 1], [$preview->sum('stats.created') - 1, $preview->sum('stats.blocked')]); // lần chạy + 3 kết quả, + 1 bug

        $this->post('/projects/CRM/imports', $files)->assertRedirect();
        $run = TestRun::sole();
        $this->assertSame(['run_1791925499', 'Login · Smoke', 'done', 'https://crm.example.test', 'Chrome', 'import'], [$run->external_code, $run->name, $run->status, $run->environment, $run->device, $run->source]);
        // giờ trong báo cáo là giờ Việt Nam, lưu UTC; chạy qua nửa đêm
        $this->assertSame(['2026-10-14 16:50', '2026-10-14 17:10'], [$run->started_at->format('Y-m-d H:i'), $run->finished_at->format('Y-m-d H:i')]);
        $results = TestResult::with('testCase')->get()->keyBy(fn (TestResult $r) => substr($r->testCase->tc_id, -3));
        $this->assertSame(['pass', 'fail', 'blocked'], [$results['001']->result->value, $results['002']->result->value, $results['003']->result->value]);
        $this->assertSame(['2, 3', 'Ra cổng `khách hàng`'], [$results['002']->failed_step, $results['002']->actual]);
        $this->assertStringContainsString('Cài Edge', $results['003']->note);

        $bug = WorkItem::sole();
        $this->assertSame(['BUG_login_1787226513_TC002', 'Login — Logo dẫn sai trang', 'todo', 'high', 'major'], [$bug->external_code, $bug->title, $bug->status, $bug->priority->value, $bug->bug->severity->value]);
        $this->assertSame([$results['002']->id, '2026-10-14', "1. Mở trang đăng nhập\n2. Bấm logo"], [$bug->bug->test_result_id, $bug->bug->found_on->format('Y-m-d'), $bug->bug->steps]);

        $before = IngestBatch::count();
        $this->post('/projects/CRM/imports', $files);
        // dòng bị chặn của báo cáo vẫn để lại một lô để người nhập xem; không có gì được ghi thêm
        $this->assertSame([1, 3, 1, 'unchanged'], [TestRun::count(), TestResult::count(), WorkItem::count(), IngestBatch::latest('id')->first()->items()->first()->result]);
        $this->assertSame($before + 1, IngestBatch::count());
    }

    public function test_new_retest_rows_move_the_bug_but_people_keep_control_otherwise()
    {
        $path = 'docs/bugs/login/web/BUG_login_1787226513_TC002.md';
        $this->actingAs($this->qa)->post('/projects/CRM/imports', $this->files([$path => self::BUG]));
        $this->patch('/projects/CRM/ticket/CRM-1', ['status' => 'testing', 'priority' => 'low']);

        // nhập lại khi file không đổi: trạng thái, priority người đã đặt vẫn còn
        $this->post('/projects/CRM/imports', $this->files([$path => self::BUG]));
        $this->assertSame(['testing', 'low'], [WorkItem::sole()->status, WorkItem::sole()->priority->value]);

        $fixed = self::BUG."\n| 20-10-2026 | 1.1 | ✅ FIXED | — | Đã về trang chủ |\n| 18-10-2026 | 1.0 | ❌ NOT_FIXED | — | Vẫn lỗi |\n";
        $this->post('/projects/CRM/imports', $this->files([$path => $fixed]));
        $this->assertSame(['done', 'fixed', 2], [WorkItem::sole()->status, WorkItem::sole()->bug->resolution->value, BugRetest::count()]);
        $this->assertSame('2026-10-20', WorkItem::sole()->retests()->first()->retested_on->format('Y-m-d'));
        $this->post('/projects/CRM/imports', $this->files([$path => $fixed]));
        $this->assertSame(2, BugRetest::count());

        $batch = IngestBatch::latest('id')->first();
        $this->post("/projects/CRM/imports/{$batch->code}/revert");
        $this->assertSame(['testing', 0], [WorkItem::sole()->status, BugRetest::count()]);
    }

    public function test_reverting_a_bug_file_brings_back_the_day_the_bug_was_closed()
    {
        $path = 'docs/bugs/login/web/BUG_login_1787226513_TC002.md';
        $fixed = self::BUG."\n| 18-10-2026 | 1.0 | ✅ FIXED | - | Đã về trang chủ |\n";
        $this->actingAs($this->qa)->post('/projects/CRM/imports', $this->files([$path => $fixed]));
        $closed = WorkItem::sole()->resolved_at;
        $this->assertNotNull($closed);

        $this->travel(40)->days();
        $this->post('/projects/CRM/imports', $this->files([$path => str_replace('| 18-10-2026 |', "| 25-10-2026 | 1.1 | ❌ NOT_FIXED | - | Lỗi lại |\n| 18-10-2026 |", $fixed)]));
        $this->assertSame('todo', WorkItem::sole()->status);

        $this->post('/projects/CRM/imports/'.IngestBatch::latest('id')->first()->code.'/revert');
        $this->assertSame(['done', $closed->toDateTimeString()], [WorkItem::sole()->status, WorkItem::sole()->resolved_at?->toDateTimeString()]);
    }

    public function test_reverting_a_report_removes_the_run_and_it_can_be_imported_again()
    {
        $files = $this->files(['execution_report.md' => str_replace("| Nền tảng | `web` |\n", '', self::REPORT)]);
        $this->actingAs($this->qa)->postJson('/projects/CRM/imports/preview', $files)->assertJsonPath('files.0.needs_platform', true);
        $files['files'][0]['platform'] = 'web';
        $this->post('/projects/CRM/imports', $files);
        $this->assertSame(3, TestResult::count());

        $this->post('/projects/CRM/imports/'.IngestBatch::sole()->code.'/revert')->assertRedirect();
        $this->assertSame([0, 0, 1], [TestRun::count(), TestResult::count(), TestRun::onlyTrashed()->count()]);
        $this->post('/projects/CRM/imports', $files);
        $this->assertSame([1, 3], [TestRun::count(), TestResult::count()]);

        // người xoá có chủ ý thì nhập lại không tự sống lại
        $this->delete('/projects/CRM/run/CRM-R1');
        $this->post('/projects/CRM/imports', $files);
        $this->assertSame(0, TestRun::count());
    }

    public function test_permission_and_secrets()
    {
        $ba = $this->member($this->project, ['ba']);
        $files = $this->files(['execution_report.md' => self::REPORT]);
        $this->actingAs($ba)->postJson('/projects/CRM/imports/preview', $files)->assertJsonPath('files.0.status', 'denied');

        $files = $this->files(['a.md' => str_replace('Xem FAIL #1', 'Khoá AKIAABCDEFGHIJKLMNOP', self::REPORT)]);
        $rows = collect($this->actingAs($this->qa)->postJson('/projects/CRM/imports/preview', $files)->json('files.0.rows'))->keyBy('key');
        $this->assertSame(['blocked', 'created'], [$rows['CRM_LOGIN_TC_002']['result'], $rows['CRM_LOGIN_TC_001']['result']]);
    }

    /** @return list<array{path: string, content: string}> */
    private function exported(string $format = 'md'): array
    {
        $response = $this->actingAs($this->qa)->get("/projects/CRM/tickets/export?format={$format}")->assertOk();
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()));
        $files = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $files[] = ['path' => (string) $zip->getNameIndex($i), 'content' => (string) $zip->getFromIndex($i)];
        }

        return $files;
    }

    /** @return array<string, int> */
    private function previewTotals(array $files): array
    {
        $totals = [];

        foreach ($this->actingAs($this->qa)->postJson('/projects/CRM/imports/preview', ['files' => $files])->assertOk()->json('files') as $file) {
            $this->assertSame([], $file['errors'], $file['path']);

            foreach ($file['stats'] as $key => $count) {
                $totals[$key] = ($totals[$key] ?? 0) + $count;
            }
        }

        return $totals;
    }

    public function test_bugs_export_to_bug_files_that_import_back_unchanged()
    {
        $this->actingAs($this->qa)->post('/projects/CRM/imports', $this->files([
            'docs/bugs/login/web/BUG_login_1787226513_TC002.md' => self::BUG, 'docs/executions/login/web/run_1791925499/execution_report.md' => self::REPORT,
        ]))->assertSessionHasNoErrors();

        // bug tạo trên web: mô tả tự do, retest ghi trên web
        $web = app(WorkItemService::class)->create($this->project, $this->qa, [
            'type' => 'bug', 'title' => 'Nút Lưu không phản hồi', 'description' => "Bấm **Lưu** không có gì xảy ra.\n\n- Chrome\n- Edge",
            'severity' => 'critical', 'priority' => 'high', 'platform' => 'web', 'steps' => '1. Mở form\n2. Bấm Lưu', 'actual' => 'Không phản hồi',
            'test_case_id' => TestCaseModel::query()->where('tc_id', 'CRM_LOGIN_TC_001')->value('id'), 'found_on' => '2026-12-20',
        ]);
        app(WorkItemService::class)->retest($web, $this->qa, ['result' => 'not_fixed', 'build' => '1.1', 'note' => 'Vẫn lỗi', 'retested_on' => '2026-12-21']);

        $files = $this->exported();
        $paths = array_column($files, 'path');
        $this->assertContains('docs/bugs/README.md', $paths);
        $this->assertContains('docs/bugs/login/web/BUG_login_1787226513_TC002.md', $paths);
        $this->assertCount(3, $files);
        $webFile = collect($files)->first(fn ($f) => str_starts_with($f['content'], '# [BUG] Nút Lưu'));
        $this->assertStringContainsString('- **Ticket:** CRM-'.$web->number, $webFile['content']);
        $this->assertStringContainsString('## Mô tả', $webFile['content']);

        $this->assertSame(['unchanged' => 2], array_filter($this->previewTotals($files)));
        $count = WorkItem::count();
        $this->actingAs($this->qa)->post('/projects/CRM/imports', ['files' => $files])->assertSessionHasNoErrors();
        $this->assertSame([$count, 1], [WorkItem::count(), $web->retests()->count()]);
    }

    /** Ô "Retest report" của file gốc không khớp lần chạy nào: file xuất ra ghi "—", nhập lại vẫn là lần retest cũ */
    public function test_exported_retests_are_recognised_when_imported_back()
    {
        $path = 'docs/bugs/login/web/BUG_login_1787226513_TC002.md';
        $original = self::BUG."\n| 15-10-2026 | 1.1 | NOT FIXED | retest_1787300000 | Vẫn lỗi |";
        $this->actingAs($this->qa)->post('/projects/CRM/imports', $this->files([$path => $original]))->assertSessionHasNoErrors();
        $bug = WorkItem::query()->where('type', 'bug')->sole();
        $this->assertSame(1, $bug->retests()->count());

        $this->assertSame(['unchanged' => 1], array_filter($this->previewTotals($this->exported())));
        $this->assertSame(['unchanged' => 1], array_filter($this->previewTotals($this->files([$path => $original])['files'])));
        $this->post('/projects/CRM/imports', ['files' => $this->exported()])->assertSessionHasNoErrors();
        $this->assertSame(1, $bug->retests()->count());
    }

    public function test_tickets_export_to_excel_and_csv()
    {
        app(WorkItemService::class)->create($this->project, $this->qa, ['type' => 'task', 'title' => 'Viết | test']);
        $csv = $this->actingAs($this->qa)->get('/projects/CRM/tickets/export?format=csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('CRM-1', $csv);
        $this->assertStringContainsString('Viết | test', $csv);
        $this->actingAs($this->qa)->get('/projects/CRM/tickets/export?format=xlsx')->assertOk()->assertHeader('Content-Type', ExcelFile::MIME);
        $this->actingAs($this->qa)->get('/projects/CRM/tickets/export?format=pdf')->assertSessionHasErrors('format');
    }

    public function test_runs_export_to_execution_reports_that_import_back_unchanged()
    {
        $this->actingAs($this->qa)->post('/projects/CRM/imports', $this->files(['docs/executions/login/web/run_1791925499/execution_report.md' => self::REPORT]))->assertSessionHasNoErrors();
        $imported = TestRun::sole();

        // lần chạy làm trên web: ghi chú nhiều dòng, có dấu |
        $cases = TestCaseModel::query()->orderBy('tc_id')->pluck('id')->all();
        $web = app(TestRunService::class)->create($this->project, $this->qa, ['name' => 'Hồi quy tay', 'platform' => 'web', 'environment' => 'Staging'], array_slice($cases, 0, 2));
        $results = $web->results()->orderBy('id')->get();
        app(TestRunService::class)->record($results[0], $this->qa, ['result' => 'pass', 'note' => "Dòng 1\nDòng 2 | có gạch"]);
        app(TestRunService::class)->record($results[1], $this->qa, ['result' => 'fail', 'failed_step' => '2', 'actual' => "Trắng trang\nkhông có lỗi"]);

        foreach ([$imported, $web] as $run) {
            $file = $this->actingAs($this->qa)->get("/projects/CRM/run/CRM-R{$run->number}/report.md")->assertOk();
            $content = $file->getContent();
            $this->assertStringContainsString('| Lần chạy | CRM-R'.$run->number.' |', $content);
            $preview = $this->actingAs($this->qa)->postJson('/projects/CRM/imports/preview', ['files' => [['path' => 'execution_report.md', 'content' => $content]]])->assertOk()->json('files.0');
            $this->assertSame([], $preview['errors']);
            $this->assertSame(['unchanged'], array_values(array_unique(array_column($preview['rows'], 'result'))), $run->key());
        }

        $this->actingAs($this->qa)->post('/projects/CRM/imports', ['files' => [['path' => 'execution_report.md', 'content' => $this->get("/projects/CRM/run/CRM-R{$web->number}/report.md")->getContent()]]]);
        $this->assertSame(2, TestRun::count());
    }
}
