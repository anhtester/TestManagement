<?php

namespace Tests\Feature\Projects;

use App\Enums\ProjectRole;
use App\Export\MarkdownExport;
use App\Ingest\ImportFiles;
use App\Ingest\IngestService;
use App\Ingest\TableDocument;
use App\Models\Project;
use App\Models\TestCase as TestCaseModel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Lỗi nhập, xuất, đồng bộ file tìm thấy khi rà ngày 01-01-2027 (docs/BUGS.md) đã sửa thì không quay lại */
class FileReviewTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private const PATH = 'docs/testcases/login/web/test_cases_login_web.md';

    private Project $project;

    private User $qa;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = $this->project();
        $this->qa = $this->member($this->project, ['qa']);
        $this->project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập', 'folder' => 'login']);
        $this->token = (string) $this->actingAs($this->qa)->postJson('/projects/CRM/tokens', ['name' => 'Máy QA', 'write' => true, 'days' => 30])->json('token');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return TestResponse<JsonResponse>
     */
    private function api(string $method, string $path, array $data = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->json($method, '/api/v1/projects/CRM/'.$path, $data, ['Authorization' => "Bearer {$this->token}"]);
    }

    private function file(string $scenario = 'Mở trang', string $after = 'Đoạn văn cuối file.'): string
    {
        return implode("\n", [
            '# Test Cases - `LOGIN` · Web', '', '## Nhóm A - Giao diện', '',
            '| '.implode(' | ', TableDocument::TEST_CASE_COLUMNS).' |', '|'.str_repeat('---|', 13),
            "| `CRM_LOGIN_TC_001` | REQ-LOGIN-01 | LOGIN | High | {$scenario} | - | 1. Mở trang | - | Vào trang chủ | High | No | - | @Smoke |", '', $after, '',
        ]);
    }

    /** @return array<string, mixed> */
    private function push(string $content): array
    {
        return $this->api('POST', 'files', ['files' => [['path' => self::PATH, 'content' => $content]]])->assertOk()->json('data.0');
    }

    /** @return array{content: string, item: array<string, mixed>} */
    private function pull(string $content, bool $theirs = false): array
    {
        $data = $this->api('POST', 'pull', ['files' => [['path' => self::PATH, 'content' => $content]], 'theirs' => $theirs])->assertOk()->json('data');

        return ['content' => $data['files'][0]['content'] ?? $content, 'item' => $data['items'][0]];
    }

    /** @return list<array<string, mixed>> */
    private function rows(string $markdown): array
    {
        return ImportFiles::document(['path' => self::PATH, 'content' => $markdown])->testCases;
    }

    public function test_a_paragraph_with_a_pipe_after_a_table_is_not_a_row()
    {
        $note = 'Ghi chú: trạng thái là `active | locked` khi chạy.';
        $file = $this->file(after: $note);
        $this->assertSame([1, 0], [$this->push($file)['stats']['created'], count(array_filter($this->rows($file), fn (array $row) => $row['error'] !== null))]);

        // kéo về: đoạn văn giữ nguyên từng chữ
        $this->actingAs($this->qa)->patch('/projects/CRM/test-cases/CRM_LOGIN_TC_001', ['platform' => 'web', 'scenario' => 'Sửa trên web'])->assertSessionHasNoErrors();
        $this->assertStringContainsString("\n{$note}\n", $this->pull($file)['content']);

        // bảng viết không có | ở hai đầu: dòng thiếu ô sau dòng trống vẫn phải báo, không âm thầm bỏ
        $bare = "# T · Web\n\nTC ID | Test Scenario | Test Steps | Expected Result\n---|---|---|---\nCRM_LOGIN_TC_001 | a | b | c\n\nCRM_LOGIN_TC_002 | a | b\n";
        $this->assertSame([null, true], [$this->rows($bare)[0]['error'], is_string($this->rows($bare)[1]['error'])]);
    }

    public function test_exported_rounds_come_back_the_same()
    {
        $this->api('POST', 'batches', ['test_cases' => [
            ['tc_id' => 'CRM_LOGIN_TC_001', 'platform' => 'web', 'scenario' => 'Có vòng', 'round' => 'V1'],
            ['tc_id' => 'CRM_LOGIN_TC_002', 'platform' => 'web', 'scenario' => 'Chưa có vòng'],
            ['tc_id' => 'CRM_LOGIN_TC_003', 'platform' => 'web', 'scenario' => 'Có nhóm, chưa có vòng', 'group_name' => 'Giao diện'],
        ]])->assertSuccessful();
        $files = (new MarkdownExport($this->project))->testCases(TestCaseModel::query()->with('module')->orderBy('id')->get());
        $plan = app(IngestService::class)->preview($this->project, $this->qa, [ImportFiles::document(['path' => (string) array_key_first($files), 'content' => (string) reset($files)])]);

        $this->assertSame(['created' => 0, 'updated' => 0, 'unchanged' => 3, 'blocked' => 0], $plan[0]['stats']);
    }

    public function test_taking_the_web_version_rewrites_a_broken_row_and_never_loses_the_web_edit()
    {
        $this->push($this->file());
        $this->actingAs($this->qa)->patch('/projects/CRM/test-cases/CRM_LOGIN_TC_001', ['platform' => 'web', 'scenario' => 'Sửa trên web', 'steps' => '1. Bước mới'])->assertSessionHasNoErrors();
        $broken = $this->file('Mở | trang');

        $this->assertSame('conflict', $this->pull($broken)['item']['result']);

        $pulled = $this->pull($broken, theirs: true);
        $this->assertSame('updated', $pulled['item']['result']);
        $this->assertStringContainsString('| Sửa trên web |', $pulled['content']);
        $this->assertStringContainsString('| 1. Bước mới |', $pulled['content']);
        $this->assertNull($this->rows($pulled['content'])[0]['error']);

        // đánh dấu đã kéo rồi đẩy lại file đó: bản web còn nguyên
        $this->api('POST', 'pull/ack', ['items' => [array_intersect_key($pulled['item'], ['type' => 1, 'key' => 1, 'version' => 1])]])->assertOk();
        $this->assertSame('unchanged', $this->push($pulled['content'])['status']);
        $this->assertSame('Sửa trên web', TestCaseModel::query()->sole()->scenario);
    }

    public function test_a_broken_row_deleted_on_the_web_is_a_conflict()
    {
        $this->push($this->file());
        $this->actingAs($this->member($this->project, ['project_manager']))->delete('/projects/CRM/test-cases/CRM_LOGIN_TC_001');
        $broken = $this->file('Sửa ở máy | này');

        $this->assertSame(['conflict', $broken], [$this->pull($broken)['item']['result'], $this->pull($broken)['content']]);
        $this->assertSame('removed', $this->pull($broken, theirs: true)['item']['result']);
    }

    public function test_an_extra_cell_of_zero_is_kept()
    {
        $this->api('POST', 'batches', ['test_cases' => [['tc_id' => 'CRM_LOGIN_TC_001', 'platform' => 'web', 'scenario' => 'x', 'extra' => ['Lần fail' => '0', 'Trống' => '']]]])->assertSuccessful();

        $this->assertSame(['Lần fail' => '0'], TestCaseModel::query()->sole()->extra);
    }

    public function test_two_columns_with_the_same_name_are_both_kept()
    {
        $file = "# T · Web\n\n| TC ID | Test Scenario | Test Steps | Expected Result | Note | Note |\n|---|---|---|---|---|---|\n| CRM_LOGIN_TC_001 | a | b | c | quan trọng | |\n| CRM_LOGIN_TC_002 | a | b | c | một | hai |\n";

        $this->assertSame([['Note' => 'quan trọng'], ['Note' => 'một', 'Note (2)' => 'hai']], array_map(fn (array $row) => $row['attributes']['extra'], $this->rows($file)));
    }

    public function test_importing_a_run_needs_to_see_test_cases_like_the_web()
    {
        // quyền sửa test case kéo theo quyền xem, nên bỏ cả nhóm
        $keep = array_values(array_filter(ProjectRole::from('qa')->permissions(), fn (string $permission) => ! str_starts_with($permission, 'test_case.')));
        $this->actingAs($this->admin())->patch('/admin/roles', ['roles' => ['qa' => $keep]])->assertSessionHasNoErrors();
        $report = "# Execution Report\n\n| Mục | Giá trị |\n|---|---|\n| **Run ID** | `run_20261224_1000` |\n| **Nền tảng** | Web |\n\n| TC ID | Kết quả |\n|---|---|\n| CRM_LOGIN_TC_001 | ✅ PASS |\n";
        $document = ImportFiles::document(['path' => 'docs/executions/run_20261224_1000/execution_report.md', 'content' => $report]);
        $this->assertNotNull($document->run);

        $this->assertSame('denied', app(IngestService::class)->preview($this->project, $this->qa->fresh(), [$document])[0]['status']);
    }
}
