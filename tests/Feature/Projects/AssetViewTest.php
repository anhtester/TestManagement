<?php

namespace Tests\Feature\Projects;

use App\Enums\RequirementStatus;
use App\Models\ChangeRequest;
use App\Models\Module;
use App\Models\ModuleNote;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\TestCase as TestCaseModel;
use App\Models\TestRun;
use App\Models\TestSuite;
use App\Models\User;
use App\Models\WorkItem;
use App\Support\Search;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Màn xem requirement và test case: lọc, tìm, mở đúng mục, quyền xem, so sánh phiên bản. */
class AssetViewTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private Project $project;

    private Module $login;

    private User $qa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = $this->project();
        $this->login = $this->project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập']);
        $this->qa = $this->member($this->project, ['qa']);
    }

    /** @param  array<string, mixed>  $data */
    private function req(string $id, array $data = [], ?Module $module = null): Requirement
    {
        $module ??= $this->login;
        $r = new Requirement(['project_id' => $module->project_id, 'module_id' => $module->id]);
        $r->applyVersioned(['req_id' => $id, 'title' => "Yêu cầu {$id}", 'status' => 'active', 'platforms' => ['web'], ...$data], 'upload', $this->qa);

        return $r;
    }

    /** @param  array<string, mixed>  $data */
    private function tc(string $id, array $data = [], ?Module $module = null): TestCaseModel
    {
        $module ??= $this->login;
        $t = new TestCaseModel(['project_id' => $module->project_id, 'module_id' => $module->id]);
        $t->applyVersioned(['tc_id' => $id, 'platform' => 'web', 'scenario' => "Kịch bản {$id}", ...$data], 'upload', $this->qa);

        return $t;
    }

    /**
     * @param  array<string, string|int>  $query
     * @return list<string>
     */
    private function keys(string $page, array $query = []): array
    {
        $keys = [];
        $this->actingAs($this->qa)->get("/projects/CRM/{$page}?".http_build_query($query))->assertOk()
            ->assertInertia(function (Assert $a) use (&$keys) {
                $keys = array_column($a->toArray()['props']['items']['data'], 'key');
            });

        return $keys;
    }

    /**
     * @param  array<string, string|int>  $query
     * @return array<string, mixed>
     */
    private function props(string $page, array $query = [], ?User $user = null): array
    {
        $props = [];
        $this->actingAs($user ?? $this->qa)->get("/projects/CRM/{$page}?".http_build_query($query))->assertOk()
            ->assertInertia(function (Assert $a) use (&$props) {
                $props = $a->toArray()['props'];
            });

        return $props;
    }

    public function test_test_cases_are_filtered_and_searched_without_accents()
    {
        $this->tc('CRM_LOGIN_TC_1000', ['priority' => 'low']);
        $this->tc('CRM_LOGIN_TC_002', ['priority' => 'high', 'tags' => ['@Smoke'], 'scenario' => 'Đăng nhập đúng mật khẩu', 'group_code' => 'A', 'group_name' => 'Giao diện', 'round' => 'V2', 'automation' => 'yes', 'risk_level' => 'critical', 'req_ids' => ['REQ-LOGIN-09']]);
        $this->tc('CRM_LOGIN_TC_003', ['platform' => 'mobile', 'tags' => ['@SmokeTest', '@Deprecated'], 'is_deprecated' => true, 'group_name' => 'Smoke']);
        $cust = $this->project->modules()->create(['prefix' => 'CUST', 'name' => 'Khách hàng']);
        $this->tc('CRM_CUST_TC_001', [], $cust);

        // theo prefix module, rồi theo số trong mã (1000 đứng sau 003)
        $this->assertSame(['CRM_CUST_TC_001', 'CRM_LOGIN_TC_002', 'CRM_LOGIN_TC_003', 'CRM_LOGIN_TC_1000'], $this->keys('test-cases'));

        foreach ([
            ['q' => 'mat khau dang'], ['q' => 'login-09'], ['tag' => '@Smoke'], ['priority' => 'high'], ['risk' => 'critical'],
            ['automation' => 'yes'], ['round' => 'V2'], ['module' => 'LOGIN', 'group' => 'A|Giao diện'],
        ] as $query) {
            $this->assertSame(['CRM_LOGIN_TC_002'], $this->keys('test-cases', $query), json_encode($query));
        }

        foreach ([['platform' => 'mobile'], ['state' => 'deprecated'], ['group' => '|Smoke']] as $query) {
            $this->assertSame(['CRM_LOGIN_TC_003'], $this->keys('test-cases', $query), json_encode($query));
        }

        $this->assertSame([], $this->keys('test-cases', ['module' => 'NOPE']));
        $this->assertSame(['@Deprecated', '@Smoke', '@SmokeTest'], $this->props('test-cases')['tags']);
        $this->actingAs($this->qa)->get('/projects/CRM/test-cases?platform=desktop')->assertSessionHasErrors('platform');
    }

    public function test_opening_an_item_shows_its_page_and_keeps_filters_in_page_links()
    {
        for ($i = 1; $i <= 60; $i++) {
            $this->tc(sprintf('CRM_LOGIN_TC_%03d', $i));
        }

        $props = $this->props('test-cases', ['open' => 'CRM_LOGIN_TC_055', 'module' => 'LOGIN']);
        $this->assertSame(2, $props['items']['current_page']);
        $this->assertSame('CRM_LOGIN_TC_055', $props['item']['key']);
        $this->assertStringContainsString('module=LOGIN', $props['items']['prev_page_url']);
        $this->assertStringNotContainsString('open=', $props['items']['prev_page_url']);
        // đã chọn trang thì giữ trang đó
        $this->assertSame(1, $this->props('test-cases', ['open' => 'CRM_LOGIN_TC_055', 'page' => 1])['items']['current_page']);
        $this->assertNull($this->props('test-cases', ['open' => 'CRM_LOGIN_TC_999'])['item']);
    }

    public function test_test_case_shows_linked_and_missing_requirements()
    {
        $story = WorkItem::create(['project_id' => $this->project->id, 'number' => 1, 'type' => 'story', 'external_code' => 'STORY-LOGIN-01', 'title' => 'Giao diện']);
        $r = $this->req('REQ-LOGIN-01', ['story_id' => $story->id]);
        $this->tc('CRM_LOGIN_TC_001', ['req_ids' => ['REQ-LOGIN-01', 'REQ-LOGIN-77']])->requirements()->attach($r);

        $item = $this->props('test-cases', ['open' => 'CRM_LOGIN_TC_001'])['item'];
        $this->assertSame([['REQ-LOGIN-01', true], ['REQ-LOGIN-77', false]], array_map(fn ($x) => [$x['key'], $x['link']], $item['requirements']));
        $this->assertSame(['story' => ['CRM-1']], $this->related($item));
        $this->assertSame('/projects/CRM/ticket/CRM-1', $item['related'][0]['items'][0]['url']);
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, list<string>>
     */
    private function related(array $item): array
    {
        return array_map(fn (array $g) => array_column($g['items'], 'key'), array_column($item['related'], null, 'kind'));
    }

    public function test_related_items_link_stories_requirements_test_cases_runs_and_bugs_both_ways()
    {
        $story = WorkItem::create(['project_id' => $this->project->id, 'number' => 1, 'type' => 'story', 'title' => 'Giao diện']);
        $r = $this->req('REQ-LOGIN-01', ['story_id' => $story->id]);
        $t = $this->tc('CRM_LOGIN_TC_001', ['req_ids' => ['REQ-LOGIN-01']]);
        $t->requirements()->attach($r);
        $run = TestRun::create(['project_id' => $this->project->id, 'number' => 1, 'name' => 'Đợt 1', 'platform' => 'web', 'status' => 'open', 'source' => 'web']);
        $bug = WorkItem::create(['project_id' => $this->project->id, 'number' => 2, 'type' => 'bug', 'title' => 'Sai tiêu đề']);
        $bug->bug()->create(['test_case_id' => $t->id, 'test_run_id' => $run->id]);
        TestSuite::create(['project_id' => $this->project->id, 'name' => 'Smoke', 'platform' => 'web'])->testCases()->attach($t);
        $change = ChangeRequest::create(['project_id' => $this->project->id, 'code' => 'CR-1', 'title' => 'Đổi luật', 'source' => 'web', 'work_item_id' => $story->id]);
        $change->requirements()->create(['req_key' => 'REQ-LOGIN-01', 'kind' => 'changed']);

        foreach (['AMB-LOGIN-01' => 'Xem REQ-LOGIN-01 với PO', 'AMB-LOGIN-02' => 'Chỉ nói tới REQ-LOGIN-011'] as $code => $text) {
            (new ModuleNote(['project_id' => $this->project->id, 'module_id' => $this->login->id, 'kind' => 'ambiguity', 'code' => $code]))->applyVersioned(['title' => $text, 'status' => 'open'], 'upload', $this->qa);
        }

        $this->assertSame(['story' => ['CRM-1'], 'bug' => ['CRM-2'], 'change_request' => ['CR-1'], 'ambiguity' => ['AMB-LOGIN-01']], $this->related($this->props('requirements', ['open' => 'REQ-LOGIN-01'])['item']));
        $this->assertSame(['story' => ['CRM-1'], 'bug' => ['CRM-2'], 'suite' => ['Smoke']], $this->related($this->props('test-cases', ['open' => 'CRM_LOGIN_TC_001'])['item']));
        $page = fn (string $url): array => $this->related($this->actingAs($this->qa)->get("/projects/CRM/{$url}")->assertOk()->viewData('page')['props']);
        $this->assertSame(['bug' => ['CRM-2'], 'change_request' => ['CR-1']], $page('ticket/CRM-1'));
        $this->assertSame(['story' => ['CRM-1']], $page('ticket/CRM-2'));
        $this->assertSame(['bug' => ['CRM-2']], $page('run/CRM-R1'));

        // nhật ký hoạt động cũng bấm sang được, trừ mục đã xoá
        activity('test_case')->causedBy($this->qa)->performedOn($t)->event('updated')->log('updated');
        activity('requirement')->causedBy($this->qa)->performedOn($r)->event('deleted')->log('deleted');
        $r->delete();
        $logs = collect($this->actingAs($this->admin())->get('/projects/CRM/audit')->assertOk()->viewData('page')['props']['logs']['data']);
        $this->assertSame('/projects/CRM/test-cases?open=CRM_LOGIN_TC_001', $logs->firstWhere('subject', 'CRM_LOGIN_TC_001')['url']);
        $this->assertNull($logs->firstWhere('subject', 'REQ-LOGIN-01')['url']);
    }

    public function test_requirements_show_stories_and_coverage_without_deprecated_test_cases()
    {
        $story = WorkItem::create(['project_id' => $this->project->id, 'number' => 1, 'type' => 'story', 'external_code' => 'STORY-LOGIN-01', 'title' => 'Giao diện']);
        $a = $this->req('REQ-LOGIN-01', ['story_id' => $story->id, 'platforms' => ['web', 'mobile']]);
        $b = $this->req('REQ-LOGIN-02', ['status' => 'changed']);
        $c = $this->req('REQ-LOGIN-03', ['status' => RequirementStatus::Deprecated]);
        $this->tc('CRM_LOGIN_TC_001')->requirements()->attach([$a->id, $c->id]);
        $this->tc('CRM_LOGIN_TC_002', ['is_deprecated' => true])->requirements()->attach([$a->id, $b->id]);

        $props = $this->props('requirements', ['open' => 'REQ-LOGIN-01']);
        $this->assertSame(['total' => 3, 'covered' => 2], $props['coverage']); // REQ-LOGIN-03 đã gỡ nhưng còn test case: vẫn tính, như Báo cáo
        $this->assertSame([1, 0, 1], array_column($props['items']['data'], 'test_cases'));
        $this->assertSame(['CRM_LOGIN_TC_001', 'CRM_LOGIN_TC_002'], array_column($props['item']['test_cases'], 'key'));
        $this->assertSame([[(string) $story->id, 1], ['none', 2]], array_map(fn ($g) => [$g['key'], $g['count']], $props['tree'][0]['groups']));

        $this->assertSame(['REQ-LOGIN-01'], $this->keys('requirements', ['group' => $story->id]));
        $this->assertSame(['REQ-LOGIN-02', 'REQ-LOGIN-03'], $this->keys('requirements', ['group' => 'none']));
        $this->assertSame(['REQ-LOGIN-02'], $this->keys('requirements', ['covered' => 'no']));
        // cùng cách đếm với độ phủ
        $this->assertSame(['REQ-LOGIN-01', 'REQ-LOGIN-03'], $this->keys('requirements', ['covered' => 'yes']));
        $this->assertSame(['REQ-LOGIN-03'], $this->keys('requirements', ['covered' => 'yes', 'status' => 'deprecated']));
        $this->assertSame(['REQ-LOGIN-01'], $this->keys('requirements', ['platform' => 'mobile']));
        $this->assertSame(['REQ-LOGIN-02'], $this->keys('requirements', ['status' => 'changed']));

        // Story vào thùng rác: requirement của nó về "Chưa gắn Story", cây và bộ lọc khớp nhau
        $story->moveToTrash($this->qa);
        $this->assertSame(['none'], array_column($this->props('requirements')['tree'][0]['groups'], 'key'));
        $this->assertCount(3, $this->keys('requirements', ['group' => 'none']));
    }

    public function test_trashed_and_other_project_items_are_not_shown()
    {
        $this->tc('CRM_LOGIN_TC_001')->moveToTrash($this->qa);
        $other = $this->project('BK');
        $module = $other->modules()->create(['prefix' => 'AUTH', 'name' => 'Xác thực']);
        $foreign = $this->tc('BK_AUTH_TC_001', [], $module);

        $this->assertSame([], $this->keys('test-cases'));
        $this->assertNull($this->props('test-cases', ['open' => 'CRM_LOGIN_TC_001'])['item']);
        $this->assertNull($this->props('test-cases', ['open' => 'BK_AUTH_TC_001'])['item']);
        $this->actingAs($this->qa)->getJson("/projects/CRM/versions/test_case/{$foreign->id}")->assertNotFound();
        $this->actingAs($this->qa)->get('/projects/BK/test-cases')->assertForbidden();
        $this->actingAs($this->qa)->getJson("/projects/BK/versions/test_case/{$foreign->id}")->assertForbidden();
    }

    public function test_role_without_view_permission_cannot_read_that_side()
    {
        $r = $this->req('REQ-LOGIN-01');
        $t = $this->tc('CRM_LOGIN_TC_001', ['req_ids' => ['REQ-LOGIN-01']]);
        $t->requirements()->attach($r);
        $this->actingAs($this->admin())->patch('/admin/roles', ['role' => 'qa', 'permission' => 'requirement.view', 'allowed' => false]);
        DB::table('role_has_permissions')->whereIn('permission_id', DB::table('permissions')->where('name', 'like', 'requirement.%')->select('id'))
            ->whereIn('role_id', DB::table('roles')->where('name', 'qa')->select('id'))->delete();
        app('cache')->flush();

        $this->actingAs($this->qa)->get('/projects/CRM/requirements')->assertForbidden();
        $this->actingAs($this->qa)->getJson("/projects/CRM/versions/requirement/{$r->id}")->assertForbidden();

        // vẫn xem được test case; mã REQ còn đó nhưng không lộ tên và không có link
        $props = $this->props('test-cases', ['open' => 'CRM_LOGIN_TC_001']);
        $this->assertFalse($props['can']['viewRequirements']);
        $this->assertSame([['key' => 'REQ-LOGIN-01', 'title' => null, 'known' => true, 'link' => false]], $props['item']['requirements']);
        $this->assertSame([], $this->related($props['item']));
    }

    public function test_versions_return_each_snapshot_with_readable_story()
    {
        $story = WorkItem::create(['project_id' => $this->project->id, 'number' => 1, 'type' => 'story', 'external_code' => 'STORY-LOGIN-01', 'title' => 'x']);
        $r = $this->req('REQ-LOGIN-01');
        $r->applyVersioned(['title' => 'Tên mới', 'story_id' => $story->id], 'revert', $this->qa);

        $data = $this->actingAs($this->qa)->getJson("/projects/CRM/versions/requirement/{$r->id}")->assertOk()->json('data');
        $this->assertSame([2, 1], array_column($data, 'version'));
        $this->assertSame(['Tên mới', 'STORY-LOGIN-01'], [$data[0]['snapshot']['title'], $data[0]['snapshot']['story_id']]);
        $this->assertSame([['story_id', 'title'], $this->qa->name, 'revert'], [$data[0]['changed'], $data[0]['author'], $data[0]['source']]);
    }

    public function test_requirement_suggestions_load_on_demand_instead_of_with_every_page()
    {
        $linked = $this->req('REQ-LOGIN-01');
        $this->req('REQ-LOGIN-02');
        $this->tc('CRM_LOGIN_TC_001')->requirements()->attach($linked);
        $this->tc('CRM_LOGIN_TC_002', ['is_deprecated' => true])->requirements()->attach($linked);

        $this->actingAs($this->qa)->get('/projects/CRM/test-cases')->assertInertia(fn (Assert $p) => $p->missing('requirementOptions')->where('scopes.requirements', true));
        $this->get('/projects/CRM/reports/select')->assertInertia(fn (Assert $p) => $p->missing('requirements'));
        $this->getJson('/projects/CRM/requirements/options')->assertOk()
            ->assertExactJson(['data' => [['key' => 'REQ-LOGIN-01', 'title' => 'Yêu cầu REQ-LOGIN-01'], ['key' => 'REQ-LOGIN-02', 'title' => 'Yêu cầu REQ-LOGIN-02']]]);
        $this->getJson('/projects/CRM/requirements/options?linked=1')->assertJsonCount(1, 'data')->assertJsonPath('data.0.key', 'REQ-LOGIN-01');

        // cột Test case của danh sách requirement không đếm Deprecated: link của nó mở đúng số dòng đó
        $this->get('/projects/CRM/requirements')->assertInertia(fn (Assert $p) => $p->where('items.data.0.test_cases', 1));
        $this->get('/projects/CRM/test-cases?req_id=REQ-LOGIN-01&state=active')->assertInertia(fn (Assert $p) => $p->where('items.total', 1));
    }

    public function test_search_ignores_accents_and_word_order()
    {
        $words = Search::words('  ĐĂNG nhập ');
        $this->assertSame(['dang', 'nhap'], $words);
        $this->assertTrue(Search::matches($words, 'Nhập liệu', null, 'đăng ký'));
        $this->assertFalse(Search::matches($words, 'Đăng xuất'));
    }

    public function test_pages_send_a_content_security_policy_that_blocks_foreign_scripts()
    {
        $response = $this->actingAs($this->qa)->get('/projects/CRM/test-cases')->assertOk();
        $policy = (string) $response->headers->get('Content-Security-Policy');
        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-([^']+)';/", $policy);
        preg_match("/'nonce-([^']+)'/", $policy, $m);
        // script đầu trang (áp giao diện trước khi vẽ) phải mang đúng nonce, nếu không trang nháy màu
        $this->assertStringContainsString('<script nonce="'.$m[1].'">', (string) $response->getContent());
        $this->assertStringNotContainsString("script-src 'self' 'unsafe-inline'", $policy);
    }
}
