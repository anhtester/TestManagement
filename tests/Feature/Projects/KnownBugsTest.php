<?php

namespace Tests\Feature\Projects;

use App\Ingest\PullService;
use App\Models\Attachment;
use App\Models\BugRetest;
use App\Models\IngestBatch;
use App\Models\Milestone;
use App\Models\Module;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\TestCase as TestCaseModel;
use App\Models\TestResult;
use App\Models\TestRun;
use App\Models\User;
use App\Models\WorkItem;
use App\Planning\ExitCriteria;
use App\Reports\DefectTrends;
use App\TestRuns\TestRunService;
use App\WorkItems\WorkItemService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use ReflectionMethod;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;
use ZipArchive;

/** Lỗi trong docs/BUGS.md đã sửa thì không quay lại. Mỗi test ghi mã lỗi; lỗi thuộc riêng một phần thì test nằm ở file của phần đó. */
class KnownBugsTest extends TestCase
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
        Storage::fake('local');
        $this->project = $this->project();
        $this->pm = $this->member($this->project, ['project_manager']);
        $this->module = $this->project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập', 'folder' => 'login']);

        foreach ([1, 2, 3] as $n) {
            $this->cases[$n] = $this->makeCase($this->module, "CRM_LOGIN_TC_00{$n}");
        }

        $this->actingAs($this->pm);
    }

    private function makeCase(Module $module, string $id): TestCaseModel
    {
        $case = new TestCaseModel(['project_id' => $module->project_id, 'module_id' => $module->id]);
        $case->applyVersioned(['tc_id' => $id, 'platform' => 'web', 'scenario' => "Kịch bản {$id}", 'priority' => 'high'], 'upload');

        return $case;
    }

    /** @param  list<int>  $cases */
    private function newRun(array $cases, string $name = 'Smoke'): TestRun
    {
        return app(TestRunService::class)->create($this->project, $this->pm, ['name' => $name, 'platform' => 'web'], array_map(fn ($n) => $this->cases[$n]->id, $cases));
    }

    private function rowOf(TestRun $run, int $case): TestResult
    {
        return $run->results()->where('test_case_id', $this->cases[$case]->id)->sole();
    }

    /** @param  array<string, mixed>  $data */
    private function ticket(array $data): WorkItem
    {
        return app(WorkItemService::class)->create($this->project, $this->pm, ['title' => 'x', ...($data['type'] === 'bug' ? ['severity' => 'major'] : []), ...$data]);
    }

    /** @return array<string, string> file trong .zip xuất cả dự án */
    private function zip(): array
    {
        $zip = new ZipArchive;
        $zip->open($this->get('/projects/CRM/export.zip')->assertOk()->baseResponse->getFile()->getPathname());
        $files = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $files[$zip->getNameIndex($i)] = $zip->getFromIndex($i);
        }

        $zip->close();

        return $files;
    }

    /** @param  array<string, string>  $files */
    private function import(array $files): TestResponse
    {
        $files = array_filter($files, fn ($path) => str_starts_with($path, 'docs/'), ARRAY_FILTER_USE_KEY);

        return $this->post('/projects/CRM/imports', ['files' => array_map(fn ($path, $content) => ['path' => $path, 'content' => $content], array_keys($files), $files)])->assertSessionHasNoErrors();
    }

    /** Dự án trống cùng mã CRM, như ở một hệ thống khác */
    private function emptyProject(): Project
    {
        $this->project->update(['code' => 'OLD']);
        $empty = $this->project();
        $this->pm = $this->member($empty, ['project_manager']);
        $this->actingAs($this->pm);

        return $empty;
    }

    /** @return array<string, string> */
    private function stories(string $title): array
    {
        return ['docs/requirements/login/REQUIREMENTS_LOGIN_SUMMARY.md' => "# Đặc tả Yêu cầu — Module Đăng nhập (`LOGIN`)\n\n## Danh sách User Story\n\n| Mã Story | Tên Story |\n|---|---|\n| STORY-LOGIN-01 | {$title} |\n"];
    }

    /** L-01 */
    public function test_an_exported_project_never_overwrites_a_run_of_the_target_that_only_shares_its_number()
    {
        $runs = app(TestRunService::class);
        $runs->record($this->rowOf($this->newRun([1], 'Bên cũ'), 1), $this->pm, ['result' => 'pass']);
        $files = $this->zip();

        $target = $this->emptyProject();
        $case = $this->makeCase($target->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập', 'folder' => 'login']), 'CRM_LOGIN_TC_001');
        $this->travel(2)->days();
        $mine = $runs->create($target, $this->pm, ['name' => 'Lần của tôi', 'platform' => 'web'], [$case->id]);
        $runs->record($mine->results()->sole(), $this->pm, ['result' => 'fail', 'failed_step' => '1']);

        $this->import($files);
        $this->assertSame(['Lần của tôi', 'fail'], [$mine->refresh()->name, $mine->results()->sole()->result->value]);
        $this->assertSame(2, $target->testRuns()->count());
    }

    /** L-02 */
    public function test_two_modules_sharing_a_folder_are_both_exported()
    {
        $this->makeCase($this->project->modules()->create(['prefix' => 'REG', 'name' => 'Đăng ký', 'folder' => 'login']), 'CRM_REG_TC_001');
        $all = implode("\n", $this->zip());

        $this->assertStringContainsString('| CRM_LOGIN_TC_001 |', $all);
        $this->assertStringContainsString('| CRM_REG_TC_001 |', $all);
    }

    /** L-03 */
    public function test_the_last_admin_and_the_only_project_manager_cannot_delete_their_account()
    {
        $admin = $this->admin();
        $this->actingAs($admin)->delete('/settings/profile', ['password' => 'password'])->assertSessionHasErrors('account');
        $this->actingAs($this->pm)->delete('/settings/profile', ['password' => 'password'])->assertSessionHasErrors(['account' => __('settings.delete.last_manager', ['projects' => 'CRM'])]);
        $this->assertModelExists($admin);

        // có người thay rồi thì xoá được
        $this->member($this->project, ['project_manager']);
        $this->delete('/settings/profile', ['password' => 'password'])->assertSessionHasNoErrors();
        $this->assertModelMissing($this->pm);
        $this->admin();
        $this->actingAs($admin)->delete('/settings/profile', ['password' => 'password'])->assertSessionHasNoErrors();
        $this->assertModelMissing($admin);
    }

    /** L-07 */
    public function test_an_exported_project_keeps_open_runs_and_how_bugs_were_closed()
    {
        $run = $this->newRun([1, 2]);
        $result = $this->rowOf($run, 1);
        app(TestRunService::class)->record($result, $this->pm, ['result' => 'fail', 'failed_step' => '1']);
        $bug = $this->ticket(['type' => 'bug', 'title' => 'Lỗi A', 'test_result_id' => $result->id, 'platform' => 'web', 'test_case_id' => $this->cases[1]->id]);
        app(WorkItemService::class)->update($bug, $this->pm, ['status' => 'done', 'resolution' => 'not_a_bug']);
        $files = $this->zip();

        $target = $this->emptyProject();
        $this->import($files);
        $copy = $target->workItems()->where('type', 'bug')->sole();
        $run = $target->testRuns()->sole();
        $this->assertNotNull($copy->bug->test_result_id);
        $this->assertSame('not_a_bug', $copy->bug->resolution?->value);
        $this->assertNotSame('done', $run->status);
        $this->assertSame(['fail', null], $run->results()->orderBy('test_case_id')->get()->map(fn (TestResult $r) => $r->result?->value)->all()); // TC thứ hai vẫn là chưa chạy

        // nhập lại lần nữa thì không đổi gì
        $before = [$target->workItems()->count(), $target->testRuns()->count(), IngestBatch::count()];
        $this->import($files);
        $this->assertSame($before, [$target->workItems()->count(), $target->testRuns()->count(), IngestBatch::count()]);
    }

    /** L-08 */
    public function test_editing_only_the_note_keeps_who_tested_and_when()
    {
        $runs = app(TestRunService::class);
        $result = $this->rowOf($this->newRun([1]), 1);
        $runs->record($result, $this->pm, ['result' => 'fail', 'failed_step' => '1']);
        $at = $result->refresh()->executed_at->toIso8601String();
        $this->travel(2)->hours();

        $runs->record($result, $this->member($this->project, ['qa']), ['note' => 'sửa chính tả']);
        $result->refresh();
        $this->assertSame([$at, $this->pm->id, 'sửa chính tả'], [$result->executed_at->toIso8601String(), $result->executed_by, $result->note]);
    }

    /** L-09 */
    public function test_undoing_an_import_keeps_a_story_title_edited_afterwards()
    {
        $this->import($this->stories('A'));
        $this->import($this->stories('B'));
        $story = WorkItem::where('external_code', 'STORY-LOGIN-01')->sole();
        $this->assertSame('B', $story->title);
        app(WorkItemService::class)->update($story, $this->pm, ['title' => 'C']);

        $this->post('/projects/CRM/imports/'.IngestBatch::latest('id')->first()->code.'/revert');
        $this->assertSame('C', $story->refresh()->title);
    }

    /** L-10 */
    public function test_someone_removed_from_the_project_cannot_restore_what_they_trashed()
    {
        $qa = $this->member($this->project, ['qa']);
        $this->cases[1]->moveToTrash($qa);
        $this->delete("/projects/CRM/members/{$qa->id}");
        $this->assertSame(0, DB::table('model_has_roles')->where('model_id', $qa->id)->count());

        $this->actingAs($qa->fresh())->post("/projects/CRM/trash/test_case/{$this->cases[1]->id}/restore")->assertForbidden();
        $this->post('/projects/CRM/trash/restore', ['items' => [['type' => 'test_case', 'id' => $this->cases[1]->id]]])->assertForbidden();
        $this->assertSoftDeleted($this->cases[1]);
    }

    /** L-11 */
    public function test_a_requirement_added_on_the_web_goes_to_the_file_of_its_module()
    {
        $old = new Requirement(['project_id' => $this->project->id, 'module_id' => $this->module->id]);
        $old->applyVersioned(['req_id' => 'REQ-LOGIN-01', 'title' => 'a', 'platforms' => ['web']], 'upload');
        $old->forceFill(['source_file' => 'docs/requirements/login/web/tai_lieu.md'])->save();
        $new = new Requirement(['project_id' => $this->project->id, 'module_id' => $this->module->id]);
        $new->applyVersioned(['req_id' => 'REQ-LOGIN-02', 'title' => 'b', 'platforms' => ['web']], 'web');

        $file = (new ReflectionMethod(PullService::class, 'fileOf'))->invoke(app(PullService::class), $this->project, 'requirement', $new->fresh());
        $this->assertSame('docs/requirements/login/web/tai_lieu.md', $file);
    }

    /** L-14 */
    public function test_a_developer_cannot_open_a_bug_that_is_already_closed()
    {
        $this->actingAs($this->member($this->project, ['developer']));
        $this->post('/projects/CRM/tickets', ['type' => 'bug', 'title' => 'x', 'severity' => 'major', 'status' => 'done'])->assertForbidden();
        $this->post('/projects/CRM/tickets', ['type' => 'bug', 'title' => 'x', 'severity' => 'major'])->assertSessionHasNoErrors();
        $this->assertSame(1, WorkItem::count());
    }

    /** L-15 */
    public function test_a_secret_in_a_story_title_is_blocked()
    {
        $this->import($this->stories('Dùng ghp_'.str_repeat('aB3dE6gH9', 4).' để vào'));
        $this->assertSame(0, WorkItem::where('title', 'like', '%ghp_%')->count());
    }

    /** L-16 */
    public function test_dates_and_months_follow_the_team_timezone()
    {
        $this->travelTo('2026-11-30 20:00:00'); // 03:00 ngày 01-12 ở Việt Nam
        $bug = $this->ticket(['type' => 'bug']);
        $bug->bug->update(['found_on' => null]);
        $this->post("/projects/CRM/ticket/CRM-{$bug->number}/retests", ['result' => 'not_fixed'])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-01', BugRetest::sole()->retested_on->format('Y-m-d'));

        $this->travelTo('2026-12-10 03:00:00');
        $this->assertSame('2026-12', collect(DefectTrends::monthly($this->project, 3))->firstWhere('found', 1)['month']);
        // bấm vào cột của tháng thì danh sách ra đúng số đó
        $this->get('/projects/CRM/tickets/list?found=2026-12')->assertInertia(fn ($p) => $p->has('items.data', 1));
        $this->get('/projects/CRM/tickets/list?found=2026-11')->assertInertia(fn ($p) => $p->has('items.data', 0));
    }

    /** L-17 */
    public function test_a_page_past_the_end_shows_the_last_page()
    {
        foreach (range(1, 3) as $_) {
            $this->ticket(['type' => 'task']);
        }

        $this->newRun([1]);
        $this->get('/projects/CRM/tickets/list?page=9')->assertInertia(fn ($p) => $p->has('items.data', 3));
        $this->get('/projects/CRM/runs?page=9')->assertInertia(fn ($p) => $p->has('runs.data', 1));
    }

    /** L-18 */
    public function test_duplicating_a_run_does_not_assign_people_who_left()
    {
        [$gone, $qa] = [$this->member($this->project, ['qa']), $this->member($this->project, ['qa'])];
        $run = $this->newRun([1, 2]);
        $this->rowOf($run, 1)->update(['assignee_id' => $gone->id]);
        $this->rowOf($run, 2)->update(['assignee_id' => $qa->id]);
        $this->delete("/projects/CRM/members/{$gone->id}");

        $copy = app(TestRunService::class)->duplicate($run, $this->pm);
        $this->assertSame([null, $qa->id], [$this->rowOf($copy, 1)->assignee_id, $this->rowOf($copy, 2)->assignee_id]);
        $this->assertSame([0, 1], [$gone->notifications()->count(), $qa->notifications()->count()]);
    }

    /** L-19: MySQL tự sắp lại khoá của cột JSON nên so nguyên văn thì lúc nào cũng khác */
    public function test_saving_the_same_milestone_twice_changes_nothing()
    {
        $token = $this->postJson('/projects/CRM/tokens', ['name' => 'A', 'agent' => 'codex', 'write' => true, 'days' => 30])->json('token');
        $save = function () use ($token): string {
            $this->app['auth']->forgetGuards();
            $text = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'tm_save_milestone', 'arguments' => ['milestone' => 'r1', 'name' => 'R1', 'scope' => [['module' => 'LOGIN', 'platform' => 'web']]]]],
                ['Accept' => 'application/json, text/event-stream', 'Authorization' => "Bearer {$token}"])->json('result.content.0.text');

            return json_decode($text, true)['status'];
        };

        $this->assertSame(['applied', 'unchanged'], [$save(), $save()]);
    }

    /** L-20 */
    public function test_purging_a_ticket_removes_its_attachments()
    {
        $ticket = $this->ticket(['type' => 'task']);
        $file = (new Attachment)->forceFill(['project_id' => $this->project->id, 'attachable_type' => WorkItem::class, 'attachable_id' => $ticket->id, 'original_name' => 'a.png', 'path' => 'x/a.png', 'mime' => 'image/png', 'size' => 1]);
        $file->save();
        Storage::disk('local')->put('x/a.png', 'x');
        $file->delete(); // đã vào thùng rác trước ticket

        $ticket->purge();
        $this->assertSame(0, Attachment::withTrashed()->count());
    }

    /** L-24 */
    public function test_searching_the_board_and_backlog_finds_epics()
    {
        $epic = $this->ticket(['type' => 'epic', 'title' => 'Người dùng — Release 1.0']);
        $this->ticket(['type' => 'story', 'title' => 'Đăng nhập', 'parent_id' => $epic->id]);
        $board = fn (string $query): array => collect($this->get("/projects/CRM/tickets{$query}")->assertOk()->viewData('page')['props']['columns'])
            ->flatMap(fn ($c) => array_column($c['cards'], 'title'))->all();
        $backlog = fn (string $query): array => array_column($this->get("/projects/CRM/tickets/backlog{$query}")->assertOk()->viewData('page')['props']['cards'], 'title');

        foreach ([$board, $backlog] as $titles) {
            $this->assertSame(['Người dùng — Release 1.0'], $titles('?q='.urlencode('release nguoi dung')));
            $this->assertSame(['Đăng nhập'], $titles('')); // không tìm thì vẫn không hiện Epic
            $this->assertSame([], $titles('?type=story&q=release'));
        }
    }

    /** L-25 */
    public function test_every_search_box_matches_words_in_any_order()
    {
        $this->cases[1]->forceFill(['scenario' => 'Đăng nhập bằng mật khẩu đúng', 'tags' => ['@Smoke']])->save();
        $junit = '<?xml version="1.0"?><testsuites><testsuite name="Login" timestamp="2026-12-20T01:00:00"><testcase name="CRM_LOGIN_TC_001 - Đăng nhập đúng mật khẩu" classname="LoginTest"/>'
            .'<testcase name="CRM_LOGIN_TC_002 - Thoát" classname="LoginTest"/></testsuite></testsuites>';
        $this->post('/projects/CRM/automation', ['file' => UploadedFile::fake()->createWithContent('results.xml', $junit)])->assertSessionHasNoErrors();
        $this->post('/projects/CRM/requirements/documents', ['title' => 'Quy trình', 'module' => null, 'content' => 'Mở trang rồi đăng nhập bằng mật khẩu.'])->assertSessionHasNoErrors();
        $this->post('/projects/CRM/requirements/documents', ['title' => 'Khác', 'module' => null, 'content' => 'Không liên quan 100%.'])->assertSessionHasNoErrors();

        $results = fn (string $q): array => array_column($this->get('/projects/CRM/automation/CRM-A1?q='.urlencode($q))->assertOk()->viewData('page')['props']['results']['data'], 'key');
        $documents = fn (string $q): array => array_column($this->get('/projects/CRM/requirements/documents?q='.urlencode($q))->assertOk()->viewData('page')['props']['items']['data'], 'title');
        $picker = fn (string $q): array => array_column($this->getJson('/projects/CRM/runs/cases?platform=web&q='.urlencode($q))->assertOk()->json('data'), 'key');

        $this->assertSame(['CRM_LOGIN_TC_001'], $results('khẩu Đăng'));
        $this->assertSame([], $results('khẩu thoát'));
        $this->assertSame(['Quy trình'], $documents('khẩu trang'));
        $this->assertSame(['Quy trình'], $documents('quy khẩu')); // một từ ở tên, một từ ở nội dung
        $this->assertSame(['Khác'], $documents('100%'));
        $this->assertSame(['CRM_LOGIN_TC_001'], $picker('@smoke dang nhap')); // ô ghi "Mã, kịch bản, tag"

        if (DB::getDriverName() === 'mysql') {
            $this->assertSame(['CRM_LOGIN_TC_001'], $results('dang mat khau'));
            $this->assertSame(['Quy trình'], $documents('DANG khau'));
        }
    }

    /** L-26 */
    public function test_audit_search_finds_everything_the_rows_show()
    {
        $token = $this->postJson('/projects/CRM/tokens', ['name' => 'Máy của Lan', 'agent' => 'codex', 'write' => true, 'days' => 30])->assertSuccessful();
        $this->post('/projects/CRM/plans', ['name' => 'Bản tháng mười', 'status' => 'planned', 'scope' => [], 'criteria' => ExitCriteria::defaults()])->assertSessionHasNoErrors();
        $subjects = fn (string $q): array => array_values(array_unique(array_column($this->get('/projects/CRM/audit?q='.urlencode($q))->assertOk()->viewData('page')['props']['logs']['data'], 'subject')));

        $this->assertSame(['Máy của Lan'], $subjects('lan máy'));
        $this->assertSame([Milestone::sole()->key()], $subjects('mười tháng'));
        // tên người làm và mã đối tượng trong cùng một câu tìm
        $this->assertSame(['Máy của Lan'], $subjects("{$this->pm->email} lan token_created"));
        $this->assertSame([], $subjects('token_created mười'));
    }
}
