<?php

namespace Tests\Feature\Projects;

use App\Export\ReleaseReportMarkdown;
use App\Models\AutomationRun;
use App\Models\ChangeRequest;
use App\Models\Milestone;
use App\Models\Module;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\TestCase as TestCaseModel;
use App\Models\TestRun;
use App\Models\TestSuite;
use App\Models\User;
use App\Planning\ExitCriteria;
use App\Reports\ReleaseReport;
use App\Reports\TestSelection;
use App\TestRuns\TestRunService;
use App\Trash\TrashPurger;
use App\WorkItems\WorkItemService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Bộ test, change request, mốc release, báo cáo: lỗi tìm thấy khi rà lần hai ngày 03-01-2027 (docs/BUGS.md) đã sửa thì không quay lại */
class PlanReviewTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private Project $project;

    private User $pm;

    private Module $module;

    /** @var array<int, TestCaseModel> */
    private array $cases = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = $this->project();
        $this->pm = $this->member($this->project, ['project_manager']);
        $this->module = $this->project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Login', 'folder' => 'login']);

        foreach ([1, 2] as $n) {
            (new Requirement(['project_id' => $this->project->id, 'module_id' => $this->module->id]))->applyVersioned(['req_id' => "REQ-LOGIN-0{$n}", 'title' => "R{$n}", 'platforms' => ['web']], 'upload');
        }

        foreach ([1, 2, 3, 4] as $n) {
            $this->cases[$n] = new TestCaseModel(['project_id' => $this->project->id, 'module_id' => $this->module->id]);
            $this->cases[$n]->applyVersioned(['tc_id' => "CRM_LOGIN_TC_00{$n}", 'platform' => 'web', 'scenario' => "S{$n}", 'priority' => $n === 1 ? 'critical' : 'low', 'req_ids' => $n === 1 ? ['REQ-LOGIN-01'] : []], 'upload');
            $this->cases[$n]->requirements()->sync(Requirement::whereIn('req_id', $this->cases[$n]->req_ids ?? [])->pluck('id'));
        }

        $this->actingAs($this->pm);
    }

    private function props(string $path): array
    {
        return json_decode((string) json_encode($this->get("/projects/CRM/{$path}")->assertOk()->viewData('page')['props']), true);
    }

    private function run_(int $n, string $result, ?Milestone $m = null): TestRun
    {
        $service = app(TestRunService::class);
        $run = $service->create($this->project, $this->pm, ['name' => 'R', 'platform' => $this->cases[$n]->platform, 'milestone_id' => $m?->id], [$this->cases[$n]->id]);
        $service->record($run->results()->sole()->setRelation('run', $run), $this->pm, ['result' => $result], ['source' => 'web']);

        return $run;
    }

    private function suite(array $ns): TestSuite
    {
        $this->post('/projects/CRM/plans/suites', ['name' => 'Regression', 'platform' => 'web', 'description' => '', 'test_cases' => array_map(fn ($n) => $this->cases[$n]->id, $ns)])->assertSessionHasNoErrors();

        return TestSuite::sole();
    }

    private function change(array $extra = []): ChangeRequest
    {
        $this->post('/projects/CRM/requirements/change-requests', ['code' => 'CR-1', 'title' => 'Old', 'module_id' => $this->module->id, 'changed_on' => '2027-01-01', 'description' => '', 'ticket' => '', 'requirements' => ['REQ-LOGIN-01' => 'changed'], ...$extra])->assertSessionHasNoErrors();

        return ChangeRequest::sole();
    }

    /** What the edit form does: only the title was changed */
    private function retitle(ChangeRequest $c): void
    {
        $props = $this->props("requirements/change-requests/{$c->id}/edit");
        $this->patch("/projects/CRM/requirements/change-requests/{$c->id}", [
            ...array_intersect_key($props['change'], array_flip(['code', 'module_id', 'description', 'changed_on', 'ticket', 'requirements'])),
            'title' => 'New', 'seen' => $props['seen'], 'changed' => ['title'],
        ])->assertSessionHasNoErrors();
        $this->assertSame('New', $c->refresh()->title);
    }

    public function test_cr_title_edit_keeps_ticket_in_trash()
    {
        $t = app(WorkItemService::class)->create($this->project, $this->pm, ['type' => 'task', 'title' => 'T']);
        $c = $this->change(['ticket' => $t->key()]);
        $this->assertSame($t->id, $c->work_item_id);
        $t->moveToTrash($this->pm);
        $this->retitle($c);
        $this->assertSame($t->id, $c->work_item_id);
    }

    public function test_cr_title_edit_keeps_tasks_when_requirement_is_in_trash()
    {
        $c = $this->change();
        $this->assertSame([['CRM_LOGIN_TC_001', 'review']], $c->cases()->get()->map(fn ($i) => [$i->tc_key, $i->action])->all());
        Requirement::where('req_id', 'REQ-LOGIN-01')->sole()->moveToTrash($this->pm);
        $this->retitle($c);
        $this->assertSame([['CRM_LOGIN_TC_001', 'review']], $c->cases()->get()->map(fn ($i) => [$i->tc_key, $i->action])->all());
    }

    /** What the suite edit form does */
    private function saveSuite(TestSuite $s, array $data, array $changed)
    {
        $props = $this->props("plans/suites/{$s->id}/edit");

        return $this->patch("/projects/CRM/plans/suites/{$s->id}", [...array_intersect_key($props['suite'], array_flip(['name', 'platform', 'description', 'test_cases'])), ...$data, 'seen' => $props['seen'], 'changed' => $changed]);
    }

    public function test_suite_rename_keeps_case_in_trash()
    {
        $s = $this->suite([1, 2]);
        $this->cases[2]->moveToTrash($this->pm);
        $this->saveSuite($s, ['name' => 'Renamed'], ['name'])->assertSessionHasNoErrors();
        $this->cases[2]->restoreFromTrash();
        $this->assertSame(2, $s->testCases()->count());
    }

    public function test_suite_add_case_keeps_deprecated_case()
    {
        $s = $this->suite([1, 2]);
        $this->cases[2]->update(['is_deprecated' => true]);
        $form = $this->props("plans/suites/{$s->id}/edit")['suite']['test_cases'];
        $this->saveSuite($s, ['test_cases' => [...$form, $this->cases[3]->id]], ['test_cases'])->assertSessionHasNoErrors();
        $this->assertSame([1, 2, 3], $s->testCases()->orderBy('tc_id')->pluck('tc_id')->map(fn ($k) => (int) substr($k, -1))->all());
    }

    private function toMobile(int $n): void
    {
        $this->patch("/projects/CRM/test-cases/{$this->cases[$n]->tc_id}", ['platform' => 'mobile', 'version' => 1])->assertSessionHasNoErrors();
        $this->assertSame('mobile', $this->cases[$n]->refresh()->platform->value);
    }

    public function test_suite_rename_after_case_changed_platform()
    {
        $s = $this->suite([1, 2]);
        $this->toMobile(2);
        $this->saveSuite($s, ['name' => 'Renamed'], ['name'])->assertSessionHasNoErrors();
        $this->assertSame('Renamed', $s->refresh()->name);
    }

    public function test_suite_run_by_agent_after_case_changed_platform()
    {
        $this->suite([1, 2]);
        $this->toMobile(2);
        $token = (string) $this->postJson('/projects/CRM/tokens', ['name' => 'A', 'agent' => 'codex', 'write' => true, 'days' => 30])->assertCreated()->json('token');
        $r = $this->mcp('tm_create_run', ['name' => 'X', 'platform' => 'web', 'suite' => 'Regression'], $token);
        $this->assertSame(1, TestRun::count(), json_encode($r));
    }

    private function mcp(string $tool, array $args, ?string $token = null): mixed
    {
        $token ??= (string) $this->actingAs($this->pm)->postJson('/projects/CRM/tokens', ['name' => 'A', 'agent' => 'codex', 'write' => true, 'days' => 30])->assertCreated()->json('token');
        $this->app['auth']->forgetGuards();
        $text = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => $args]], ['Accept' => 'application/json, text/event-stream', 'Authorization' => "Bearer {$token}"])->assertOk()->json('result.content.0.text');

        return json_decode((string) $text, true) ?? $text;
    }

    public function test_milestone_code_from_name()
    {
        foreach (['Sprint 12. Payment', 'Release 2027.01 - Payment gateway and reporting for enterprise '.'customers'] as $name) {
            $this->post('/projects/CRM/plans', ['name' => $name, 'slug' => '', 'status' => 'planned', 'scope' => [], 'criteria' => ExitCriteria::defaults()])->assertSessionHasNoErrors();
        }
    }

    public function test_release_is_not_go_while_no_high_priority_case_ran()
    {
        $m = Milestone::create(['project_id' => $this->project->id, 'slug' => 'v1', 'name' => 'V1', 'status' => 'active']);
        $this->cases[1]->requirements()->detach();

        foreach ([2, 3, 4] as $n) {
            $this->run_($n, 'pass', $m);
        }

        $r = ReleaseReport::build($this->project, $m);
        $this->assertSame('unmet', collect($r['criteria'])->firstWhere('id', 'high_pass')['status']);
        $this->assertSame('no_go', $r['recommendation']);
    }

    public function test_release_markdown_says_when_bugs_are_left_out()
    {
        $m = Milestone::create(['project_id' => $this->project->id, 'slug' => 'v1', 'name' => 'V1', 'status' => 'active']);

        for ($i = 1; $i <= 32; $i++) {
            app(WorkItemService::class)->create($this->project, $this->pm, ['type' => 'bug', 'title' => "Bug {$i}", 'severity' => 'minor', 'platform' => 'web', 'module_id' => $this->module->id]);
        }

        $md = ReleaseReportMarkdown::render($this->project, $m, ReleaseReport::build($this->project, $m));
        $rows = preg_match_all('/^\| CRM-\d+ \|/m', $md);
        $this->assertTrue($rows === 32 || preg_match('/còn 2|2 bug khác|…/u', $md) === 1, "rows {$rows}");
    }

    public function test_selection_does_not_ask_for_cases_of_removed_requirement()
    {
        $c = $this->change(['requirements' => ['REQ-LOGIN-01' => 'removed']]);
        $this->cases[1]->update(['is_deprecated' => true]);
        $r = TestSelection::build($this->project, [$c->id], [], [], null, null);
        $this->assertSame([], $r['no_case']);
    }

    public function test_story_made_on_the_web_is_named_in_versions()
    {
        $s = app(WorkItemService::class)->create($this->project, $this->pm, ['type' => 'story', 'title' => 'Web story']);
        $this->patch('/projects/CRM/requirements/REQ-LOGIN-01/story', ['story_id' => $s->id])->assertSessionHasNoErrors();
        $r = Requirement::where('req_id', 'REQ-LOGIN-01')->sole();
        $this->assertSame($s->id, $r->story_id);
        $version = $this->getJson("/projects/CRM/versions/requirement/{$r->id}")->assertOk()->json('data.0');
        $this->assertSame(['story_id'], $version['changed']);
        $this->assertSame($s->key(), $version['snapshot']['story_id']);
    }

    public function test_deprecated_case_is_not_listed_as_covering_over_mcp()
    {
        $this->cases[1]->update(['is_deprecated' => true]);
        $row = $this->mcp('tm_search_requirements', ['q' => 'REQ-LOGIN-01']);
        $one = $this->mcp('tm_get_requirement', ['req_ids' => ['REQ-LOGIN-01']])['items'][0];
        $this->assertSame([], $one['test_cases']);
    }

    public function test_runs_of_a_deleted_milestone_count_in_the_other_one()
    {
        $wrong = Milestone::create(['project_id' => $this->project->id, 'slug' => 'wrong', 'name' => 'W', 'status' => 'active']);
        $right = Milestone::create(['project_id' => $this->project->id, 'slug' => 'right', 'name' => 'R', 'status' => 'active']);
        $this->run_(2, 'pass', $wrong);
        $wrong->moveToTrash($this->pm);
        app(TrashPurger::class)->project($this->project, $this->pm);
        $this->assertSame(1, ReleaseReport::build($this->project, $right)['total']['pass']);
    }

    public function test_automation_run_edit_keeps_milestone_in_trash()
    {
        $m = Milestone::create(['project_id' => $this->project->id, 'slug' => 'v1', 'name' => 'V1', 'status' => 'active']);
        $this->post('/projects/CRM/automation', ['milestone' => 'v1', 'file' => UploadedFile::fake()->createWithContent('r.xml', '<testsuites><testsuite name="s" timestamp="2026-12-20T01:00:00"><testcase name="CRM_LOGIN_TC_001"/></testsuite></testsuites>')])->assertSessionHasNoErrors();
        $run = AutomationRun::sole();
        $this->assertSame($m->id, $run->milestone_id);
        $m->moveToTrash($this->pm);
        $props = $this->props("automation/{$run->key()}");
        $seen = $props['seen'] ?? $props['run']['seen'];
        $this->patch("/projects/CRM/automation/{$run->number}", ['report_url' => 'https://example.com/r', 'milestone_id' => null, 'seen' => $seen, 'changed' => ['report_url']])->assertSessionHasNoErrors();
        $this->assertSame('https://example.com/r', $run->refresh()->report_url);
        $this->assertSame($m->id, $run->milestone_id);
    }

    public function test_story_results_leave_out_deprecated_cases()
    {
        $s = app(WorkItemService::class)->create($this->project, $this->pm, ['type' => 'story', 'title' => 'S']);
        $s->testCases()->sync([$this->cases[2]->id, $this->cases[3]->id]);
        $this->run_(2, 'pass');
        $this->run_(3, 'fail');
        $this->cases[3]->update(['is_deprecated' => true]);
        $r = $this->props("ticket/{$s->key()}");
        $results = $r['testing']['results'] ?? $r['item']['testing']['results'] ?? null;
        $this->assertSame([1, 0, 1], [$results['pass'], $results['fail'], $results['total']]);
    }

    public function test_mcp_suite_edit_keeps_case_in_trash()
    {
        $s = $this->suite([1, 2]);
        $this->cases[2]->moveToTrash($this->pm);
        $this->mcp('tm_save_suite', ['name' => 'Regression', 'add' => ['CRM_LOGIN_TC_003']]);
        $this->cases[2]->restoreFromTrash();
        $this->assertSame(3, $s->testCases()->count());
    }

    public function test_release_markdown_coverage_is_rounded_down()
    {
        $m = Milestone::create(['project_id' => $this->project->id, 'slug' => 'v1', 'name' => 'V1', 'status' => 'active']);
        $r = ReleaseReport::build($this->project, $m);
        $r['coverage'] = ['total' => 2000, 'covered' => 1999, 'missing' => ['REQ-LOGIN-02']];
        $this->assertStringNotContainsString('1999/2000 = 100%', ReleaseReportMarkdown::render($this->project, $m, $r));
    }
}
