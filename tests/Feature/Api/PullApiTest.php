<?php

namespace Tests\Feature\Api;

use App\Ingest\JsonDocument;
use App\Ingest\TableDocument;
use App\Models\Project;
use App\Models\TestCase as TestCaseModel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** tm sync pull: bản sửa trên web về đúng dòng của file Markdown ở máy tester, có phát hiện xung đột. */
class PullApiTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private const PATH = 'docs/testcases/login/web/parts/part_01_web_dang_nhap.md';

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

        return $this->json($method, '/api/v1/'.$path, $data, ['Authorization' => "Bearer {$this->token}"]);
    }

    private function row(int $n, string $scenario, string $steps = '1. Mở trang'): string
    {
        return sprintf('| `CRM_LOGIN_TC_%03d` | REQ-LOGIN-01 | LOGIN | High | %s | — | %s | — | Vào trang chủ | High | No | — | @Smoke |', $n, $scenario, $steps);
    }

    /** @param  list<string>  $rows */
    private function file(array $rows): string
    {
        return implode("\n", [
            '# Test Cases — `LOGIN` · Web', '', '> Ghi chú của người viết, phải giữ nguyên.', '', '## Nhóm A — Giao diện', '',
            '| '.implode(' | ', TableDocument::TEST_CASE_COLUMNS).' |', '|'.str_repeat('---|', 13), ...$rows, '', '## Ghi chú cuối', '', 'Đoạn văn cuối file.', '',
        ]);
    }

    private function push(string $content): TestResponse
    {
        return $this->api('POST', 'projects/CRM/files', ['files' => [['path' => self::PATH, 'content' => $content]]])->assertOk();
    }

    /** @return array<string, array<string, mixed>> */
    private function plan(string $content, bool $theirs = false): array
    {
        $data = $this->api('POST', 'projects/CRM/pull', ['files' => [['path' => self::PATH, 'content' => $content]], 'theirs' => $theirs])->assertOk()->json('data');

        return ['content' => $data['files'][0]['content'] ?? $content, 'items' => collect($data['items'])->keyBy('key')->all()];
    }

    public function test_web_edits_come_back_into_the_right_rows_and_conflicts_are_left_alone()
    {
        $original = $this->file([$this->row(1, 'Mở trang'), $this->row(2, 'Đăng nhập đúng'), $this->row(3, 'Đăng nhập sai')]);
        $this->push($original);
        $this->assertSame([], $this->api('GET', 'projects/CRM/pull')->assertOk()->json('data'));

        // trên web: sửa 1 và 2, tạo 4, xoá 3
        $web = fn (string $tc, string $scenario) => $this->actingAs($this->qa)->patch("/projects/CRM/test-cases/{$tc}", [
            'platform' => 'web', 'scenario' => $scenario, 'req_ids' => ['REQ-LOGIN-01'], 'risk_level' => 'high', 'steps' => '1. Mở trang',
            'expected_result' => 'Vào trang chủ', 'priority' => 'high', 'automation' => 'no', 'tags' => ['@Smoke'],
        ])->assertSessionHasNoErrors();
        $web('CRM_LOGIN_TC_001', 'Mở trang đăng nhập');
        $web('CRM_LOGIN_TC_002', 'Đăng nhập đúng bằng email');
        $this->actingAs($this->qa)->post('/projects/CRM/test-cases', ['module' => 'LOGIN', 'platform' => 'web', 'scenario' => 'Quên mật khẩu', 'priority' => 'medium'])->assertSessionHasNoErrors();
        $this->actingAs($this->qa)->delete('/projects/CRM/test-cases/CRM_LOGIN_TC_003')->assertSessionHasNoErrors();

        $pending = collect($this->api('GET', 'projects/CRM/pull')->json('data'))->keyBy('key');
        $this->assertSame(['CRM_LOGIN_TC_001', 'CRM_LOGIN_TC_002', 'CRM_LOGIN_TC_003', 'CRM_LOGIN_TC_004'], $pending->keys()->sort()->values()->all());
        $this->assertSame([self::PATH, true, true], [$pending['CRM_LOGIN_TC_004']['file'], $pending['CRM_LOGIN_TC_004']['created'], $pending['CRM_LOGIN_TC_003']['deleted']]);

        // ở máy tester: dòng 2 cũng đã sửa khác đi → xung đột, không đụng
        $local = str_replace($this->row(2, 'Đăng nhập đúng'), $this->row(2, 'Đăng nhập đúng bằng SĐT'), $original);
        ['content' => $content, 'items' => $items] = $this->plan($local);

        $this->assertSame(['updated', 'conflict', 'removed', 'added'], array_map(fn ($k) => $items[sprintf('CRM_LOGIN_TC_%03d', $k)]['result'], [1, 2, 3, 4]));
        $this->assertStringContainsString('| `CRM_LOGIN_TC_001` | REQ-LOGIN-01 | LOGIN | High | Mở trang đăng nhập | — | 1. Mở trang |', $content); // chỉ ô đổi được thay, `mã` giữ nguyên
        $this->assertStringContainsString($this->row(2, 'Đăng nhập đúng bằng SĐT'), $content);
        $this->assertStringNotContainsString('CRM_LOGIN_TC_003', $content);
        $this->assertMatchesRegularExpression('/TC_002.*\n\| CRM_LOGIN_TC_004 \|[^\n]*Quên mật khẩu/u', $content); // thêm ngay sau dòng cuối của bảng
        $this->assertStringContainsString('> Ghi chú của người viết, phải giữ nguyên.', $content);
        $this->assertStringEndsWith("Đoạn văn cuối file.\n", $content);

        // đã ghi file: đánh dấu, lần kéo sau chỉ còn mục xung đột
        $done = collect($items)->where('result', '!=', 'conflict')->map(fn ($i) => ['type' => $i['type'], 'key' => $i['key'], 'version' => $i['version']])->values()->all();
        $this->api('POST', 'projects/CRM/pull/ack', ['items' => $done])->assertOk()->assertJsonPath('data.marked', 3);
        $this->assertSame(['CRM_LOGIN_TC_002'], collect($this->api('GET', 'projects/CRM/pull')->json('data'))->pluck('key')->all());

        // đẩy file vừa kéo: không còn báo xung đột với bản web đã kéo; dòng 2 vẫn là xung đột thật
        $rows = collect($this->push($content)->json('data.0.blocked'))->pluck('key')->all();
        $this->assertSame(['CRM_LOGIN_TC_002'], $rows);
        $this->assertSame(0, TestCaseModel::query()->where('tc_id', 'CRM_LOGIN_TC_003')->count()); // không sống lại

        // sửa tiếp ở máy rồi đẩy: ghi thẳng, bản web đã về file nên không còn là xung đột
        $this->push(str_replace('Mở trang đăng nhập', 'Mở trang đăng nhập lần đầu', $content));
        $this->assertSame('Mở trang đăng nhập lần đầu', TestCaseModel::query()->where('tc_id', 'CRM_LOGIN_TC_001')->value('scenario'));

        // --theirs: lấy bản web cho cả dòng xung đột
        ['content' => $theirs, 'items' => $items] = $this->plan($content, theirs: true);
        $this->assertSame('updated', $items['CRM_LOGIN_TC_002']['result']);
        $this->assertStringContainsString('Đăng nhập đúng bằng email', $theirs);
    }

    /** L-43 */
    public function test_a_web_edit_brought_back_by_an_undo_still_waits_to_be_pulled()
    {
        $this->push($this->file([$this->row(1, 'Mở trang')]));
        $case = TestCaseModel::query()->sole();
        $case->applyVersioned(['scenario' => 'Sửa trên web'], 'web');
        $case->applyVersioned(['scenario' => 'Từ file'], 'api');
        $case->applyVersioned(['scenario' => 'Sửa trên web'], 'revert');
        $this->assertTrue($case->refresh()->hasUnpulledWebEdit());

        $row = $this->push($this->file([$this->row(1, 'Từ máy tester')]))->json('data.0.blocked.0') ?? [];
        $this->assertSame('Sửa trên web', $case->refresh()->scenario);
        $this->assertNotSame('', (string) ($row['message'] ?? ''));
    }

    public function test_files_with_renamed_and_extra_columns_are_pushed_and_pulled()
    {
        $file = implode("\n", [
            '# Test Cases — `LOGIN` · Web', '',
            '| Test Case ID | Test Title | Steps | Expected Result | Priority | Persona |', '|---|---|---|---|---|---|',
            '| CRM_LOGIN_TC_001 | Mở trang | 1. Mở trang | Thấy biểu mẫu | High | Khách mới |', '',
        ]);
        $result = $this->push($file)->json('data.0');
        $this->assertSame(['applied', []], [$result['status'], $result['errors']]);
        $this->assertStringContainsString('Persona', implode(' ', $result['warnings']));
        $this->assertSame(['Persona' => 'Khách mới'], $this->api('GET', 'projects/CRM/test-cases/CRM_LOGIN_TC_001')->json('data.extra'));

        // sửa trên web, tạo thêm một mục: về đúng cột có tên khác, cột riêng của file giữ nguyên
        $this->actingAs($this->qa)->patch('/projects/CRM/test-cases/CRM_LOGIN_TC_001', ['platform' => 'web', 'scenario' => 'Mở trang đăng nhập', 'steps' => '1. Mở trang', 'expected_result' => 'Thấy biểu mẫu', 'priority' => 'low'])->assertSessionHasNoErrors();
        $this->actingAs($this->qa)->post('/projects/CRM/test-cases', ['module' => 'LOGIN', 'platform' => 'web', 'scenario' => 'Quên mật khẩu', 'priority' => 'medium'])->assertSessionHasNoErrors();
        $content = $this->plan($file)['content'];
        $this->assertStringContainsString('| CRM_LOGIN_TC_001 | Mở trang đăng nhập | 1. Mở trang | Thấy biểu mẫu | Low | Khách mới |', $content);
        $this->assertMatchesRegularExpression('/\| CRM_LOGIN_TC_002 \| Quên mật khẩu \|/u', $content);
    }

    public function test_pull_into_a_file_with_broken_cells_keeps_the_table_whole()
    {
        // ô Test Steps bị xuống dòng thật: bộ nhập hiểu được thì ghi lại cũng phải ra một dòng, không để sót nửa dòng cũ
        $file = $this->file([$this->row(1, 'Mở trang', "1. Mở\n2. Bấm"), $this->row(2, 'Đăng xuất')]);
        $this->assertSame(['applied', []], [$this->push($file)->json('data.0.status'), $this->push($file)->json('data.0.errors')]);
        $this->actingAs($this->qa)->patch('/projects/CRM/test-cases/CRM_LOGIN_TC_001', ['platform' => 'web', 'scenario' => 'Mở trang mới', 'steps' => '1. Mở<br>2. Bấm', 'expected_result' => 'Vào trang chủ', 'priority' => 'high', 'tags' => ['@Smoke'], 'req_ids' => ['REQ-LOGIN-01'], 'risk_level' => 'high', 'automation' => 'no'])->assertSessionHasNoErrors();

        $content = $this->plan($file)['content'];
        $this->assertStringContainsString('| Mở trang mới |', $content);
        $this->assertStringContainsString('| 1. Mở<br>2. Bấm |', $content);
        $this->assertSame(1, substr_count($content, '2. Bấm'));
        $this->assertStringContainsString('Đoạn văn cuối file.', $content);
        // file không có gì cần đổi thì trả y nguyên, không tự sửa cách viết
        $this->assertStringContainsString($this->row(2, 'Đăng xuất'), $content);
    }

    public function test_extra_fields_through_a_json_batch()
    {
        $send = fn (array $extra) => $this->api('POST', 'projects/CRM/batches', ['test_cases' => [['tc_id' => 'CRM_LOGIN_TC_001', 'platform' => 'web', 'scenario' => 'Mở trang', 'extra' => $extra]]]);
        $this->assertSame('created', $send(['Persona' => 'Khách mới'])->assertOk()->json('data.results.0.result'));
        $this->assertSame('blocked', $send(['Persona' => 'AKIAABCDEFGHIJKLMNOP'])->json('data.results.0.result'));
        $this->assertSame(['Persona' => 'Khách mới'], TestCaseModel::query()->sole()->extra);
    }

    public function test_new_item_without_any_table_creates_one_and_paths_are_checked()
    {
        $this->actingAs($this->qa)->post('/projects/CRM/test-cases', ['module' => 'LOGIN', 'platform' => 'web', 'scenario' => 'Mở trang'])->assertSessionHasNoErrors();
        [$item] = $this->api('GET', 'projects/CRM/pull')->json('data');
        $this->assertSame('docs/testcases/login/web/test_cases_login_web.md', $item['file']);

        $data = $this->api('POST', 'projects/CRM/pull', ['files' => [['path' => $item['file'], 'content' => null]]])->assertOk()->json('data');
        $this->assertStringContainsString('| CRM_LOGIN_TC_001 |', $data['files'][0]['content']);
        $this->assertStringStartsWith('# Test Cases', $data['files'][0]['content']);

        // file tạo ra nhập lại được, không đổi gì
        $this->api('POST', 'projects/CRM/pull/ack', ['items' => [['type' => 'test_case', 'key' => 'CRM_LOGIN_TC_001', 'version' => 1]]])->assertOk();
        $this->assertSame('unchanged', $this->api('POST', 'projects/CRM/files', ['files' => [['path' => $item['file'], 'content' => $data['files'][0]['content']]]])->json('data.0.status'));

        foreach (['../.env', 'docs/../../x.md', 'src/a.md', 'docs\\a.md'] as $bad) {
            $this->api('POST', 'projects/CRM/pull', ['files' => [['path' => $bad, 'content' => '']]])->assertStatus(422);
        }
    }

    public function test_changing_the_group_on_the_web_moves_the_row_and_the_next_push_keeps_it()
    {
        $file = $this->file([$this->row(1, 'Mở trang'), $this->row(2, 'Đăng nhập đúng')]);
        $this->push($file);
        $edit = fn (array $data) => $this->actingAs($this->qa)->patch('/projects/CRM/test-cases/CRM_LOGIN_TC_001', ['platform' => 'web', 'scenario' => 'Mở trang', 'req_ids' => ['REQ-LOGIN-01'], 'risk_level' => 'high', 'steps' => '1. Mở trang',
            'expected_result' => 'Vào trang chủ', 'priority' => 'high', 'automation' => 'no', 'tags' => ['@Smoke'], 'group_code' => 'A', 'group_name' => 'Giao diện', ...$data])->assertSessionHasNoErrors();
        $edit(['group_code' => 'B', 'group_name' => 'Bảo mật', 'round' => 'V2']);

        $plan = $this->plan($file);
        $this->assertSame('updated', $plan['items']['CRM_LOGIN_TC_001']['result']);
        $this->assertStringContainsString("## Vòng 2\n\n### Nhóm B - Bảo mật\n", $plan['content']);
        $this->assertSame(1, substr_count($plan['content'], 'CRM_LOGIN_TC_001'));
        $this->api('POST', 'projects/CRM/pull/ack', ['items' => [array_intersect_key($plan['items']['CRM_LOGIN_TC_001'], ['type' => 1, 'key' => 1, 'version' => 1])]])->assertOk();
        $this->push($plan['content']);
        $case = TestCaseModel::query()->where('tc_id', 'CRM_LOGIN_TC_001')->sole();
        $this->assertSame(['B', 'Bảo mật', 'V2'], [$case->group_code, $case->group_name, $case->round]);
    }

    public function test_bold_and_escaped_pipes_typed_on_the_web_reach_the_file()
    {
        $file = $this->file([$this->row(1, 'Mở trang')]);
        $this->push($file);
        $this->actingAs($this->qa)->patch('/projects/CRM/test-cases/CRM_LOGIN_TC_001', ['platform' => 'web', 'scenario' => 'Mở **trang**', 'req_ids' => ['REQ-LOGIN-01'], 'risk_level' => 'high', 'steps' => 'Gõ a\\|b', 'expected_result' => 'Vào trang chủ',
            'priority' => 'high', 'automation' => 'no', 'tags' => ['@Smoke'], 'group_code' => 'A', 'group_name' => 'Giao diện'])->assertSessionHasNoErrors();
        $content = $this->plan($file)['content'];
        $this->assertStringContainsString('| Mở **trang** |', $content);
        $this->push($content);
        $this->assertSame('Gõ a\\|b', TestCaseModel::query()->sole()->steps);
    }

    public function test_a_platform_changed_on_the_web_is_left_for_a_person_and_not_marked_as_pulled()
    {
        $file = $this->file([$this->row(1, 'Mở trang')]);
        $this->push($file);
        TestCaseModel::query()->sole()->applyVersioned(['platform' => 'mobile'], 'web', $this->qa);
        $plan = $this->plan($file);
        $this->assertSame(['conflict', $file], [$plan['items']['CRM_LOGIN_TC_001']['result'], $plan['content']]);
    }

    public function test_an_empty_required_name_never_erases_the_current_one()
    {
        $this->push($this->file([$this->row(1, 'Mở trang')]));
        $entry = (new JsonDocument(['test_cases' => [['tc_id' => 'CRM_LOGIN_TC_001', 'scenario' => '']]]))->testCases[0];
        $this->assertStringContainsString('scenario', (string) $entry['error']);
    }
}
