<?php

namespace Tests\Feature\Projects;

use App\Models\IngestBatch;
use App\Models\Project;
use App\Models\ProjectDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Normalizer;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Kho Tài liệu: file Markdown không phải bảng dữ liệu, giữ nguyên văn, có phiên bản, hoàn tác, thùng rác. */
class DocumentTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private const GUIDE = 'docs/user-guides/login/user_guide_login.md';

    private const URL = '/projects/CRM/requirements/documents';

    private Project $project;

    private User $pm;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = $this->project();
        $this->pm = $this->member($this->project, ['project_manager']);
        $this->project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập', 'folder' => 'login']);
    }

    /**
     * @param  array<string, string>  $files
     * @return list<array<string, mixed>>
     */
    private function preview(array $files): array
    {
        return $this->actingAs($this->pm)->postJson('/projects/CRM/imports/preview', $this->payload($files))->assertOk()->json('files');
    }

    /**
     * @param  array<string, string>  $files
     * @return array{files: list<array{path: string, content: string}>}
     */
    private function payload(array $files): array
    {
        return ['files' => array_map(fn ($path, $content) => ['path' => $path, 'content' => $content], array_keys($files), $files)];
    }

    /** @param  array<string, string>  $files */
    private function import(array $files): TestResponse
    {
        return $this->actingAs($this->pm)->post('/projects/CRM/imports', $this->payload($files))->assertSessionHasNoErrors();
    }

    public function test_free_markdown_files_are_kept_word_for_word_with_versions_and_undo()
    {
        $text = "# Hướng dẫn đăng nhập\n\n| Bước | Việc |\n|---|---|\n| 1 | Mở trang |\n\n```bash\n# chú thích\n```\n";
        $this->import([self::GUIDE => $text, 'docs/test-plans/test_plan_release_1.0.md' => "Kế hoạch\n\n## Phạm vi\n"]);

        $guide = ProjectDocument::where('path', self::GUIDE)->sole();
        $this->assertSame(['Hướng dẫn đăng nhập', $text, 'LOGIN', 1], [$guide->title, $guide->content, $guide->module?->prefix, $guide->version]);
        $plan = ProjectDocument::where('path', 'docs/test-plans/test_plan_release_1.0.md')->sole();
        $this->assertSame(['Phạm vi', null], [$plan->title, $plan->module_id]);
        $this->assertSame('documents', IngestBatch::query()->latest('id')->value('kind'));

        $this->assertSame(['unchanged' => 1], array_filter($this->preview([self::GUIDE => str_replace("\n", "\r\n", $text)])[0]['stats']));
        $this->import([self::GUIDE => $text."\nThêm một dòng.\n"]);
        $this->assertSame(2, $guide->refresh()->version);

        $batch = IngestBatch::query()->latest('id')->first();
        $this->post("/projects/CRM/imports/{$batch->code}/revert")->assertRedirect();
        $this->assertSame($text, $guide->refresh()->content);
    }

    /** L-82: macOS ghi tên file tiếng Việt kiểu tách dấu, Windows ghi kiểu liền */
    public function test_vietnamese_file_name_from_a_mac_is_the_same_document()
    {
        $path = 'docs/user-guides/login/hướng_dẫn.md';
        $this->import([(string) Normalizer::normalize($path, Normalizer::FORM_D) => '# Hướng dẫn']);
        $this->assertSame((string) Normalizer::normalize($path), ProjectDocument::sole()->path);
        $this->assertSame('unchanged', $this->preview([(string) Normalizer::normalize($path) => '# Hướng dẫn'])[0]['rows'][0]['result']);
    }

    public function test_which_files_are_documents()
    {
        $requirements = "# Đặc tả\n\n| REQ ID | Tên yêu cầu | Mô tả | Acceptance Criteria | Trạng thái |\n|---|---|---|---|---|\n| REQ-LOGIN-01 | Mở trang | — | — | 🟢 |";
        $files = collect($this->preview([
            'docs/requirements/login/web/requirements_login_web.md' => $requirements,
            'docs/traceability/login/traceability_matrix_login.md' => $requirements,       // nhánh tài liệu: không đọc bảng
            'docs/requirements/_discovery/modules/module_01.md' => $requirements,
            'docs/testcases/login/web/review/review_1.md' => $requirements,
            'docs/executions/login/web/analysis_1.md' => '# Phân tích lỗi',
            'docs/user-guides/README.md' => '# Danh mục',
            'docs/testcases/login/web/test_cases_login_web.md' => '# Chưa có test case nào',
            'docs/user-guides/_book-api/auth/user_guide_auth.md' => '# Hệ thống khác',
        ]))->mapWithKeys(fn ($f) => [basename($f['path']) => [$f['status'], $f['rows'][0]['type'] ?? null]]);

        $this->assertSame([
            'requirements_login_web.md' => ['ready', 'requirement'],
            'traceability_matrix_login.md' => ['ready', 'document'],
            'module_01.md' => ['ready', 'document'],
            'review_1.md' => ['ready', 'document'],
            'analysis_1.md' => ['ready', 'document'],
            'README.md' => ['ignored', null],
            'test_cases_login_web.md' => ['ready', 'document'],
            'user_guide_auth.md' => ['ignored', null],
        ], collect(['requirements_login_web.md', 'traceability_matrix_login.md', 'module_01.md', 'review_1.md', 'analysis_1.md', 'README.md', 'test_cases_login_web.md', 'user_guide_auth.md'])->mapWithKeys(fn ($n) => [$n => $files[$n]])->all());
    }

    public function test_secrets_and_oversized_files_are_blocked()
    {
        config(['ingest.max_document_kb' => 1]);
        $this->assertSame('blocked', $this->preview(['docs/../../a.md' => '# A'])[0]['rows'][0]['result']);
        [$secret, $big] = $this->preview(['docs/user-guides/a.md' => "# A\n\nKhoá: AKIAABCDEFGHIJKLMNOP", 'docs/user-guides/b.md' => '# B '.str_repeat('x', 1100)]);
        $this->assertSame(['blocked', false], [$secret['rows'][0]['result'], $secret['rows'][0]['suspect']]);
        $this->assertSame('blocked', $big['rows'][0]['result']);
    }

    public function test_write_edit_download_and_delete_on_the_web()
    {
        $this->actingAs($this->pm)->post(self::URL, ['title' => '', 'content' => 'x'])->assertSessionHasErrors('title');
        $this->post(self::URL, ['title' => 'Quy ước đặt tên', 'module' => 'LOGIN', 'content' => 'Nội dung.'])->assertRedirect(self::URL.'?open='.urlencode('docs/documents/login/quy_uoc_dat_ten.md'));
        $this->post(self::URL, ['title' => 'Quy ước đặt tên', 'module' => null, 'content' => ''])->assertSessionHasNoErrors();
        $this->post(self::URL, ['title' => 'Quy ước đặt tên', 'module' => null, 'content' => ''])->assertSessionHasNoErrors();
        $this->assertSame(['docs/documents/login/quy_uoc_dat_ten.md', 'docs/documents/quy_uoc_dat_ten.md', 'docs/documents/quy_uoc_dat_ten_2.md'], ProjectDocument::orderBy('id')->pluck('path')->all());

        $doc = ProjectDocument::oldest('id')->first();
        $this->assertSame("# Quy ước đặt tên\n\nNội dung.\n", $doc->content);
        $this->patch(self::URL."/{$doc->id}", ['content' => "# Quy ước mới\n\nmật khẩu: Kh0ng7Ro99"])->assertSessionHasErrors(['form', 'suspect']);
        $this->patch(self::URL."/{$doc->id}", ['content' => "# Quy ước mới\n\nmật khẩu: Kh0ng7Ro99", 'accept_suspects' => true])->assertSessionHasNoErrors();
        $this->assertSame(['Quy ước mới', 2], [$doc->refresh()->title, $doc->version]);
        $this->assertSame($doc->content, $this->get(self::URL."/{$doc->id}/download")->assertOk()->assertDownload('quy_uoc_dat_ten.md')->streamedContent());
        $this->getJson("/projects/CRM/versions/project_document/{$doc->id}")->assertOk()->assertJsonCount(2, 'data');
        $this->getJson("/projects/CRM/history/project_document/{$doc->id}")->assertOk();

        // sửa trên web thì đẩy file cũ không đè mất
        $this->assertSame('blocked', $this->preview([$doc->path => '# Bản ở máy'])[0]['rows'][0]['result']);

        $this->delete(self::URL."/{$doc->id}")->assertRedirect(self::URL);
        $this->get('/projects/CRM/trash')->assertOk()->assertInertia(fn ($p) => $p->where('items.0.type', 'project_document')->where('items.0.key', $doc->path));
        $this->post("/projects/CRM/trash/project_document/{$doc->id}/restore")->assertRedirect();
        $this->assertFalse($doc->refresh()->trashed());

        $doc->moveToTrash($this->pm);
        $this->travel(31)->days();
        $this->artisan('trash:purge')->assertSuccessful();
        $doc = ProjectDocument::withTrashed()->find($doc->id);
        $this->assertSame([null, 'docs/documents/login/quy_uoc_dat_ten.md', 0], [$doc->content, $doc->path, $doc->versions()->count()]);
    }

    public function test_screen_filters_search_and_permissions()
    {
        $this->import([self::GUIDE => "# Hướng dẫn đăng nhập\n\nBấm nút Vào hệ thống.", 'docs/test-plans/plan.md' => '# Kế hoạch 100%']);
        $total = fn (string $query) => $this->actingAs($this->pm)->get(self::URL.$query)->assertOk()->viewData('page')['props']['items']['total'];
        $this->assertSame([2, 1, 1, 1, 1, 0], [$total(''), $total('?module=LOGIN'), $total('?module=-'), $total('?q=huong dan'), $total('?q=nút Vào'), $total('?q=0%25x')]);
        $this->get(self::URL.'?open='.urlencode(self::GUIDE))->assertInertia(fn ($p) => $p->component('projects/documents')->where('item.title', 'Hướng dẫn đăng nhập')->where('tree.0.count', 1)->where('tree.1.count', 1));
        $this->assertStringContainsString(urlencode('user_guide_login.md'), $this->getJson('/search?q=huong dan')->json('data.document.items.0.url'));

        $dev = $this->member($this->project, ['developer']);
        $id = ProjectDocument::query()->value('id');
        $this->actingAs($dev)->get(self::URL)->assertOk();
        $this->actingAs($dev)->post(self::URL, ['title' => 'x'])->assertForbidden();
        $this->actingAs($dev)->patch(self::URL."/{$id}", ['content' => 'x'])->assertForbidden();
        $this->actingAs($dev)->delete(self::URL."/{$id}")->assertForbidden();

        $other = $this->project('ERP');
        $this->actingAs($this->admin())->get("/projects/ERP/requirements/documents/{$id}/download")->assertNotFound();
        $this->assertSame(0, $other->documents()->count());
    }
}
