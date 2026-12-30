<?php

namespace Tests\Feature\Projects;

use App\Ingest\ImportFiles;
use App\Models\IngestBatch;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\TestCase as TestCaseModel;
use App\Models\User;
use App\Models\WorkItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Nhập Markdown của repo skills: theo ID, có phiên bản, chặn từng dòng, hoàn tác theo lô (docs/PLAN.md mục 2.2, 6.2). */
class ImportTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private const SUMMARY = <<<'MD'
        # Đặc tả Yêu cầu — Module Đăng nhập (`LOGIN`)

        ## 10. Phân rã Epic / Story

        | Story ID | Tên Story | REQ bao phủ | Số REQ |
        |---|---|---|---|
        | STORY-LOGIN-01 | Giao diện trang đăng nhập | REQ-LOGIN-01 → 02 · **05** | 3 |
        | STORY-LOGIN-02 | Đăng nhập thành công | REQ-LOGIN-03 | 1 |
        MD;

    /** @param  list<string>  $extra */
    private function requirements(string $title = 'Mở trang đăng nhập', array $extra = []): string
    {
        return implode("\n", [
            '# Đặc tả Yêu cầu — Module Đăng nhập (`LOGIN`) · Nền tảng **Web**', '',
            '### 3.1. Trang đăng nhập (STORY-LOGIN-01)', '',
            '| REQ ID | Tên yêu cầu | Mô tả | Acceptance Criteria | Trạng thái | Cập nhật lần cuối | Nguồn |',
            '|---|---|---|---|---|---|---|',
            "| REQ-LOGIN-01 | {$title} | Thấy biểu mẫu | Tab ghi `CRM \\| Login` | 🟢 | — | DOM |",
            '| REQ-LOGIN-02 | Ô Email | Có ô Email | Có `input#email` | 🟡 | 18-08-2026 · rà soát | DOM |',
            ...$extra,
        ]);
    }

    /** @param  list<string>  $rows */
    private function tcFile(array $rows, string $title = '# Test Cases — `LOGIN` · Web — 2 TC'): string
    {
        return implode("\n", [
            $title, '', '## Nhóm A — Giao diện (Vòng 2 · UI)', '',
            '| TC ID | REQ ID | Module | Risk Level | Test Scenario | Pre-Condition | Test Steps | Test Data | Expected Result | Priority | Automation | Auto Type | Tags |',
            '|---|---|---|---|---|---|---|---|---|---|---|---|---|',
            ...$rows,
        ]);
    }

    private function tc(string $id = 'CRM_LOGIN_TC_001', string $scenario = 'Mở trang', string $data = '—', string $tags = '@Smoke, @Login', string $priority = 'High'): string
    {
        return "| {$id} | REQ-LOGIN-01, REQ-LOGIN-02 | LOGIN | Critical | {$scenario} | — | 1. Mở trang<br>2. Nhìn | {$data} | Thấy biểu mẫu | {$priority} | Yes | UI | {$tags} |";
    }

    /** @param  array<string, string>  $files */
    private function import(User $user, array $files, bool $accept = false, string $code = 'CRM'): void
    {
        $this->actingAs($user)->post("/projects/{$code}/imports", $this->payload($files, $accept))
            ->assertSessionHasNoErrors()->assertRedirect("/projects/{$code}/imports");
    }

    /**
     * @param  array<string, string>  $files
     * @return array<string, mixed>
     */
    private function payload(array $files, bool $accept = false): array
    {
        return [
            'files' => array_map(fn ($path, $content) => ['path' => $path, 'content' => $content], array_keys($files), $files),
            'accept_suspects' => $accept,
        ];
    }

    /**
     * @param  array<string, string>  $files
     * @return list<array<string, mixed>>
     */
    private function preview(User $user, array $files, bool $accept = false): array
    {
        return $this->actingAs($user)->postJson('/projects/CRM/imports/preview', $this->payload($files, $accept))->assertOk()->json('files');
    }

    /** @return array{0: Project, 1: User} */
    private function setUpProject(): array
    {
        $project = $this->project();

        return [$project, $this->member($project, ['project_manager'])];
    }

    public function test_downloaded_templates_import_without_any_blocked_row()
    {
        [$project, $pm] = $this->setUpProject();
        $files = [];

        foreach (['requirements', 'test_cases'] as $kind) {
            $response = $this->actingAs($pm)->get("/projects/CRM/imports/templates/{$kind}")->assertOk();
            $this->assertStringContainsString("{$kind}_sample_web.md", (string) $response->headers->get('Content-Disposition'));
            $files["{$kind}_sample_web.md"] = (string) $response->getContent();
        }

        $this->assertStringContainsString('CRM_SAMPLE_TC_001', $files['test_cases_sample_web.md']);
        $reports = $this->preview($pm, $files);
        $this->assertSame([0, 0], array_map(fn ($r) => $r['stats']['blocked'], $reports));
        $this->assertSame([[], []], array_column($reports, 'errors'));

        $this->import($pm, $files);
        $this->assertSame([3, 3, 2], [$project->requirements()->count(), $project->testCases()->count(), WorkItem::count()]);
        $this->assertSame([3, 1], [$project->notes()->count(), $project->requirementChanges()->count()]);
        $this->assertSame('Module mẫu', $project->modules()->sole()->name);
        $this->assertSame(4, DB::table('requirement_test_case')->count());

        $this->get('/projects/CRM/imports/templates/khac')->assertNotFound();
        $this->actingAs(User::factory()->create())->get('/projects/CRM/imports/templates/requirements')->assertForbidden();
    }

    public function test_imports_stories_requirements_and_test_cases_and_links_them()
    {
        [$project, $pm] = $this->setUpProject();
        // cố ý đưa test case trước: hệ thống tự sắp Story → requirement → test case
        $this->import($pm, [
            'test_cases_login_web.md' => $this->tcFile([$this->tc()]),
            'requirements_login_web.md' => $this->requirements(),
            'REQUIREMENTS_LOGIN_SUMMARY.md' => self::SUMMARY,
        ]);

        $module = $project->modules()->sole();
        $this->assertSame(['LOGIN', 'Đăng nhập', 'login'], [$module->prefix, $module->name, $module->folder]);

        $story = WorkItem::query()->where('external_code', 'STORY-LOGIN-01')->sole();
        $this->assertSame('Giao diện trang đăng nhập', $story->title); // tên chuẩn ở bảng Story, không phải tiêu đề mục
        $this->assertSame([1, 2], WorkItem::query()->orderBy('number')->pluck('number')->all());

        $req = Requirement::query()->where('req_id', 'REQ-LOGIN-01')->sole();
        $this->assertSame($story->id, $req->story_id);
        $this->assertSame('Tab ghi `CRM | Login`', $req->acceptance_criteria); // \| trong bảng là dấu | thật
        $this->assertSame('18-08-2026 · rà soát', Requirement::query()->where('req_id', 'REQ-LOGIN-02')->sole()->status_note);

        $tc = TestCaseModel::query()->sole();
        $this->assertSame(['A', 'V2', 'critical', 'web'], [$tc->group_code, $tc->round, $tc->risk_level->value, $tc->platform->value]);
        $this->assertSame(['@Smoke', '@Login'], $tc->tags);
        $this->assertCount(2, $tc->requirements);
        $this->assertSame(1, $tc->versions()->count());
        $this->assertDatabaseHas('activity_log', ['log_name' => 'ingest', 'event' => 'batch_applied', 'causer_id' => $pm->id]);
    }

    public function test_reimport_updates_by_id_and_skips_unchanged_rows()
    {
        [, $pm] = $this->setUpProject();
        $this->import($pm, ['requirements_login_web.md' => $this->requirements()]);
        $this->import($pm, ['requirements_login_web.md' => $this->requirements()]);
        $this->assertSame(1, IngestBatch::query()->count()); // không đổi gì thì không để lại lô rỗng

        $this->import($pm, ['requirements_login_web.md' => $this->requirements('Tên mới')]);

        $this->assertSame(2, Requirement::query()->count());
        $req = Requirement::query()->where('req_id', 'REQ-LOGIN-01')->sole();
        $this->assertSame(['Tên mới', 2], [$req->title, $req->version]);
        $this->assertSame(['title'], $req->versions()->first()->changed_fields);
        $this->assertSame(1, Requirement::query()->where('req_id', 'REQ-LOGIN-02')->sole()->version);
        $this->assertEquals(['created' => 0, 'updated' => 1, 'unchanged' => 2, 'blocked' => 0], IngestBatch::query()->latest('id')->first()->stats); // MySQL tự sắp lại khoá JSON
    }

    public function test_preview_writes_nothing_and_matches_what_import_does()
    {
        [$project, $pm] = $this->setUpProject();
        $files = [
            'REQUIREMENTS_LOGIN_SUMMARY.md' => self::SUMMARY,
            'requirements_login_web.md' => $this->requirements(),
            'test_cases_login_web.md' => $this->tcFile([$this->tc(), str_replace('CRM_LOGIN_TC_001', 'CRM_LOGIN_TC', $this->tc())]),
            'README.md' => "# Ghi chú\n\n| A | B |\n|---|---|\n| 1 | 2 |",
        ];
        $reports = collect($this->preview($pm, $files))->keyBy('path');

        $this->assertSame([0, 0, 0, 0], [$project->modules()->count(), WorkItem::query()->count(), Requirement::query()->count(), IngestBatch::query()->count()]);
        $this->assertSame('ignored', $reports['README.md']['status']);
        $this->assertSame(['LOGIN'], $reports['REQUIREMENTS_LOGIN_SUMMARY.md']['new_modules']);
        $this->assertSame(['created' => 1, 'updated' => 0, 'unchanged' => 0, 'blocked' => 1], $reports['test_cases_login_web.md']['stats']);

        $this->import($pm, $files);
        $batch = IngestBatch::query()->where('kind', 'test_cases')->sole();
        $this->assertEquals($reports['test_cases_login_web.md']['stats'], $batch->stats);
        $this->assertSame(1, TestCaseModel::query()->count()); // dòng lỗi không làm hỏng dòng đúng
    }

    public function test_blocks_ids_of_other_systems_duplicates_and_trashed_items()
    {
        [, $pm] = $this->setUpProject();
        $this->import($pm, ['test_cases_login_web.md' => $this->tcFile([$this->tc()])]);
        TestCaseModel::query()->sole()->moveToTrash($pm);

        [$file] = $this->preview($pm, ['test_cases_login_web.md' => $this->tcFile([
            $this->tc(), $this->tc('BK_LOGIN_TC_001'), $this->tc('CRM_LOGIN_TC_005'), $this->tc('CRM_LOGIN_TC_005'), $this->tc('TC-1'),
        ])]);

        $this->assertSame(['blocked', 'blocked', 'created', 'blocked', 'blocked'], array_column($file['rows'], 'result'));
        $this->assertStringContainsString('thùng rác', $file['rows'][0]['message']);
        $this->assertStringContainsString('hệ thống khác', $file['rows'][1]['message']);
        $this->assertStringContainsString('Trùng mã', $file['rows'][3]['message']);
    }

    public function test_secrets_are_never_imported_and_suspected_passwords_need_confirmation()
    {
        [, $pm] = $this->setUpProject();
        $github = 'ghp_'.str_repeat('a1B2', 9); // giá trị giả, đúng hình thái token
        $files = ['test_cases_login_web.md' => $this->tcFile([
            $this->tc('CRM_LOGIN_TC_001', data: "Token {$github}"),
            $this->tc('CRM_LOGIN_TC_002', data: 'Password: `Kx9mLq2vRt`'),
            $this->tc('CRM_LOGIN_TC_003', data: 'Password: `SaiMatKhau_123`<br>Password: `ADMIN_PASSWORD`<br>Password: `<mật khẩu>`'),
        ])];

        [$file] = $this->preview($pm, $files);
        $this->assertSame(['blocked', 'blocked', 'created'], array_column($file['rows'], 'result'));
        $this->assertSame([false, true, false], array_column($file['rows'], 'suspect'));
        $this->assertStringNotContainsString($github, json_encode($file));
        $this->assertStringNotContainsString('Kx9mLq2vRt', json_encode($file));

        // xác nhận là dữ liệu thử: mật khẩu nghi ngờ được nhập, token thật vẫn bị chặn
        $this->import($pm, $files, accept: true);
        $this->assertSame(['CRM_LOGIN_TC_002', 'CRM_LOGIN_TC_003'], TestCaseModel::query()->orderBy('tc_id')->pluck('tc_id')->all());

        // đã xác nhận một lần: nhập lại y nguyên thì "không đổi", không bắt xác nhận lại (tm sync push chạy lại không báo chặn)
        [$again] = $this->preview($pm, $files);
        $this->assertSame(['blocked', 'unchanged', 'unchanged'], array_column($again['rows'], 'result'));

        // nhưng sửa dòng đó, chuỗi nghi ngờ vẫn phải được xác nhận lại
        [$edited] = $this->preview($pm, ['test_cases_login_web.md' => $this->tcFile([$this->tc('CRM_LOGIN_TC_002', 'Mở trang mới', data: 'Password: `Kx9mLq2vRt`')])]);
        $this->assertSame(['blocked'], array_column($edited['rows'], 'result'));
    }

    public function test_reverting_a_batch_restores_old_content_and_trashes_new_items()
    {
        [, $pm] = $this->setUpProject();
        $this->import($pm, ['requirements_login_web.md' => $this->requirements()]);
        $extra = ['| REQ-LOGIN-03 | Yêu cầu mới | x | y | 🟢 | — | DOM |'];
        $this->import($pm, ['requirements_login_web.md' => $this->requirements('Tên sai', $extra)]);
        $batch = IngestBatch::query()->latest('id')->first();

        $this->actingAs($pm)->post("/projects/CRM/imports/{$batch->code}/revert")->assertRedirect();

        $req = Requirement::query()->where('req_id', 'REQ-LOGIN-01')->sole();
        $this->assertSame(['Mở trang đăng nhập', 3], [$req->title, $req->version]); // phiên bản mới, không xoá lịch sử
        $this->assertSame('revert', $req->versions()->first()->change_source);
        $this->assertNotNull(Requirement::withTrashed()->where('req_id', 'REQ-LOGIN-03')->sole()->deleted_at);
        $this->assertSame('reverted', $batch->fresh()->status);
        $this->actingAs($pm)->post("/projects/CRM/imports/{$batch->code}/revert")->assertStatus(422);

        // sửa file rồi nhập lại: mục vào thùng rác vì hoàn tác thì sống lại, không bị kẹt
        $this->import($pm, ['requirements_login_web.md' => $this->requirements('Tên đúng', $extra)]);
        $this->assertNull(Requirement::withTrashed()->where('req_id', 'REQ-LOGIN-03')->sole()->deleted_at);
    }

    public function test_revert_keeps_items_that_were_changed_later()
    {
        [, $pm] = $this->setUpProject();
        $this->import($pm, ['requirements_login_web.md' => $this->requirements()]);
        $first = IngestBatch::query()->sole();
        $this->import($pm, ['requirements_login_web.md' => $this->requirements('Sửa sau')]);

        $this->actingAs($pm)->post("/projects/CRM/imports/{$first->code}/revert");

        $this->assertSame('Sửa sau', Requirement::query()->where('req_id', 'REQ-LOGIN-01')->sole()->title);
        $this->assertNotNull(Requirement::withTrashed()->where('req_id', 'REQ-LOGIN-02')->sole()->deleted_at);
        // Story còn requirement chưa bị hoàn tác thì giữ lại
        $this->assertNull(WorkItem::withTrashed()->where('external_code', 'STORY-LOGIN-01')->sole()->deleted_at);
        $this->assertSame(2, $first->items()->where('result', 'revert_skipped')->count());
    }

    public function test_test_cases_imported_first_are_linked_when_requirements_arrive()
    {
        [, $pm] = $this->setUpProject();
        $this->import($pm, ['test_cases_login_web.md' => $this->tcFile([$this->tc()])]);
        $this->assertCount(0, TestCaseModel::query()->sole()->requirements);

        $this->import($pm, ['requirements_login_web.md' => $this->requirements()]);
        $this->assertCount(2, TestCaseModel::query()->sole()->requirements);
    }

    public function test_a_whole_project_with_hundreds_of_files_goes_in_one_import()
    {
        [, $pm] = $this->setUpProject();
        $files = [];

        foreach (range(1, 300) as $i) {
            $id = 'CRM_LOGIN_TC_'.str_pad((string) $i, 3, '0', STR_PAD_LEFT);
            $files["docs/testcases/login/web/test_cases_login_{$i}_web.md"] = $this->tcFile([$this->tc($id)]);
        }

        $this->import($pm, $files);
        $this->assertSame(300, TestCaseModel::query()->count());

        config(['ingest.max_files' => 299]);
        $this->actingAs($pm)->postJson('/projects/CRM/imports/preview', $this->payload($files))->assertJsonValidationErrorFor('files');
    }

    public function test_the_total_size_follows_what_the_server_can_take()
    {
        $mb = fn (string $post, string $memory) => ImportFiles::capTotalKb(50 * 1024, ini_parse_quantity($post), ini_parse_quantity($memory)) / 1024;

        $this->assertSame(50, $mb('64M', '1G'));
        $this->assertSame(50, $mb('0', '-1')); // cả hai không giới hạn
        $this->assertSame(34, $mb('64M', '512M'));
        $this->assertSame(8, $mb('64M', '128M'));
        $this->assertSame(6, $mb('8M', '512M'));
        $this->assertSame(1, $mb('1M', '8M'));

        // vượt mức đang áp dụng thì báo đúng số MB đó
        [, $pm] = $this->setUpProject();
        config(['ingest.max_total_kb' => 1024]);
        $big = $this->tcFile([$this->tc()])."\n".str_repeat('a', 700 * 1024);
        $this->actingAs($pm)->postJson('/projects/CRM/imports/preview', $this->payload(['a.md' => $big, 'b.md' => $big]))
            ->assertJsonPath('errors.files.0', __('ingest.total_too_large', ['mb' => 1]));
        $this->get('/projects/CRM/imports/new')->assertInertia(fn ($p) => $p->where('project.limits.totalKb', 1024)->where('project.limits.files', 1000));
    }

    public function test_choosing_the_whole_docs_folder_only_takes_this_project()
    {
        [, $pm] = $this->setUpProject();
        $reports = collect($this->preview($pm, [
            'docs/requirements/login/web/requirements_login_web.md' => $this->requirements(),
            'docs/requirements/_book-api/user/web/requirements_user_web.md' => $this->requirements(),
        ]))->keyBy('path');

        $this->assertSame('ready', $reports['docs/requirements/login/web/requirements_login_web.md']['status']);
        $this->assertSame('ignored', $reports['docs/requirements/_book-api/user/web/requirements_user_web.md']['status']);
    }

    public function test_unknown_platform_and_missing_columns_are_reported()
    {
        [, $pm] = $this->setUpProject();
        [$file] = $this->preview($pm, ['login.md' => $this->tcFile([$this->tc()], '# Test case đăng nhập')]);
        $this->assertTrue($file['needs_platform']);
        $this->assertSame('blocked', $file['rows'][0]['result']);

        $response = $this->actingAs($pm)->postJson('/projects/CRM/imports/preview', ['files' => [
            ['path' => 'login.md', 'content' => $this->tcFile([$this->tc()], '# Test case đăng nhập'), 'platform' => 'mobile'],
        ]]);
        $this->assertSame('created', $response->json('files.0.rows.0.result'));

        [$file] = $this->preview($pm, ['test_cases_x_web.md' => "| TC ID | Test Steps | Expected Result |\n|---|---|---|\n| CRM_X_TC_001 | a | b |"]);
        $this->assertStringContainsString('Test Scenario', $file['errors'][0]);
    }

    public function test_tables_that_changed_in_the_skills_repo_still_import()
    {
        [, $pm] = $this->setUpProject();
        $this->import($pm, ['test_cases_login_web.md' => $this->tcFile([$this->tc(), $this->tc('CRM_LOGIN_TC_002')])]);
        $case = fn (string $id = 'CRM_LOGIN_TC_001') => TestCaseModel::where('tc_id', $id)->sole();

        // tên cột khác cùng nghĩa, thiếu cột phụ, thêm hai cột mới, giá trị bằng tiếng Việt và giá trị lạ
        $changed = implode("\n", [
            '# Test Cases — `LOGIN` · Web', '',
            '| Test Case ID | Test Title | Steps | Expected | Priority | Automatable | Thời lượng | Persona |',
            '|---|---|---|---|---|---|---|---|',
            '| CRM_LOGIN_TC_001 | Mở trang | 1. Mở trang<br>2. Nhìn | Thấy biểu mẫu | Thấp | No | 5 phút | — |',
            '| CRM_LOGIN_TC_002 | Mở trang | 1. Mở trang<br>2. Nhìn | Thấy biểu mẫu | Urgent | No | — | Khách mới |',
        ]);
        [$file] = $this->preview($pm, ['test_cases_login_web.md' => $changed]);
        $this->assertSame([[], 2], [$file['errors'], $file['stats']['updated']]);
        $this->assertStringContainsString('Risk Level', $file['notices'][0]);
        $this->assertStringContainsString('Thời lượng, Persona', $file['notices'][1]);
        $this->assertStringContainsString('Urgent', $file['rows'][1]['warnings'][0]);

        $this->import($pm, ['test_cases_login_web.md' => $changed]);
        $this->assertSame(['low', 'no', 'critical', ['@Smoke', '@Login'], ['Thời lượng' => '5 phút']], [$case()->priority->value, $case()->automation->value, $case()->risk_level->value, $case()->tags, $case()->extra]);
        $this->assertSame(['high', ['Persona' => 'Khách mới']], [$case('CRM_LOGIN_TC_002')->priority->value, $case('CRM_LOGIN_TC_002')->extra]); // giá trị lạ: giữ giá trị cũ
        $this->assertNotEmpty(IngestBatch::query()->latest('id')->first()->messages);

        // nhập lại y nguyên thì không đổi; file cũ không có hai cột thì không xoá mất chúng
        $this->assertSame(2, $this->preview($pm, ['test_cases_login_web.md' => $changed])[0]['stats']['unchanged']);
        $this->import($pm, ['test_cases_login_web.md' => $this->tcFile([$this->tc()])]);
        $this->assertSame(['Thời lượng' => '5 phút'], $case()->extra);

        // xuất ra có đủ cột, nhập lại không đổi gì
        foreach (['md' => 'test_cases_login_web.md', 'xlsx' => 'test_cases_crm_web.xlsx'] as $format => $name) {
            $file = $this->actingAs($pm)->get("/projects/CRM/test-cases/export?format={$format}")->assertOk()->streamedContent();
            // Markdown chia bảng theo nhóm: bảng nào có cột thêm nào thì ghi cột đó
            $format === 'md' && $this->assertSame([1, 1], [substr_count($file, '| Tags | Thời lượng |'), substr_count($file, '| Tags | Persona |')]);
            $report = $this->postJson('/projects/CRM/imports/preview', ['files' => [['path' => $name, 'content' => $format === 'md' ? $file : base64_encode($file)]]])->assertOk()->json('files.0');
            $this->assertSame([2, []], [$report['stats']['unchanged'], $report['errors']], $format);
        }
    }

    public function test_a_manual_testers_file_imports_without_errors_and_loses_nothing()
    {
        [$project, $pm] = $this->setUpProject();
        $head = '| TC ID | REQ ID | Module | Risk Level | Test Scenario | Pre-Condition | Test Steps | Test Data | Expected Result | Priority | Tags | Note |';
        $row = fn (string $n, string $ref, string $note) => "| CRM_CART_TC_{$n} | {$ref} | CART | High | Xoá sản phẩm | - | 1. Mở giỏ | - | 1. Giỏ mở | High | @Smoke @Desktop | {$note} |";
        $markdown = implode("\n", [
            '# Test Cases - CART (giỏ hàng) · Web', '', '## 1. Desktop', '', $head, '|'.str_repeat('---|', 12), $row('001', 'CL-01, CL-02', 'Chọn sản phẩm lúc chạy'), '',
            '## 2. Mobile', '', $head, '|'.str_repeat('---|', 12), $row('002', 'REQ-CART-01', '-'), '',
            '## Assumptions', '', '| Mã | Điểm chưa rõ | Giả định |', '|---|---|---|', '| - | Không có | Không có |', '',
            '## Nhật ký thay đổi', '', '| Ngày | Nguồn | TC ảnh hưởng | Loại | Tóm tắt |', '|---|---|---|---|---|', '| 30-12-2026 | Checklist | CRM_CART_TC_001 | New | Sinh lần đầu |',
        ]);
        [$file] = $this->preview($pm, ['test_cases_123.md' => $markdown]);
        $this->assertSame([0, 3, []], [$file['stats']['blocked'], $file['stats']['created'], $file['errors']]);
        // chỉ một lời nhắc cho cả file: cột Note được giữ
        $this->assertCount(1, $file['notices']);
        $this->assertStringContainsString('Note', $file['notices'][0]);

        $this->import($pm, ['test_cases_123.md' => $markdown]);
        [$first, $second] = TestCaseModel::orderBy('tc_id')->get()->all();
        $this->assertEqualsCanonicalizing(['Note' => 'Chọn sản phẩm lúc chạy', 'Mã tham chiếu' => 'CL-01, CL-02'], $first->extra);
        $this->assertSame([['REQ-CART-01'], ['Note' => '-']], [$second->req_ids, $second->extra ?? ['Note' => '-']]);
        $change = $project->requirementChanges()->sole();
        $this->assertSame(['CART', 'CRM_CART_TC_001'], [$change->module->prefix, $change->affected_test_cases]);

        // nhập lại, và xuất ra rồi nhập lại, đều không đổi gì
        $this->assertSame(3, $this->preview($pm, ['test_cases_123.md' => $markdown])[0]['stats']['unchanged']);
        $export = $this->actingAs($pm)->get('/projects/CRM/test-cases/export?format=md')->assertOk()->streamedContent();
        $this->assertSame(2, $this->preview($pm, ['test_cases_cart_web.md' => $export])[0]['stats']['unchanged']);
    }

    public function test_importing_from_the_test_case_page_stays_there_and_can_be_undone()
    {
        [, $pm] = $this->setUpProject();
        $payload = [...$this->payload(['test_cases_login_web.md' => $this->tcFile([$this->tc()])]), 'stay' => true];
        $this->actingAs($pm)->from('/projects/CRM/test-cases?module=LOGIN')->post('/projects/CRM/imports', $payload)
            ->assertRedirect('/projects/CRM/test-cases?module=LOGIN')
            ->assertInertiaFlash('toast.undo.url', '/projects/CRM/imports/'.IngestBatch::sole()->code.'/revert');
        $this->assertSame(1, TestCaseModel::count());
    }

    public function test_common_english_column_names_of_a_customised_repo_import()
    {
        [, $pm] = $this->setUpProject();

        foreach (['ID | Title | Steps | Expected', 'Test ID | Test Name | Step | Expected Outcome', 'Case ID | Name | Test Steps | Expected Result'] as $i => $head) {
            $id = 'CRM_LOGIN_TC_00'.($i + 1);
            [$file] = $this->preview($pm, ['test_cases_login_web.md' => "# Test Cases — `LOGIN` · Web\n\n| {$head} |\n|---|---|---|---|\n| {$id} | Mở trang | 1. Mở | Thấy biểu mẫu |\n"]);
            $this->assertSame([[], 1, $id], [$file['errors'], $file['stats']['created'], $file['rows'][0]['key']], $head);
        }
    }

    public function test_tables_that_look_like_data_but_are_not_recognised_are_reported()
    {
        [, $pm] = $this->setUpProject();
        $table = fn (string $headers) => "# Test Cases — `LOGIN` · Web\n\n| {$headers} |\n|".str_repeat('---|', substr_count($headers, '|') + 1)."\n| CRM_LOGIN_TC_001 |".str_repeat(' x |', substr_count($headers, '|'));
        [$file] = $this->preview($pm, ['test_cases_login_web.md' => $table('TC ID | Priority | Automation | Tags | Nội dung kiểm')]);
        $this->assertStringContainsString('Nội dung kiểm', $file['notices'][0]);

        // bảng thống kê trong tài liệu cũng có mã TC: không báo
        [$file] = $this->preview($pm, ['phan_tich.md' => $table('TC ID | Điểm | Xếp loại | Vấn đề chính | Đề xuất sửa')]);
        $this->assertSame([], $file['notices']);

        // bí mật nằm trong cột thêm vẫn bị chặn
        [$file] = $this->preview($pm, ['test_cases_login_web.md' => str_replace(['Tags |', '@Smoke, @Login |', '|---|---|---|---|---|---|---|---|---|---|---|---|---|'], ['Tags | Ghi chú |', '@Smoke, @Login | AKIAABCDEFGHIJKLMNOP |', '|'.str_repeat('---|', 14)], $this->tcFile([$this->tc()]))]);
        $this->assertSame('blocked', $file['rows'][0]['result']);
    }

    public function test_permissions_follow_the_role()
    {
        $project = $this->project();
        $dev = $this->member($project, ['developer']);
        $ba = $this->member($project, ['ba']); // nhập requirement, không nhập test case, không tạo module
        $qa = $this->member($project, ['qa']);
        $files = ['requirements_login_web.md' => $this->requirements(), 'test_cases_login_web.md' => $this->tcFile([$this->tc()])];

        $this->actingAs($dev)->get('/projects/CRM/imports/new')->assertForbidden();
        $this->actingAs($dev)->postJson('/projects/CRM/imports/preview', $this->payload($files))->assertForbidden();

        $reports = collect($this->preview($ba, $files))->keyBy('path');
        $this->assertSame('denied', $reports['test_cases_login_web.md']['status']);
        $this->assertStringContainsString('LOGIN', $reports['requirements_login_web.md']['rows'][0]['message']);

        $project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập']);
        $this->import($ba, $files);
        $this->assertSame([2, 0], [Requirement::query()->count(), TestCaseModel::query()->count()]);

        // lô của người khác: không thấy, không hoàn tác được
        $batch = IngestBatch::query()->sole();
        $this->actingAs($qa)->get("/projects/CRM/imports/{$batch->code}")->assertForbidden();
        $this->actingAs($qa)->post("/projects/CRM/imports/{$batch->code}/revert")->assertForbidden();
        $this->actingAs($ba)->get("/projects/CRM/imports/{$batch->code}")->assertOk();
        $this->project('ERP');
        $this->actingAs($this->admin())->get("/projects/ERP/imports/{$batch->code}")->assertNotFound();
    }

    public function test_rejects_files_that_are_not_markdown_text()
    {
        [, $pm] = $this->setUpProject();
        $this->actingAs($pm)->postJson('/projects/CRM/imports/preview', $this->payload(['a.exe' => 'x']))->assertJsonValidationErrors('files.0.path');
        $this->actingAs($pm)->postJson('/projects/CRM/imports/preview', $this->payload(['a.md' => "MZ\0x"]))->assertJsonValidationErrors('files');
        $this->actingAs($pm)->postJson('/projects/CRM/imports/preview', ['files' => []])->assertJsonValidationErrors('files');
    }

    public function test_deprecated_tag_marks_the_test_case_and_keeps_it()
    {
        [, $pm] = $this->setUpProject();
        $this->import($pm, ['test_cases_login_web.md' => $this->tcFile([$this->tc()])]);
        $this->import($pm, ['test_cases_login_web.md' => $this->tcFile([$this->tc(tags: '@Smoke, @Deprecated')])]);

        $tc = TestCaseModel::query()->sole();
        $this->assertTrue($tc->is_deprecated);
        $this->assertSame(2, $tc->version);
    }
}
