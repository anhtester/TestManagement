<?php

namespace Tests\Feature\Projects;

use App\Backup\SqlFile;
use App\Enums\ProjectRole;
use App\Export\TicketExporter;
use App\Models\Checklist;
use App\Models\IngestBatch;
use App\Models\Label;
use App\Models\Milestone;
use App\Models\Module;
use App\Models\Project;
use App\Models\TestCase as TestCaseModel;
use App\Models\TestResult;
use App\Models\TestRun;
use App\Models\User;
use App\Models\WorkItem;
use App\Models\WorkItemComment;
use App\Planning\ExitCriteria;
use App\Reports\ReleaseReport;
use App\TestRuns\TestRunService;
use App\WorkItems\WorkItemService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Lỗi tìm thấy khi rà cả hệ thống ngày 24-12-2026 (docs/BUGS.md từ L-27) đã sửa thì không quay lại */
class ReviewBugsTest extends TestCase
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
        $this->module = $this->project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập', 'folder' => 'login']);

        foreach ([1, 2, 3] as $n) {
            $this->cases[$n] = new TestCaseModel(['project_id' => $this->project->id, 'module_id' => $this->module->id]);
            $this->cases[$n]->applyVersioned(['tc_id' => "CRM_LOGIN_TC_00{$n}", 'platform' => 'web', 'scenario' => "Kịch bản {$n}"], 'upload');
        }

        $this->actingAs($this->pm);
    }

    /** @param  array<string, mixed>  $data */
    private function ticket(array $data): WorkItem
    {
        return app(WorkItemService::class)->create($this->project, $this->pm, ['type' => 'task', 'title' => 'x', ...$data]);
    }

    /** @param  array<int, string|null>  $results  số của test case => kết quả */
    private function newRun(array $results, ?Milestone $milestone = null): TestRun
    {
        $runs = app(TestRunService::class);
        $run = $runs->create($this->project, $this->pm, ['name' => 'R', 'platform' => 'web', 'milestone_id' => $milestone?->id], array_map(fn (int $n) => $this->cases[$n]->id, array_keys($results)));

        foreach (array_filter($results) as $n => $result) {
            $runs->record($run->results()->where('test_case_id', $this->cases[$n]->id)->sole(), $this->pm, ['result' => $result]);
        }

        return $run;
    }

    /** @return array<string, mixed> */
    private function props(string $path): array
    {
        return json_decode((string) json_encode($this->get("/projects/CRM/{$path}")->assertOk()->viewData('page')['props']), true);
    }

    /** Vai trò Developer không còn xem test case, requirement */
    private function outsider(): User
    {
        $dev = $this->member($this->project, ['developer']);

        $keep = array_values(array_diff(ProjectRole::from('developer')->permissions(), ['test_case.view', 'requirement.view']));
        $this->actingAs($this->admin())->patch('/admin/roles', ['roles' => ['developer' => $keep]])->assertSessionHasNoErrors();

        return $dev->fresh();
    }

    /** @param  array<string, mixed>  $arguments */
    private function mcp(string $tool, array $arguments): array
    {
        $token = (string) $this->actingAs($this->pm)->postJson('/projects/CRM/tokens', ['name' => 'Agent', 'agent' => 'claude-code', 'write' => true, 'days' => 30])->assertCreated()->json('token');
        $this->app['auth']->forgetGuards();
        $result = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => $arguments]],
            ['Accept' => 'application/json, text/event-stream', 'Authorization' => "Bearer {$token}"])->assertOk()->json('result');
        $this->actingAs($this->pm);

        return $result['isError'] ? ['error' => $result['content'][0]['text']] : json_decode($result['content'][0]['text'], true);
    }

    /** L-30 */
    public function test_a_bug_still_opens_when_the_run_it_was_retested_in_is_in_the_trash()
    {
        $run = $this->newRun([1 => 'fail']);
        $result = TestResult::sole();
        $bug = $this->ticket(['type' => 'bug', 'severity' => 'major', 'test_case_id' => $this->cases[1]->id, 'test_result_id' => $result->id]);
        app(WorkItemService::class)->retest($bug, $this->pm, ['result' => 'not_fixed', 'test_result_id' => $result->id]);
        $run->moveToTrash($this->pm);

        $this->assertNull($this->props('ticket/CRM-1')['bug']['retests'][0]['run']);
        $this->patch('/projects/CRM/ticket/CRM-1', ['test_result_id' => null])->assertSessionHasNoErrors()->assertRedirect();
    }

    /** L-31 */
    public function test_reordering_on_an_old_page_does_not_move_the_ticket_back()
    {
        [$a, $b] = [$this->ticket([]), $this->ticket([])];
        app(WorkItemService::class)->update($b, $this->pm, ['status' => 'in_progress']);

        $this->post('/projects/CRM/ticket/CRM-2/move', ['below' => $a->id])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('in_progress', $b->refresh()->status);
        $this->assertLessThan($a->refresh()->sort_order, $b->sort_order);
        $this->post('/projects/CRM/ticket/CRM-2/move', ['status' => 'done'])->assertSessionHasNoErrors();
        $this->assertSame('done', $b->refresh()->status);
    }

    /** L-32 */
    public function test_the_picker_skips_what_is_already_attached()
    {
        $ids = array_map(fn () => $this->ticket([])->id, range(1, 22));
        $found = $this->getJson('/projects/CRM/tickets/candidates?kind=ticket&exclude='.implode(',', array_slice($ids, 0, 21)))->assertOk()->json();
        $this->assertSame([$ids[21]], array_column($found['data'] ?? $found, 'id'));
        $this->getJson('/projects/CRM/tickets/candidates?kind=ticket&exclude=1,x')->assertUnprocessable();
    }

    /** L-33 */
    public function test_things_in_the_trash_do_not_break_what_points_to_them()
    {
        $label = Label::create(['project_id' => $this->project->id, 'name' => 'Gấp', 'color' => 'red']);
        $other = Label::create(['project_id' => $this->project->id, 'name' => 'Chờ', 'color' => 'blue']);
        $epic = $this->ticket(['type' => 'epic']);
        $story = $this->ticket(['type' => 'story', 'parent_id' => $epic->id, 'labels' => [$label->id]]);
        $this->ticket(['type' => 'subtask', 'parent_id' => $story->id]);

        $label->delete();
        $this->patch('/projects/CRM/ticket/CRM-2', ['labels' => [$other->id]])->assertSessionHasNoErrors();
        $this->assertSame(2, $story->labels()->withTrashed()->count()); // phục hồi nhãn là ticket có lại

        $epic->moveToTrash($this->pm);
        $cards = collect($this->props('tickets')['columns'])->flatMap(fn ($c) => $c['cards'])->keyBy('key');
        $this->assertNull($cards['CRM-3']['epic']);

        $say = fn (?WorkItemComment $to) => $story->comments()->create(['user_id' => $this->pm->id, 'body' => 'x', 'parent_id' => $to?->id]);
        $second = $say($first = $say(null));
        $third = $say($second);
        $first->delete();
        $this->assertSame([[$second->id, null], [$third->id, $second->id]], array_map(fn ($c) => [$c['id'], $c['parent_id']], $this->props('ticket/CRM-2')['comments']['items']));
    }

    /** L-34 */
    public function test_test_cases_stay_hidden_in_ticket_filters_and_exports()
    {
        $this->ticket(['type' => 'bug', 'severity' => 'major', 'test_case_id' => $this->cases[1]->id]);
        $csv = fn (): string => $this->get('/projects/CRM/tickets/export?format=csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('CRM_LOGIN_TC_001', $csv());
        $this->assertSame(['CRM_LOGIN_TC_001'], $this->props('tickets')['bugSources']['test_cases']);

        $this->actingAs($this->outsider());
        $this->assertStringNotContainsString('CRM_LOGIN_TC_001', $csv());
        $this->assertStringContainsString('CRM-1', $csv());
        $this->assertSame(['test_cases' => [], 'requirements' => []], $this->props('tickets')['bugSources']);
        $this->assertCount(count(TicketExporter::COLUMNS), str_getcsv(strtok($csv(), "\n") ?: ''));
    }

    /** L-35 */
    public function test_one_missing_item_does_not_stop_restoring_the_others()
    {
        $this->cases[1]->moveToTrash($this->pm);
        $this->post('/projects/CRM/trash/restore', ['items' => [['type' => 'test_case', 'id' => 99999], ['type' => 'test_case', 'id' => $this->cases[1]->id]]])->assertRedirect();
        $this->assertNotSoftDeleted($this->cases[1]);
    }

    /** L-37 */
    public function test_a_new_exit_criterion_never_takes_the_id_of_a_removed_one()
    {
        $data = ['name' => 'V1', 'status' => 'planned', 'scope' => []];
        $own = fn (string $id, string $text): array => ['id' => $id, 'on' => true, 'text' => $text];
        $this->post('/projects/CRM/plans', [...$data, 'criteria' => [...ExitCriteria::defaults(), $own('new', 'Ký biên bản')]])->assertSessionHasNoErrors();
        $milestone = Milestone::sole();
        $ids = fn (): array => array_values(array_diff(array_column($milestone->refresh()->criteria, 'id'), array_keys(ExitCriteria::DEFAULTS)));
        $this->assertSame(['c1'], $ids());

        // xoá c1, thêm tiêu chí khác: màn hình cũng đặt tạm là c1
        $milestone->forceFill(['verdicts' => ['c1' => ['status' => 'met']]])->save();
        $this->patch("/projects/CRM/plans/{$milestone->slug}", [...$data, 'criteria' => [...ExitCriteria::defaults()]])->assertSessionHasNoErrors();
        $this->patch("/projects/CRM/plans/{$milestone->slug}", [...$data, 'criteria' => [...ExitCriteria::defaults(), $own('c1', 'Tiêu chí khác')]])->assertSessionHasNoErrors();
        $this->assertSame(['c2'], $ids());
    }

    /** L-38 */
    public function test_blocked_rate_is_rounded_against_the_release()
    {
        $milestone = Milestone::create(['project_id' => $this->project->id, 'slug' => 'v1', 'name' => 'V1', 'status' => 'active']);
        $this->newRun([1 => 'pass', 2 => 'pass', 3 => 'blocked'], $milestone);
        $blocked = collect(ReleaseReport::build($this->project, $milestone)['criteria'])->firstWhere('id', 'blocked');
        $this->assertEquals(33.4, $blocked['value'] ?? $blocked['actual'] ?? null);
    }

    /** L-39 */
    public function test_a_copied_run_drops_a_trashed_milestone_and_a_cleared_result_drops_its_steps()
    {
        $milestone = Milestone::create(['project_id' => $this->project->id, 'slug' => 'v1', 'name' => 'V1', 'status' => 'active']);
        $run = $this->newRun([1 => 'fail'], $milestone);
        $milestone->moveToTrash($this->pm);
        $runs = app(TestRunService::class);
        $this->assertNull($runs->duplicate($run->refresh(), $this->pm)->milestone_id);
        $this->assertNull($runs->retest($run, $this->pm)->milestone_id);

        $result = $run->results()->sole();
        $runs->record($result, $this->pm, ['result' => 'fail', 'step_results' => ['1' => 'fail']]);
        $this->assertNotNull($result->refresh()->step_results);
        $runs->record($result, $this->pm, ['result' => null]);
        $this->assertNull($result->refresh()->step_results);
    }

    private function checklist(string $title, string $scope, string $item = 'Mở trang đăng nhập'): void
    {
        $content = <<<MD
            ## {$title} (1 mục · ~5 phút)

            **Scope:** {$scope}
            **Mã checklist:** `CL-smoke_20261014` — mã mục khi chạy = `CL-smoke_20261014-<số mục>`

            ### Nhóm: Trang đăng nhập

            | # | Trạng thái | Hạng mục kiểm tra | Kết quả kỳ vọng | Priority | REQ ID | TC ID liên quan | Execution ID |
            |---|---|---|---|---|---|---|---|
            | 1 | ☐ | {$item} | Có biểu mẫu | P1 | REQ-LOGIN-01 | CRM_LOGIN_TC_001 | — |
            MD;
        $this->post('/projects/CRM/imports', ['files' => [['path' => 'docs/checklists/login/web/checklist_smoke_20261014.md', 'content' => $content]]])->assertSessionHasNoErrors();
    }

    /** L-40 */
    public function test_checklist_title_and_scope_are_imported_scanned_and_undone()
    {
        $this->checklist('Đăng nhập — Checklist Smoke', 'Module `login` · Web');
        $c = Checklist::sole();
        [$title, $scope] = [$c->title, $c->scope];
        $this->checklist('Đăng nhập — Checklist Smoke', 'Module `login` · Web · Chrome');
        $this->assertNotSame($scope, $c->refresh()->scope);
        $second = IngestBatch::latest('id')->firstOrFail();

        $this->checklist('Đăng nhập — Checklist Smoke', 'Khoá AKIAABCDEFGHIJKLMNOP');
        $this->assertStringNotContainsString('AKIA', (string) $c->refresh()->scope);

        // lô sau đã sửa thì hoàn tác lô trước không được đè lên
        $this->checklist('Đăng nhập — Checklist Smoke', 'Module `login` · Web · Edge');
        $third = IngestBatch::where('status', 'applied')->latest('id')->firstOrFail();
        $this->post("/projects/CRM/imports/{$second->code}/revert");
        $this->assertStringContainsString('Edge', $c->refresh()->scope);
        $this->post("/projects/CRM/imports/{$third->code}/revert");
        $this->assertStringContainsString('Chrome', $c->refresh()->scope);
        $this->assertSame($title, $c->title);
    }

    /** L-41 */
    public function test_empty_text_from_an_agent_counts_as_left_blank()
    {
        $made = $this->mcp('tm_create_work_item', ['items' => [['type' => 'task', 'title' => 'Vẽ form', 'priority' => '', 'due_date' => '', 'assignee' => '']]]);
        $this->assertSame(1, $made['stats']['created'] ?? 0, (string) json_encode($made));
        $this->assertNull(WorkItem::sole()->priority);
    }

    /** L-42 */
    public function test_undoing_a_result_brings_back_the_version_and_the_time_it_took()
    {
        $run = $this->newRun([1 => null]);
        $result = $run->results()->sole();
        app(TestRunService::class)->record($result, $this->pm, ['result' => 'pass', 'duration' => 12]);
        $before = $result->refresh()->only(['result', 'test_case_version', 'duration_seconds']);
        $this->cases[1]->applyVersioned(['scenario' => 'Kịch bản mới'], 'web');

        $sent = $this->mcp('tm_report_result', ['run' => $run->key(), 'results' => [['tc_id' => 'CRM_LOGIN_TC_001', 'result' => 'fail', 'duration' => 99]]]);
        $this->assertNotEquals($before, $result->refresh()->only(array_keys($before)));
        $this->post("/projects/CRM/imports/{$sent['batch']}/revert")->assertRedirect();
        $this->assertEquals($before, $result->refresh()->only(array_keys($before)));
    }

    /** L-45: giải nén gói cũ đè lên bản mới, file migration của bản mới còn nằm lại */
    public function test_migrations_left_over_from_a_newer_version_are_ignored()
    {
        $all = SqlFile::known();
        $dir = sys_get_temp_dir().'/tm-known-'.uniqid();
        File::copyDirectory(database_path('migrations'), "{$dir}/migrations");
        File::put("{$dir}/migrations/2099_01_01_000001_newer.php", '<?php return new class extends Illuminate\Database\Migrations\Migration {};');

        try {
            $this->app->useDatabasePath($dir);
            $this->assertContains('2099_01_01_000001_newer', SqlFile::known());
            File::put("{$dir}/".SqlFile::MANIFEST, (string) json_encode($all));
            $this->assertSame($all, SqlFile::known());
        } finally {
            $this->app->useDatabasePath(base_path('database'));
            File::deleteDirectory($dir);
        }
    }

    /** L-50: WAMP đặt mặc định MyISAM, app phải tự ghi rõ InnoDB */
    public function test_mysql_tables_always_use_innodb(): void
    {
        $this->assertSame('InnoDB', config('database.connections.mysql.engine'));
        $this->assertSame('InnoDB', config('database.connections.mariadb.engine'));
    }
}
