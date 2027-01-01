<?php

namespace Tests\Feature\Projects;

use App\Ingest\IngestService;
use App\Ingest\JsonDocument;
use App\Ingest\Origin;
use App\Models\ModuleNote;
use App\Models\Project;
use App\Models\ProjectDocument;
use App\Models\Requirement;
use App\Models\TestCase as TestCaseModel;
use App\Models\User;
use App\TestRuns\TestRunService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Hai người, hoặc người và AI, cùng sửa một mục trên web: không ai đè mất bản của ai mà không biết (rà 01-01-2027). */
class EditReviewTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private const CASE_URL = '/projects/CRM/test-cases/CRM_LOGIN_TC_001';

    private Project $project;

    private User $pm;

    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = $this->project();
        $this->pm = $this->member($this->project, ['project_manager']);
        $this->other = $this->member($this->project, ['qa']);
        $this->project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập', 'folder' => 'login']);
        $this->actingAs($this->pm);
    }

    private function newCase(): TestCaseModel
    {
        $this->post('/projects/CRM/test-cases', [
            'module' => 'LOGIN', 'platform' => 'web', 'scenario' => 'Đăng nhập đúng', 'steps' => '1. Mở trang', 'priority' => 'high',
            'tags' => ['@Smoke'], 'req_ids' => ['REQ-LOGIN-01'],
        ])->assertSessionHasNoErrors();

        return TestCaseModel::query()->sole();
    }

    public function test_only_the_fields_sent_change_and_an_emptied_field_is_cleared()
    {
        $case = $this->newCase();
        $this->patch(self::CASE_URL, ['version' => 1, 'priority' => 'low'])->assertSessionHasNoErrors();
        $this->assertSame(['low', '1. Mở trang', ['@Smoke'], ['REQ-LOGIN-01'], 2], [$case->refresh()->priority?->value, $case->steps, $case->tags, $case->req_ids, $case->version]);

        $this->patch(self::CASE_URL, ['version' => 2, 'steps' => null, 'tags' => []])->assertSessionHasNoErrors();
        $this->assertSame([null, null, ['REQ-LOGIN-01'], 'low'], [$case->refresh()->steps, $case->tags ?: null, $case->req_ids, $case->priority?->value]);

        $this->patch(self::CASE_URL, ['version' => 3, 'scenario' => ''])->assertSessionHasErrors('scenario');
        $this->patch(self::CASE_URL, ['version' => 3])->assertSessionHasNoErrors();
        $this->assertSame(3, $case->refresh()->version);
    }

    public function test_two_people_editing_different_fields_keep_both_changes()
    {
        $case = $this->newCase();
        $this->actingAs($this->other)->patch(self::CASE_URL, ['version' => 1, 'steps' => '1. Mở trang mới'])->assertSessionHasNoErrors();
        $this->actingAs($this->pm)->patch(self::CASE_URL, ['version' => 1, 'priority' => 'low'])->assertSessionHasNoErrors();
        $this->assertSame(['1. Mở trang mới', 'low', 3], [$case->refresh()->steps, $case->priority?->value, $case->version]);
    }

    public function test_same_field_changed_by_someone_else_is_refused_and_says_who_and_what()
    {
        $case = $this->newCase();
        $this->actingAs($this->other)->patch(self::CASE_URL, ['version' => 1, 'steps' => '1. Bản của người kia'])->assertSessionHasNoErrors();
        // người khác nữa sửa chỗ khác sau đó: vẫn phải nêu đúng người đã sửa bước
        $this->actingAs($this->pm)->patch(self::CASE_URL, ['version' => 2, 'priority' => 'low'])->assertSessionHasNoErrors();

        $this->patch(self::CASE_URL, ['version' => 1, 'steps' => '1. Bản của tôi', 'test_data' => 'a'])->assertSessionHasErrors('form');
        $message = session('errors')->first('form');
        $this->assertStringContainsString($this->other->name, $message);
        $this->assertStringContainsString((string) __('audit.field.steps'), $message);
        $this->assertStringNotContainsString((string) __('audit.field.test_data'), $message);
        $this->assertSame(['1. Bản của người kia', null, 3], [$case->refresh()->steps, $case->test_data, $case->version]);

        // hai bên sửa giống nhau thì không có gì để hỏi
        $this->patch(self::CASE_URL, ['version' => 1, 'steps' => '1. Bản của người kia'])->assertSessionHasNoErrors();
        // mở lại form, thấy bản mới rồi thì lưu được
        $this->patch(self::CASE_URL, ['version' => 3, 'steps' => '1. Bản của tôi'])->assertSessionHasNoErrors();
        $this->assertSame('1. Bản của tôi', $case->refresh()->steps);
    }

    public function test_an_agent_writing_while_the_form_is_open_is_not_overwritten()
    {
        $case = $this->newCase();
        app(IngestService::class)->apply($this->project, $this->other, [new JsonDocument(['test_cases' => [['tc_id' => 'CRM_LOGIN_TC_001', 'steps' => '1. AI viết lại']]])], false, new Origin('mcp', agent: 'claude-code', overwriteWeb: true));
        $this->assertSame('1. AI viết lại', $case->refresh()->steps);

        $this->patch(self::CASE_URL, ['version' => 1, 'steps' => '1. Bản của tôi'])->assertSessionHasErrors('form');
        $this->assertSame('1. AI viết lại', $case->refresh()->steps);
    }

    public function test_a_form_that_sends_no_version_still_saves()
    {
        $case = $this->newCase();
        $this->actingAs($this->other)->patch(self::CASE_URL, ['steps' => '1. Bản khác'])->assertSessionHasNoErrors();
        $this->actingAs($this->pm)->patch(self::CASE_URL, ['platform' => 'web', 'scenario' => 'Đăng nhập đúng', 'steps' => '1. Bản cũ'])->assertSessionHasNoErrors();
        $this->assertSame('1. Bản cũ', $case->refresh()->steps);
    }

    public function test_the_run_page_opens_the_form_with_the_version_it_shows()
    {
        $case = $this->newCase();
        $run = app(TestRunService::class)->create($this->project, $this->pm, ['name' => 'R', 'platform' => 'web'], [$case->id]);
        $this->actingAs($this->pm)->patch(self::CASE_URL, ['version' => 1, 'steps' => '1. Bản mới'])->assertSessionHasNoErrors();

        $item = $this->get("/projects/CRM/run/{$run->key()}?open=CRM_LOGIN_TC_001")->assertOk()->viewData('page')['props']['item'];
        $this->assertSame(2, $item['edit']['version']);
    }

    public function test_requirement_ambiguity_and_risk_follow_the_same_rule()
    {
        $this->post('/projects/CRM/assets/requirement', ['module' => 'LOGIN', 'title' => 'Đăng nhập', 'description' => 'Cũ', 'status' => 'active', 'platforms' => ['web']])->assertSessionHasNoErrors();
        $url = '/projects/CRM/assets/requirement/REQ-LOGIN-01';
        $this->actingAs($this->pm)->patch($url, ['version' => 1, 'description' => 'Của người kia'])->assertSessionHasNoErrors();
        $this->patch($url, ['version' => 1, 'description' => 'Của tôi'])->assertSessionHasErrors('form');
        $this->patch($url, ['version' => 1, 'platforms' => []])->assertSessionHasNoErrors();
        $req = Requirement::query()->sole();
        $this->assertSame(['Đăng nhập', 'Của người kia', null, 'active'], [$req->title, $req->description, $req->platforms ?: null, $req->status->value]);

        $this->post('/projects/CRM/assets/ambiguity', ['module' => 'LOGIN', 'question' => 'Khoá sau mấy lần?', 'status' => 'open', 'level' => 'high'])->assertSessionHasNoErrors();
        $url = '/projects/CRM/assets/ambiguity/AMB-LOGIN-01';
        $this->patch($url, ['version' => 1, 'question' => 'Khoá sau 5 lần?'])->assertSessionHasNoErrors();
        $this->patch($url, ['version' => 1, 'question' => 'Khoá sau 3 lần?'])->assertSessionHasErrors('form');
        $this->patch($url, ['version' => 1, 'level' => null])->assertSessionHasNoErrors();
        $amb = ModuleNote::query()->where('kind', 'ambiguity')->sole();
        $this->assertSame(['Khoá sau 5 lần?', null, 'open'], [$amb->title, $amb->level, $amb->status?->value]);

        $this->post('/projects/CRM/assets/risk', ['module' => 'LOGIN', 'title' => 'Dữ liệu dùng chung', 'mitigation' => 'Tách tài khoản'])->assertSessionHasNoErrors();
        $url = '/projects/CRM/assets/risk/RISK-LOGIN-01';
        $this->patch($url, ['version' => 1, 'mitigation' => 'Của người kia'])->assertSessionHasNoErrors();
        $this->patch($url, ['version' => 1, 'mitigation' => 'Của tôi'])->assertSessionHasErrors('form');
        $this->assertSame('Của người kia', ModuleNote::query()->where('kind', 'risk')->sole()->mitigation);
    }

    public function test_document_changed_by_someone_else_is_not_overwritten()
    {
        $this->post('/projects/CRM/requirements/documents', ['title' => 'Quy ước', 'module' => null, 'content' => 'Bản đầu.'])->assertSessionHasNoErrors();
        $doc = ProjectDocument::query()->sole();
        $url = "/projects/CRM/requirements/documents/{$doc->id}";
        $this->patch($url, ['version' => 1, 'content' => "# Quy ước\n\nCủa người kia."])->assertSessionHasNoErrors();
        $this->patch($url, ['version' => 1, 'content' => "# Quy ước\n\nCủa tôi."])->assertSessionHasErrors('form');
        $this->assertStringContainsString('Của người kia.', (string) $doc->refresh()->content);
        $this->patch($url, ['version' => 2, 'content' => "# Quy ước\n\nCủa tôi."])->assertSessionHasNoErrors();
        $this->assertSame(3, $doc->refresh()->version);
    }
}
