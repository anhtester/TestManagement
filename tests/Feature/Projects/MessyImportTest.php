<?php

namespace Tests\Feature\Projects;

use App\Ingest\ImportFiles;
use App\Ingest\MarkdownTables;
use App\Ingest\TableDocument;
use App\Models\Project;
use App\Models\TestCase as TestCaseModel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** File viết lệch chuẩn của repo skills, do AI hay người tự viết: rõ nghĩa thì đọc đúng, không rõ thì nói cách sửa, không bao giờ mất mà không báo. */
class MessyImportTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private const HEAD = '| TC ID | REQ ID | Module | Risk Level | Test Scenario | Pre-Condition | Test Steps | Test Data | Expected Result | Priority | Tags |';

    private const LINE = '|---|---|---|---|---|---|---|---|---|---|---|';

    private const ROW = '| CRM_LOGIN_TC_001 | REQ-LOGIN-01 | LOGIN | High | Mở trang | - | 1. Mở<br>2. Bấm | - | Thấy form | High | @Smoke |';

    private static function file(string $row = self::ROW, string $head = self::HEAD, string $title = '# Test Cases - LOGIN · Web'): string
    {
        return implode("\n", [$title, '', $head, self::LINE, $row, '']);
    }

    private static function read(string $markdown, string $path = 'tc.md'): TableDocument
    {
        return ImportFiles::read([['path' => $path, 'content' => $markdown]])[0];
    }

    /** @return array<string, array{0: string}> */
    public static function sameMeaning(): array
    {
        $plain = self::file();

        return [
            'không có | ở hai đầu' => [(string) preg_replace('/^\| | \|$|^\||\|$/m', '', $plain)],
            'dòng gạch thiếu | cuối' => [str_replace(self::LINE, rtrim(self::LINE, '|'), $plain)],
            'BOM và xuống dòng của Windows' => ["\u{FEFF}".str_replace("\n", "\r\n", $plain)],
            'cả file nằm trong ```markdown' => ["```markdown\n{$plain}```\n"],
            'tên cột đậm, có icon' => [str_replace(['TC ID', '| Priority'], ['**🆔 TC ID**', '| Priority ⚡'], $plain)],
            'TC-ID, Test_Steps' => [str_replace(['TC ID', 'Test Steps'], ['TC-ID', 'Test_Steps'], $plain)],
            'tên cột song ngữ' => [str_replace(['Test Steps', 'Expected Result'], ['Test Steps (Các bước)', 'Kết quả mong đợi / Expected Result'], $plain)],
            'mã chữ thường' => [str_replace('CRM_LOGIN_TC_001', 'crm_login_tc_001', $plain)],
            'mã gạch ngang' => [str_replace('CRM_LOGIN_TC_001', 'CRM-LOGIN-TC-001', $plain)],
            'mã là link' => [str_replace('CRM_LOGIN_TC_001', '[CRM_LOGIN_TC_001](../a.md)', $plain)],
            'mã kèm icon' => [str_replace('CRM_LOGIN_TC_001', '✅ CRM_LOGIN_TC_001', $plain)],
            'thừa ô trống cuối dòng' => [str_replace('@Smoke |', '@Smoke | |', $plain)],
            'ô bị xuống dòng thật' => [str_replace('1. Mở<br>2. Bấm', "1. Mở\n2. Bấm", $plain)],
            'ô bị xuống dòng, có dòng trống' => [str_replace('1. Mở<br>2. Bấm', "1. Mở\n\n2. Bấm", $plain)],
            'dòng tổng ở cuối' => [$plain.'| **Tổng** | 1 TC | | | | | | | | | |'],
            'độ ưu tiên kèm icon, chú thích' => [str_replace('form | High', 'form | 🔴 High (P1)', $plain)],
            'tag quên @' => [str_replace('@Smoke', 'Smoke', $plain)],
            'tag viết #' => [str_replace('@Smoke', '#Smoke', $plain)],
            'REQ gạch dưới' => [str_replace('REQ-LOGIN-01', 'REQ_LOGIN_01', $plain)],
            'REQ chữ thường' => [str_replace('REQ-LOGIN-01', 'req-login-01', $plain)],
            'nền tảng trong ngoặc' => [str_replace('· Web', '(web)', $plain)],
            'nền tảng ở dòng riêng' => [str_replace(' · Web', "\n\n- **Nền tảng:** Web", $plain)],
            'nền tảng ở bảng Platform' => [str_replace(' · Web', "\n\n| Platform | Web |\n|---|---|", $plain)],
        ];
    }

    #[DataProvider('sameMeaning')]
    public function test_odd_spelling_with_a_clear_meaning_reads_like_the_standard_file(string $markdown): void
    {
        $want = self::read(self::file())->testCases;
        $got = self::read($markdown);
        $this->assertSame([], $got->errors);
        $this->assertCount(1, $got->testCases);
        $this->assertNull($got->testCases[0]['error']);
        $this->assertSame([$want[0]['key'], $want[0]['attributes']], [$got->testCases[0]['key'], $got->testCases[0]['attributes']]);
    }

    public function test_group_rows_inside_the_table_become_the_group_of_the_rows_below(): void
    {
        $second = str_replace('_001', '_002', self::ROW);
        $cases = self::read(self::file('| **Nhóm A - Giao diện** | | | | | | | | | | |'."\n".self::ROW."\n| Nhóm B - Lỗi |\n".$second))->testCases;
        $this->assertSame([['A', 'Giao diện'], ['B', 'Lỗi']], array_map(fn ($c) => [$c['attributes']['group_code'], $c['attributes']['group_name']], $cases));
    }

    public function test_unclear_rows_are_blocked_and_say_how_to_fix_them(): void
    {
        $error = fn (string $row) => (string) self::read(self::file($row))->testCases[0]['error'];
        $this->assertStringContainsString('mã dự án', $error(str_replace('CRM_LOGIN_TC_001', 'TC_001', self::ROW)));
        $this->assertStringContainsString('có 10, cần 11', $error(str_replace(' | @Smoke', '', self::ROW)));
        $this->assertStringContainsString('\\|', $error(str_replace('Bấm', 'Gõ a | b', self::ROW)));

        // tên khối mẫu trong tài liệu không phải dữ liệu; nền tảng ghi hai loại thì phải hỏi
        $this->assertSame([], self::read("Mẫu:\n\n```\n".self::file()."```\n\nHết.")->testCases);
        $this->assertNull(self::read(self::file(title: "# TC\n\nPlatform: Web, Mobile"))->platform);
        $this->assertNull(self::read(self::file(title: '# Test Cases - API Key'))->platform);
    }

    public function test_change_dates_and_notes_without_codes(): void
    {
        $file = self::read(self::file()."\n| Ngày | Nguồn | Loại | Tóm tắt |\n|---|---|---|---|\n| 30/12/2026 | a | New | b |\n| 2026-12-30 | b | New | c |\n| 1.2.2026 | c | New | d |\n\n| # | Câu hỏi | Giả định |\n|---|---|---|\n| 1 | Khoá không? | Có |\n\n| Mã | Câu hỏi | Giả định |\n|---|---|---|\n| A1 | Khoá không? | Có |\n| AMB_01 | Sai mã | Có |");
        $this->assertSame(['2026-12-30', '2026-12-30', '2026-02-01'], array_map(fn ($c) => $c['attributes']['changed_on'], $file->changes));
        // mã riêng của người viết thì nhắc, mã AMB viết sai thì vẫn báo lỗi dòng đó
        $this->assertSame([[], 2, 1], [$file->errors, count($file->notices), count($file->notes)]);
        $this->assertNotNull($file->notes[0]['error']);
    }

    /** @param  list<list<mixed>>  $rows */
    private function excel(array $rows): TableDocument
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'tm-');
        $writer = new Writer;
        $writer->openToFile($path);
        array_walk($rows, fn (array $row) => $writer->addRow(Row::fromValues($row)));
        $writer->close();
        $content = base64_encode((string) file_get_contents($path));
        unlink($path);

        return ImportFiles::read([['path' => 'tc_web.xlsx', 'content' => $content]])[0];
    }

    public function test_excel_files_made_by_hand(): void
    {
        $file = $this->excel([
            ['BẢNG TEST CASE'], ['Người viết', 'Nhung'],
            ['STT', 'TC ID', '', 'Test Scenario', 'Test Steps', 'Expected Result', 'Priority'],
            ['Nhóm A - Giao diện'],
            // ô TC ID gộp nhiều dòng, mỗi bước một dòng
            [1, 'CRM_LOGIN_TC_001', '', 'Mở trang', '1. Mở', 'Thấy form', 'High'],
            ['', '', '', '', '2. Bấm', 'Vào trang chủ', ''],
            [2, 'CRM_LOGIN_TC_002', 'ghi riêng', 'Đăng xuất', '1. Bấm', 'Ra ngoài', 'Low'],
        ]);
        $this->assertSame([[], 2], [$file->errors, count($file->testCases)]);
        [$first, $second] = $file->testCases;
        $this->assertSame([null, null], [$first['error'], $second['error']]);
        $this->assertSame(['1. Mở<br>2. Bấm', 'Thấy form<br>Vào trang chủ', 'high'], [$first['attributes']['steps'], $first['attributes']['expected_result'], $first['attributes']['priority']]);
        // cột không tên có chữ thì giữ, STT thì bỏ
        $this->assertSame([null, ['Cột 3' => 'ghi riêng']], [$first['attributes']['extra'], $second['attributes']['extra']]);
    }

    /** @return array{0: Project, 1: User} */
    private function setUpProject(): array
    {
        $project = $this->project();

        return [$project, $this->member($project, ['project_manager'])];
    }

    public function test_a_file_without_a_readable_table_is_not_stored_as_a_document_from_the_test_case_page(): void
    {
        [, $pm] = $this->setUpProject();
        $files = [['path' => 'tc.md', 'content' => "## CRM_LOGIN_TC_001\n\n- Bước 1: mở"]];
        $file = $this->actingAs($pm)->postJson('/projects/CRM/imports/preview', ['files' => $files, 'stay' => true])->assertOk()->json('files.0');
        $this->assertSame('ignored', $file['status']);
        $this->assertStringContainsString('Test Scenario', $file['message']);

        // trang Nhập dữ liệu vẫn cất vào Tài liệu, nhưng nói rõ là không có test case nào
        $file = $this->postJson('/projects/CRM/imports/preview', ['files' => $files])->assertOk()->json('files.0');
        $this->assertSame(['document', 1], [$file['rows'][0]['type'], count($file['notices'])]);
    }

    public function test_imported_twice_nothing_changes_and_pull_writes_the_file_back_intact(): void
    {
        [$project, $pm] = $this->setUpProject();
        $markdown = (string) preg_replace('/^\| | \|$|^\||\|$/m', '', self::file())."\nGhi chú cuối file\n";
        $broken = str_replace('1. Mở<br>2. Bấm', "1. Mở\n2. Bấm", self::file())."\nGhi chú cuối file\n";

        foreach ([$markdown, $broken] as $content) {
            $files = [['path' => 'docs/testcases/login/web/test_cases_login_web.md', 'content' => $content]];
            $this->actingAs($pm)->post('/projects/CRM/imports', ['files' => $files])->assertSessionHasNoErrors();
            $this->assertSame(1, $this->postJson('/projects/CRM/imports/preview', ['files' => $files])->json('files.0.stats.unchanged'));
        }

        $this->assertSame(1, TestCaseModel::where('project_id', $project->id)->sole()->version);
        // ghi lại file: ô đã gộp nằm gọn trong một dòng, phần khác giữ nguyên
        $fixed = MarkdownTables::repair($broken, compact: true);
        $this->assertSame(self::file()."\nGhi chú cuối file\n", $fixed);
        $this->assertSame($fixed, MarkdownTables::repair($fixed));
    }
}
