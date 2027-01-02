<?php

namespace Tests\Feature\Projects;

use App\Ingest\AssetEditor;
use App\Ingest\TableDocument;
use App\Models\IngestBatch;
use App\Models\ModuleNote;
use App\Models\Project;
use App\Models\ProjectDocument;
use App\Models\Requirement;
use App\Models\TestCase as TestCaseModel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;
use ZipArchive;

/** Nhập, xuất, đồng bộ file với repo skills: lỗi tìm thấy khi rà lần hai ngày 03-01-2027 (docs/BUGS.md) đã sửa thì không quay lại */
class SyncFileReviewTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private const REQ = 'docs/requirements/login/web/requirements_login_web.md';

    private const TC = 'docs/testcases/login/web/parts/part_01_web.md';

    private Project $project;

    private User $pm;

    private string $token;

    private function start(string $code = 'CRM'): void
    {
        $this->project = $this->project($code);
        $this->pm = $this->member($this->project, ['project_manager']);
        $this->project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập', 'folder' => 'login']);
        $this->token = (string) $this->actingAs($this->pm)->postJson("/projects/{$code}/tokens", ['name' => 'PM', 'write' => true, 'days' => 30])->json('token');
    }

    private function api(string $method, string $path, array $data = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->json($method, "/api/v1/projects/{$this->project->code}/".$path, $data, ['Authorization' => "Bearer {$this->token}"]);
    }

    private function push(string $path, string $content): array
    {
        return $this->api('POST', 'files', ['files' => [['path' => $path, 'content' => $content]]])->assertOk()->json('data.0');
    }

    private function reqFile(): string
    {
        $head = '| '.implode(' | ', TableDocument::REQUIREMENT_COLUMNS)." |\n|".str_repeat('---|', 7);

        return "# Đặc tả - Module Đăng nhập (`LOGIN`) · Nền tảng **Web**\n\n## Giao diện (STORY-LOGIN-01)\n\n{$head}\n| REQ-LOGIN-01 | Mở trang | a | b | 🟢 | - | DOM |\n\n"
            ."## Bảo mật (STORY-LOGIN-02)\n\n{$head}\n| REQ-LOGIN-02 | Khoá tài khoản | a | b | 🟢 | - | DOM |\n";
    }

    private function tcFile(string $scenario = 'Mở trang', string $steps = '1. Mở'): string
    {
        return "# Test Cases - Module Đăng nhập (`LOGIN`) · Web\n\n| ".implode(' | ', TableDocument::TEST_CASE_COLUMNS)." |\n|".str_repeat('---|', 13)
            ."\n| CRM_LOGIN_TC_001 | REQ-LOGIN-01 | LOGIN | High | {$scenario} |  | {$steps} |  | Thấy form | High | No | UI | @Smoke |\n";
    }

    private function pull(string $path, string $content): array
    {
        $data = $this->api('POST', 'pull', ['files' => [['path' => $path, 'content' => $content]]])->assertOk()->json('data');
        $ack = array_values(array_map(fn ($i) => ['type' => $i['type'], 'key' => $i['key'], 'version' => $i['version']], array_filter($data['items'], fn ($i) => $i['result'] !== 'conflict')));
        $ack === [] || $this->api('POST', 'pull/ack', ['items' => $ack])->assertOk();

        return [$data['files'][0]['content'] ?? $content, $data['items']];
    }

    private function files(TestResponse $response): array
    {
        $response->assertOk();
        if (! $response->baseResponse instanceof BinaryFileResponse) {
            preg_match('/filename="?([^";]+)/', (string) $response->headers->get('Content-Disposition'), $m);

            return [$m[1] => $response->streamedContent()];
        }
        $zip = new ZipArchive;
        $zip->open($response->baseResponse->getFile()->getPathname());
        $files = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $files[(string) $zip->getNameIndex($i)] = (string) $zip->getFromIndex($i);
        }
        $zip->close();

        return $files;
    }

    /** nhập trên web; trả các dòng không phải unchanged */
    private function import(array $files, bool $write = false): array
    {
        $payload = ['files' => array_map(fn ($p, $c) => ['path' => $p, 'content' => str_ends_with($p, '.xlsx') ? base64_encode($c) : $c], array_keys($files), $files)];
        $code = $this->project->code;
        $reports = $this->actingAs($this->pm)->postJson("/projects/{$code}/imports/preview", $payload)->assertOk()->json('files');
        $write && $this->actingAs($this->pm)->post("/projects/{$code}/imports", $payload)->assertSessionHasNoErrors();

        return array_values(array_filter(array_merge(...array_column($reports, 'rows')), fn ($r) => $r['result'] !== 'unchanged'));
    }

    // 1
    public function test_story_changed_on_the_web_survives_pull_then_push()
    {
        $this->start();
        $this->push(self::REQ, $this->reqFile());
        $two = $this->project->workItems()->where('external_code', 'STORY-LOGIN-02')->sole();
        $this->actingAs($this->pm)->patch('/projects/CRM/requirements/REQ-LOGIN-01/story', ['story_id' => $two->id])->assertSessionHasNoErrors();
        [$content, $items] = $this->pull(self::REQ, $this->reqFile());
        $this->push(self::REQ, $content);
        $this->assertSame('STORY-LOGIN-02', Requirement::query()->where('req_id', 'REQ-LOGIN-01')->sole()->story?->external_code);
    }

    // 2
    public function test_requirement_created_on_the_web_keeps_its_story_after_pull_then_push()
    {
        $this->start();
        $this->push(self::REQ, $this->reqFile());
        $one = $this->project->workItems()->where('external_code', 'STORY-LOGIN-01')->sole();
        app(AssetEditor::class)->create($this->project, $this->pm, $this->project->modules()->sole(), 'requirement', ['title' => 'Nhớ mật khẩu', 'platforms' => ['web']]);
        $this->actingAs($this->pm)->patch('/projects/CRM/requirements/REQ-LOGIN-03/story', ['story_id' => $one->id])->assertSessionHasNoErrors();
        [$content, $items] = $this->pull(self::REQ, $this->reqFile());
        $this->push(self::REQ, $content);
        $this->assertSame('STORY-LOGIN-01', Requirement::query()->where('req_id', 'REQ-LOGIN-03')->sole()->story?->external_code);
    }

    // 3
    public function test_importing_excel_keeps_the_markdown_file_the_case_lives_in()
    {
        $this->start();
        $this->push(self::TC, $this->tcFile());
        $excel = $this->files($this->actingAs($this->pm)->get('/projects/CRM/test-cases/export?format=xlsx'));
        TestCaseModel::query()->sole()->applyVersioned(['priority' => 'low'], 'api');
        $this->import($excel, true); // Excel đưa Priority về High
        $this->assertSame('high', TestCaseModel::query()->sole()->priority->value);
        TestCaseModel::query()->sole()->applyVersioned(['scenario' => 'Sửa trên web'], 'web', $this->pm);
        $this->assertSame(self::TC, $this->api('GET', 'pull')->json('data.0.file'));
    }

    // 4
    public function test_a_moved_file_is_followed()
    {
        $this->start();
        $this->push(self::TC, $this->tcFile());
        $new = 'docs/testcases/login/web/test_cases_login_web.md';
        $this->assertSame('unchanged', $this->push($new, $this->tcFile())['status']);
        TestCaseModel::query()->sole()->applyVersioned(['scenario' => 'Sửa trên web'], 'web', $this->pm);
        $this->assertSame($new, $this->api('GET', 'pull')->json('data.0.file'));
    }

    // 5
    public function test_document_pushed_before_its_module_exists_joins_the_module_later()
    {
        $this->start();
        $path = 'docs/documents/pay/guide.md';
        $this->push($path, "# Guide\n\nText\n");
        $this->project->modules()->create(['prefix' => 'PAY', 'name' => 'Thanh toán', 'folder' => 'pay']);
        $this->push($path, "# Guide\n\nText\n");
        $this->assertSame('PAY', ProjectDocument::query()->sole()->module?->prefix);
    }

    // 6
    public function test_sending_story_null_clears_it()
    {
        $this->start();
        $this->push(self::REQ, $this->reqFile());
        $this->api('POST', 'batches', ['requirements' => [['req_id' => 'REQ-LOGIN-01', 'story' => null]]])->assertOk();
        $this->assertNull(Requirement::query()->where('req_id', 'REQ-LOGIN-01')->sole()->story_id);
    }

    public function test_sending_an_unknown_story_is_reported()
    {
        $this->start();
        $r = $this->api('POST', 'batches', ['requirements' => [['req_id' => 'REQ-LOGIN-09', 'title' => 'x', 'story' => 'STORY-LOGIN-77']]])->assertOk()->json('data.results.0');
        $this->assertNotNull($r['message'], json_encode($r));
    }

    // 7
    public function test_excel_round_trip_when_the_project_code_is_a_platform_name()
    {
        $this->start('WEB');
        $base = ['project_id' => $this->project->id, 'module_id' => $this->project->modules()->sole()->id];
        (new TestCaseModel)->applyVersioned([...$base, 'tc_id' => 'WEB_LOGIN_TC_001', 'platform' => 'mobile', 'scenario' => 'x'], 'api');
        (new TestCaseModel)->applyVersioned([...$base, 'tc_id' => 'WEB_LOGIN_TC_002', 'platform' => 'web', 'scenario' => 'y'], 'api');
        $files = $this->files($this->actingAs($this->pm)->get('/projects/WEB/test-cases/export?format=xlsx'));
        $this->assertSame([], $this->import($files));
    }

    public function test_excel_requirements_round_trip_when_the_project_code_is_a_platform_name()
    {
        $this->start('API');
        $base = ['project_id' => $this->project->id, 'module_id' => $this->project->modules()->sole()->id];
        (new Requirement)->applyVersioned([...$base, 'req_id' => 'REQ-LOGIN-01', 'title' => 'x', 'platforms' => ['web']], 'api');
        $this->assertSame([], $this->import($this->files($this->actingAs($this->pm)->get('/projects/API/requirements/export?format=xlsx'))));
    }

    // 8
    public function test_excel_round_trip_keeps_every_extra_column()
    {
        $this->start();
        $base = ['project_id' => $this->project->id, 'module_id' => $this->project->modules()->sole()->id];
        foreach ([1, 2, 3] as $m) {
            $extra = [];
            foreach (range(1, 8) as $i) {
                $extra["Cột {$m}.{$i}"] = "v{$i}";
            }
            (new TestCaseModel)->applyVersioned([...$base, 'tc_id' => "CRM_LOGIN_TC_00{$m}", 'platform' => 'web', 'scenario' => 'x', 'extra' => $extra], 'api');
        }
        $this->assertSame([], $this->import($this->files($this->actingAs($this->pm)->get('/projects/CRM/test-cases/export?format=xlsx')), true));
    }

    // 9
    public function test_self_closed_br_round_trips_through_excel()
    {
        $this->start();
        $this->push(self::TC, $this->tcFile('Mở trang', '1. Mở<br/>2. Bấm'));
        $this->assertSame([], $this->import($this->files($this->actingAs($this->pm)->get('/projects/CRM/test-cases/export?format=xlsx'))));
    }

    // 10
    public function test_time_cells_in_excel_keep_the_time()
    {
        $this->start();
        $path = (string) tempnam(sys_get_temp_dir(), 'tm-');
        $w = new Writer;
        $w->openToFile($path);
        $w->addRow(Row::fromValues(['TC ID', 'Test Scenario', 'Test Steps', 'Test Data', 'Expected Result']));
        $cell = fn (float $v, string $f) => new Cell\NumericCell($v, new Style(format: $f));
        $w->addRow(new Row([Cell::fromValue('CRM_LOGIN_TC_001'), Cell::fromValue('Giờ'), Cell::fromValue('1. Chọn'), $cell(8.5 / 24, 'h:mm'), Cell::fromValue('ok')]));
        $w->addRow(new Row([Cell::fromValue('CRM_LOGIN_TC_002'), Cell::fromValue('Ngày giờ'), Cell::fromValue('1. Chọn'), $cell(46376 + 14.5 / 24, 'dd/mm/yyyy hh:mm'), Cell::fromValue('ok')]));
        $w->addRow(new Row([Cell::fromValue('CRM_LOGIN_TC_003'), Cell::fromValue('Khoảng'), Cell::fromValue('1. Chọn'), $cell(25.5 / 24, '[h]:mm'), Cell::fromValue('ok')]));
        $w->addRow(new Row([Cell::fromValue('CRM_LOGIN_TC_004'), Cell::fromValue('Phần trăm'), Cell::fromValue('1. Chọn'), $cell(0.5, '0%'), Cell::fromValue('ok')]));
        $w->addRow(new Row([Cell::fromValue('CRM_LOGIN_TC_005'), Cell::fromValue('Số 0 đầu'), Cell::fromValue('1. Chọn'), $cell(912345678, '0000000000'), Cell::fromValue('ok')]));
        $w->close();
        $this->import(['tc_web.xlsx' => (string) file_get_contents($path)], true);
        $data = TestCaseModel::query()->orderBy('tc_id')->pluck('test_data', 'tc_id')->all();
        $this->assertStringContainsString('8:30', (string) $data['CRM_LOGIN_TC_001']);
        $this->assertStringContainsString('14:30', (string) $data['CRM_LOGIN_TC_002']);
        $this->assertStringContainsString('25:30', (string) $data['CRM_LOGIN_TC_003']);
    }

    // 11: Excel cắt ô quá 32.767 ký tự: dòng đó bị chặn kèm lý do, chữ đang có không mất
    public function test_a_cell_cut_by_excel_does_not_replace_the_full_text()
    {
        $this->start();
        $this->push(self::TC, $this->tcFile('Mở trang', str_repeat('Bước dài ', 4000)));
        $steps = TestCaseModel::query()->sole()->steps;
        $rows = $this->import($this->files($this->actingAs($this->pm)->get('/projects/CRM/test-cases/export?format=xlsx')), true);
        $this->assertSame(['blocked'], array_column($rows, 'result'));
        $this->assertSame($steps, TestCaseModel::query()->sole()->steps);
    }

    // 12
    public function test_ambiguity_status_notes_round_trip()
    {
        $this->start();
        $base = ['project_id' => $this->project->id, 'module_id' => $this->project->modules()->sole()->id, 'kind' => 'ambiguity', 'title' => 'Hỏi?'];
        foreach (['Open question for PO', 'answered by email, chờ xác nhận', 'Đã hỏi 19-09'] as $i => $note) {
            (new ModuleNote)->applyVersioned([...$base, 'code' => 'AMB-LOGIN-0'.($i + 1), 'status' => 'open', 'status_note' => $note], 'api');
        }
        $rows = $this->import($this->files($this->actingAs($this->pm)->get('/projects/CRM/requirements/export?format=md&module=LOGIN')));
        $this->assertSame([], array_map(fn ($r) => $r['key'].': '.implode(',', $r['changed']), $rows));
    }

    // 13: file không có ở máy và chỉ có xung đột: không được bảo lệnh tm ghi ra một file trống
    public function test_pull_never_returns_an_empty_file_for_a_missing_one()
    {
        $this->start();
        $this->push(self::TC, $this->tcFile());
        TestCaseModel::query()->sole()->applyVersioned(['scenario' => 'Sửa trên web'], 'web', $this->pm);
        $d = $this->api('POST', 'pull', ['files' => [['path' => self::TC, 'content' => null]]])->assertOk()->json('data');
        $this->assertSame('conflict', $d['items'][0]['result']);
        $this->assertSame([], $d['files']);
    }

    // 14
    public function test_pushing_a_waiting_file_again_does_not_queue_a_copy()
    {
        $this->start();
        $this->project->update(['review_limits' => ['updated_rows' => 1]]);
        $two = fn (string $s) => str_replace("| @Smoke |\n", "| @Smoke |\n| CRM_LOGIN_TC_002 |  | LOGIN | High | {$s} |  | 1. Mở |  | Thấy | High | No | UI | @Smoke |\n", $this->tcFile($s));
        $this->push(self::TC, $two('Một'));
        $this->assertSame('pending_review', $this->push(self::TC, $two('Hai'))['status']);
        $this->push(self::TC, $two('Hai'));
        $this->push(self::TC, $two('Hai'));
        $this->assertSame(1, IngestBatch::query()->where('status', 'pending_review')->count());
    }

    // 15
    public function test_a_document_goes_to_the_module_the_user_picked()
    {
        $this->start();
        $this->project->modules()->create(['prefix' => 'AUTH', 'name' => 'Xác thực', 'folder' => 'login']);
        $this->actingAs($this->pm)->post('/projects/CRM/requirements/documents', ['title' => 'Hướng dẫn', 'module' => 'LOGIN', 'content' => 'abc'])->assertSessionHasNoErrors();
        $this->assertSame('LOGIN', ProjectDocument::query()->sole()->module?->prefix);
    }

    // 16: tải Markdown về, sửa, nhập lại một file lẻ trên web; rồi xoá trên web
    public function test_uploading_a_loose_markdown_file_keeps_the_repo_path()
    {
        $this->start();
        $this->push(self::TC, $this->tcFile());
        $this->import(['test_cases_login_web.md' => $this->tcFile('Mở trang đăng nhập')], true);
        $this->assertSame('Mở trang đăng nhập', TestCaseModel::query()->sole()->scenario);
        $this->actingAs($this->pm)->delete('/projects/CRM/test-cases/CRM_LOGIN_TC_001')->assertSessionHasNoErrors();
        $pending = $this->api('GET', 'pull')->json('data.0');
        [$content, $items] = $this->pull($pending['file'], $pending['file'] === self::TC ? $this->tcFile('Mở trang đăng nhập') : '');
        $this->assertSame([self::TC, 'removed'], [$pending['file'], $items[0]['result']]);
    }

    // 17: phục hồi trên web rồi kéo về: vẫn đúng Story
    public function test_restored_requirement_returns_under_its_story()
    {
        $this->start();
        $this->push(self::REQ, $this->reqFile());
        $r = Requirement::query()->where('req_id', 'REQ-LOGIN-01')->sole();
        $r->moveToTrash($this->pm);
        [$content] = $this->pull(self::REQ, $this->reqFile());
        $this->assertStringNotContainsString('REQ-LOGIN-01', $content);
        $r->refresh()->restoreFromTrash();
        [$content, $items] = $this->pull(self::REQ, $content);
        $this->push(self::REQ, $content);
        $this->assertSame('STORY-LOGIN-01', $r->refresh()->story?->external_code, json_encode($items));
    }

    // 18
    public function test_undo_and_approve_paths()
    {
        $this->start();
        $this->project->update(['review_limits' => ['updated_rows' => 1]]);
        $this->push(self::REQ, $this->reqFile());
        $res = $this->push(self::REQ, str_replace('| a | b |', '| a2 | b |', $this->reqFile()));
        $this->assertSame('pending_review', $res['status']);
        $this->actingAs($this->pm)->post("/projects/CRM/imports/{$res['batch']}/approve")->assertSessionHasNoErrors();
        $this->assertSame(['a2', 'a2'], Requirement::query()->orderBy('id')->pluck('description')->all());
        $this->assertSame(['STORY-LOGIN-01', 'STORY-LOGIN-02'], Requirement::query()->orderBy('id')->get()->map(fn ($r) => $r->story?->external_code)->all());
        $this->actingAs($this->pm)->post("/projects/CRM/imports/{$res['batch']}/revert")->assertSessionHasNoErrors();
        $this->assertSame(['a', 'a'], Requirement::query()->orderBy('id')->pluck('description')->all());
    }
}
