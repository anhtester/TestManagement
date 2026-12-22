<?php

namespace Tests\Feature\Projects;

use App\Ingest\IngestService;
use App\Ingest\JsonDocument;
use App\Ingest\Origin;
use App\Models\IngestBatch;
use App\Models\Project;
use App\Models\TestCase as TestCaseModel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;
use ZipArchive;

/** Tạo, sửa, Deprecated, xoá test case trên web (người dùng yêu cầu 22-12-2026): cùng cổng nhập, mã do server cấp. */
class TestCaseEditTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private Project $project;

    private User $qa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = $this->project();
        $this->qa = $this->member($this->project, ['qa']);
        $this->project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập', 'folder' => 'login']);
    }

    /** @param  array<string, mixed>  $data */
    private function create(array $data = []): TestResponse
    {
        return $this->actingAs($this->qa)->post('/projects/CRM/test-cases', [
            'module' => 'LOGIN', 'platform' => 'web', 'scenario' => 'Đăng nhập đúng', 'steps' => "1. Mở trang\n2. Bấm **Đăng nhập**",
            'expected_result' => 'Vào trang chủ', 'priority' => 'high', 'tags' => ['@Smoke'], 'req_ids' => ['REQ-LOGIN-01'], ...$data,
        ]);
    }

    public function test_creates_with_the_next_id_and_a_web_version()
    {
        $this->create()->assertSessionHasNoErrors()->assertRedirect('/projects/CRM/test-cases?module=LOGIN&open=CRM_LOGIN_TC_001');
        $this->create(['platform' => 'mobile', 'scenario' => 'Đăng nhập trên điện thoại'])->assertSessionHasNoErrors();

        $case = TestCaseModel::query()->where('tc_id', 'CRM_LOGIN_TC_001')->sole();
        $this->assertSame(['web', '1. Mở trang<br>2. Bấm **Đăng nhập**', ['@Smoke'], ['REQ-LOGIN-01'], 1], [$case->platform->value, $case->steps, $case->tags, $case->req_ids, $case->version]);
        $this->assertSame('mobile', TestCaseModel::query()->where('tc_id', 'CRM_LOGIN_TC_002')->sole()->platform->value);
        $this->assertSame(['web', 'web'], IngestBatch::query()->orderBy('id')->pluck('source')->all());
        $this->assertSame('web', $case->versions()->sole()->change_source);
    }

    public function test_edit_keeps_the_id_and_can_clear_fields()
    {
        $this->create();
        $this->actingAs($this->qa)->patch('/projects/CRM/test-cases/CRM_LOGIN_TC_001', [
            'platform' => 'web', 'scenario' => 'Đăng nhập bằng email', 'steps' => '', 'tags' => [], 'priority' => null,
        ])->assertSessionHasNoErrors();

        $case = TestCaseModel::query()->sole();
        $this->assertSame(['CRM_LOGIN_TC_001', 'Đăng nhập bằng email', null, null, null, 2], [$case->tc_id, $case->scenario, $case->steps, $case->tags ?: null, $case->priority, $case->version]);
        $this->actingAs($this->qa)->patch('/projects/CRM/test-cases/CRM_LOGIN_TC_001', ['platform' => 'web', 'scenario' => 'Đăng nhập bằng email'])
            ->assertSessionHasNoErrors();
        $this->assertSame(2, $case->refresh()->version); // lưu lại không đổi gì thì không thêm phiên bản
    }

    public function test_blocks_secrets_and_bad_values_with_clear_messages()
    {
        $this->create(['test_data' => 'password=Sup3rS3cr3t!x'])->assertSessionHasErrors('form');
        $this->create(['module' => 'KHONG'])->assertSessionHasErrors('module');
        $this->create(['tags' => ['Smoke']])->assertSessionHasErrors('tags.0');
        $this->create(['scenario' => ''])->assertSessionHasErrors('scenario');
        $this->assertSame(0, TestCaseModel::count());
    }

    public function test_deprecate_then_trash_and_permissions()
    {
        $this->create();
        $this->actingAs($this->qa)->patch('/projects/CRM/test-cases/CRM_LOGIN_TC_001/deprecate', ['deprecated' => true])->assertSessionHasNoErrors();
        $case = TestCaseModel::query()->sole();
        $this->assertSame([true, ['@Smoke', '@Deprecated']], [$case->is_deprecated, $case->tags]);
        $this->actingAs($this->qa)->patch('/projects/CRM/test-cases/CRM_LOGIN_TC_001/deprecate', ['deprecated' => false]);
        $this->assertFalse($case->refresh()->is_deprecated);

        $dev = $this->member($this->project, ['developer']);
        $this->actingAs($dev)->post('/projects/CRM/test-cases', ['module' => 'LOGIN', 'platform' => 'web', 'scenario' => 'x'])->assertForbidden();
        $this->actingAs($dev)->delete('/projects/CRM/test-cases/CRM_LOGIN_TC_001')->assertForbidden();

        $this->actingAs($this->qa)->delete('/projects/CRM/test-cases/CRM_LOGIN_TC_001')->assertSessionHasNoErrors()->assertRedirect('/projects/CRM/test-cases?module=LOGIN');
        $this->assertSame(0, TestCaseModel::count());
        $this->assertSame(1, TestCaseModel::onlyTrashed()->count());
        // mã đã dùng không cấp lại
        $this->create()->assertRedirect('/projects/CRM/test-cases?module=LOGIN&open=CRM_LOGIN_TC_002');
    }

    public function test_used_case_cannot_be_deleted_only_deprecated()
    {
        $this->create();
        $this->actingAs($this->qa)->post('/projects/CRM/runs', ['name' => 'Đợt 1', 'platform' => 'web', 'test_cases' => [TestCaseModel::sole()->id]]);

        $this->assertTrue(TestCaseModel::sole()->isUsed());
        $this->actingAs($this->qa)->delete('/projects/CRM/test-cases/CRM_LOGIN_TC_001')->assertSessionHasErrors('form');
        $this->assertSame(1, TestCaseModel::count());
    }

    public function test_case_made_on_the_web_exports_and_imports_back_unchanged()
    {
        $this->create(['steps' => "1. Mở trang\n2. Gõ `a|b`", 'test_data' => 'email: qa@example.com']);
        $response = $this->actingAs($this->qa)->get('/projects/CRM/test-cases/export?format=md')->assertOk();
        $zip = new ZipArchive;
        $files = [];

        if ($response->baseResponse instanceof BinaryFileResponse) {
            $zip->open($response->baseResponse->getFile()->getPathname());

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $files[] = ['path' => (string) $zip->getNameIndex($i), 'content' => (string) $zip->getFromIndex($i)];
            }
        } else {
            preg_match('/filename="?([^";]+)/', (string) $response->headers->get('Content-Disposition'), $m);
            $files[] = ['path' => $m[1], 'content' => $response->streamedContent()];
        }

        $preview = $this->actingAs($this->qa)->postJson('/projects/CRM/imports/preview', ['files' => $files])->assertOk()->json('files.0');
        $this->assertSame([[], 1], [$preview['errors'], $preview['stats']['unchanged']]);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed> dòng kết quả
     */
    private function push(array $row, bool $overwrite = false): array
    {
        $report = app(IngestService::class)->apply($this->project, $this->qa, [new JsonDocument(['test_cases' => [['tc_id' => 'CRM_LOGIN_TC_001', 'platform' => 'web', ...$row]]])], false, new Origin('api', overwriteWeb: $overwrite));

        return $report[0]['rows'][0];
    }

    public function test_file_and_api_do_not_silently_overwrite_web_edits()
    {
        $this->push(['scenario' => 'Bản trong repo']);
        $this->actingAs($this->qa)->patch('/projects/CRM/test-cases/CRM_LOGIN_TC_001', ['platform' => 'web', 'scenario' => 'Sửa trên web'])->assertSessionHasNoErrors();

        // đồng bộ lại đúng bản cũ trong repo: giữ bản web
        $row = $this->push(['scenario' => 'Bản trong repo']);
        $this->assertSame('unchanged', $row['result']);
        $this->assertNotEmpty($row['warnings']);
        $this->assertSame('Sửa trên web', TestCaseModel::sole()->scenario);

        // repo cũng đổi: xung đột, chờ người dùng chọn
        $row = $this->push(['scenario' => 'Repo sửa khác']);
        $this->assertSame(['blocked', true], [$row['result'], $row['conflict'] ?? false]);
        $this->assertSame('Sửa trên web', TestCaseModel::sole()->scenario);

        // chọn lấy bản trong file
        $this->assertSame('updated', $this->push(['scenario' => 'Repo sửa khác'], overwrite: true)['result']);
        $this->assertSame('Repo sửa khác', TestCaseModel::sole()->scenario);
        // từ giờ bản mới nhất là từ file: ghi như thường
        $this->assertSame('updated', $this->push(['scenario' => 'Repo sửa tiếp'])['result']);
    }

    public function test_item_made_on_the_web_is_not_taken_over_by_a_file_with_the_same_id()
    {
        $this->create();
        $row = $this->push(['scenario' => 'Agent sinh trùng mã']);
        $this->assertSame(['blocked', true], [$row['result'], $row['conflict'] ?? false]);
        $this->assertSame('Đăng nhập đúng', TestCaseModel::sole()->scenario);
    }
}
