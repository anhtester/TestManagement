<?php

namespace Tests\Feature\Projects;

use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\BugRetest;
use App\Models\PendingUpload;
use App\Models\Project;
use App\Models\TestCase as TestCaseModel;
use App\Models\TestResult;
use App\Models\TestRun;
use App\Models\User;
use App\Models\WorkItem;
use App\Queries\LatestResults;
use App\Queries\ProgressQuery;
use App\TestRuns\TestRunService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Lần chạy test, chấm kết quả, evidence, bug từ kết quả Fail, retest (docs/PLAN.md mục 4, hạng mục 6, 7, 10). */
class RunTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private Project $project;

    private User $qa;

    /** @var list<TestCaseModel> */
    private array $cases = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->project = $this->project();
        $this->qa = $this->member($this->project, ['qa']);
        $module = $this->project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập']);

        foreach ([1, 2, 3, 4] as $n) {
            $case = new TestCaseModel(['project_id' => $this->project->id, 'module_id' => $module->id]);
            $case->applyVersioned(['tc_id' => "CRM_LOGIN_TC_00{$n}", 'platform' => $n === 4 ? 'api' : 'web', 'scenario' => "Kịch bản {$n}", 'steps' => '1. Mở<br>2. Bấm', 'expected_result' => '1. Hiện<br>2. Vào', 'priority' => 'high'], 'upload');
            $this->cases[] = $case;
        }
    }

    /** @param  list<int>  $cases  số thứ tự test case, từ 0 */
    private function newRun(array $cases = [0, 1, 2]): TestRun
    {
        return app(TestRunService::class)->create($this->project, $this->qa, ['name' => 'Smoke', 'platform' => 'web', 'environment' => 'https://example.test'], array_map(fn (int $i) => $this->cases[$i]->id, $cases));
    }

    private function resultOf(TestRun $run, int $case): TestResult
    {
        return $run->results()->where('test_case_id', $this->cases[$case]->id)->sole();
    }

    public function test_run_is_created_assigned_and_numbered()
    {
        $tester = $this->member($this->project, ['qa']);
        $ids = [$this->cases[0]->id, $this->cases[1]->id];
        $this->actingAs($this->qa)->post('/projects/CRM/runs', ['name' => 'Smoke', 'platform' => 'web', 'test_cases' => $ids, 'assignee_id' => $tester->id])->assertRedirect('/projects/CRM/run/CRM-R1');
        $this->assertSame([2, 2], [TestResult::count(), TestResult::where('assignee_id', $tester->id)->count()]);
        $this->assertSame(['run_assigned', 2], [$tester->notifications()->sole()->data['kind'], $tester->notifications()->sole()->data['count']]);
        $this->actingAs($tester)->getJson('/notifications')->assertJsonPath('data.items.0.url', '/projects/CRM/run/CRM-R1');

        // khác nền tảng, hoặc của dự án khác: không nhận
        $this->actingAs($this->qa)->post('/projects/CRM/runs', ['name' => 'x', 'platform' => 'web', 'test_cases' => [$this->cases[3]->id]])->assertSessionHasErrors('test_cases');
        $this->post('/projects/CRM/runs', ['name' => 'x', 'platform' => 'web', 'test_cases' => $ids])->assertRedirect('/projects/CRM/run/CRM-R2');

        $this->post('/projects/CRM/run/CRM-R2/cases', ['test_cases' => [$this->cases[2]->id, $ids[0]]])->assertSessionHasNoErrors();
        $this->assertSame(3, TestRun::where('number', 2)->sole()->results()->count()); // có rồi thì không thêm trùng
        $run = TestRun::where('number', 2)->sole();
        $this->getJson("/projects/CRM/history/test_run/{$run->id}")->assertJsonPath('data.0.event', 'run_cases_added')
            ->assertJsonPath('data.0.changes.attributes.test_cases', [$this->cases[2]->tc_id]); // Lịch sử ghi test case nào được thêm
        $this->getJson('/projects/CRM/runs/cases?platform=web&exclude='.TestRun::where('number', 1)->value('id'))->assertJsonPath('data.0.key', 'CRM_LOGIN_TC_003')->assertJsonCount(1, 'data');
    }

    public function test_only_people_who_manage_runs_can_write()
    {
        $run = $this->newRun();
        $dev = $this->member($this->project, ['developer']);
        $outsider = User::factory()->create();
        $result = $this->resultOf($run, 0);

        $this->actingAs($outsider)->get('/projects/CRM/runs')->assertForbidden();
        $this->actingAs($dev)->get('/projects/CRM/runs')->assertOk();
        $this->get('/projects/CRM/run/CRM-R1?open=CRM_LOGIN_TC_001')->assertOk();
        $this->get('/projects/CRM/runs/new')->assertForbidden();

        foreach ([['patch', "results/{$result->id}", ['result' => 'pass']], ['post', 'status', ['status' => 'done']], ['post', 'retest', []], ['post', "results/{$result->id}/evidence", ['name' => 'a.png', 'size' => 1]], ['delete', '', []]] as [$method, $path, $data]) {
            $this->{$method}(rtrim("/projects/CRM/run/CRM-R1/{$path}", '/'), $data)->assertForbidden();
        }

        $this->assertNull($result->refresh()->result);
    }

    public function test_recording_keeps_history_and_a_finished_run_is_closed()
    {
        $run = $this->newRun();
        $result = $this->resultOf($run, 0);
        $url = "/projects/CRM/run/CRM-R1/results/{$result->id}";
        $this->actingAs($this->qa)->patch($url, ['result' => 'fail', 'failed_step' => '2', 'actual' => 'Trang trắng', 'step_results' => ['1' => 'pass', '2' => 'fail']])->assertSessionHasNoErrors();
        $result->refresh();
        $this->assertSame(['fail', '2', $this->qa->id, 1], [$result->result->value, $result->failed_step, $result->executed_by, $result->test_case_version]);
        $this->assertNotNull($run->refresh()->started_at);

        // chấm lại thành Pass: bước fail không còn, kết quả cũ còn trong lịch sử
        $this->patch($url, ['result' => 'pass', 'failed_step' => '2', 'actual' => 'x'])->assertSessionHasNoErrors();
        $this->assertSame(['pass', null, null], [$result->refresh()->result->value, $result->failed_step, $result->actual]);
        $history = $this->getJson("/projects/CRM/history/test_run/{$run->id}")->assertOk()->json('data');
        $this->assertSame(['result_recorded', 'result_recorded'], array_column(array_slice($history, 0, 2), 'event'));
        $this->assertSame('fail', $history[0]['changes']['old']['result']);
        $this->get('/projects/CRM/audit')->assertForbidden();

        $this->patch($url, ['result' => 'maybe'])->assertSessionHasErrors('result');
        $this->patch($url, ['result' => 'fail', 'note' => 'AKIAABCDEFGHIJKLMNOP'])->assertSessionHasErrors('note');
        $this->delete($url)->assertSessionHasErrors('result'); // đã chấm thì không bỏ ra được

        $this->post('/projects/CRM/run/CRM-R1/status', ['status' => 'done'])->assertSessionHasNoErrors();
        $this->patch($url, ['result' => 'fail'])->assertStatus(409);
        $this->post('/projects/CRM/run/CRM-R1/status', ['status' => 'open']);
        $this->patch($url, ['result' => null])->assertSessionHasNoErrors();
        $this->assertSame([null, null], [$result->refresh()->result, $result->executed_at]);
    }

    public function test_retest_run_takes_failed_and_blocked_cases()
    {
        $run = $this->newRun();
        $this->actingAs($this->qa)->post('/projects/CRM/run/CRM-R1/retest')->assertSessionHasErrors('run');

        foreach (['fail', 'blocked', 'pass'] as $i => $outcome) {
            app(TestRunService::class)->record($this->resultOf($run, $i), $this->qa, ['result' => $outcome]);
        }

        $this->post('/projects/CRM/run/CRM-R1/retest')->assertRedirect('/projects/CRM/run/CRM-R2');
        $again = TestRun::where('number', 2)->sole();
        $this->assertSame([$run->id, 'https://example.test'], [$again->retest_of_id, $again->environment]);
        $this->assertEqualsCanonicalizing([$this->cases[0]->id, $this->cases[1]->id], $again->results()->pluck('test_case_id')->all());
    }

    public function test_evidence_arrives_in_chunks_and_is_checked_at_the_end()
    {
        $run = $this->newRun();
        $result = $this->resultOf($run, 0);
        $start = fn (string $name, int $size) => $this->actingAs($this->qa)->postJson("/projects/CRM/run/CRM-R1/results/{$result->id}/evidence", ['name' => $name, 'size' => $size]);
        $put = fn (string $url, string $body) => $this->call('PUT', $url, server: ['HTTP_ACCEPT' => 'application/json'], content: $body);
        $image = UploadedFile::fake()->image('a.png', 60, 40);
        $png = (string) file_get_contents($image->getRealPath());
        $half = intdiv(strlen($png), 2);

        $url = $start('ảnh lỗi.png', strlen($png))->assertOk()->json('url');
        $put("{$url}&offset=0", substr($png, 0, $half))->assertOk()->assertJson(['done' => false, 'received' => $half]);
        $put("{$url}&offset=0", $png)->assertStatus(409);                                   // sai chỗ: báo đã nhận tới đâu
        $put(str_replace('signature=', 'signature=0', $url), 'x')->assertForbidden();        // chữ ký sai
        $put("{$url}&offset={$half}", substr($png, $half))->assertOk()->assertJson(['done' => true]);

        $file = Attachment::sole();
        $this->assertSame(['ảnh lỗi.png', 'image/png', $this->qa->id], [$file->original_name, $file->mime, $file->uploaded_by]);
        $this->assertSame([0, []], [PendingUpload::count(), Storage::disk('local')->files('incoming')]);
        $this->get($file->url($this->project))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertSame(1, AuditLog::where('event', 'evidence_added')->count());

        // file chạy được, quá lớn, thừa byte, đội lốt ảnh: không file nào lọt
        $start('a.exe', 10)->assertJsonValidationErrors('name');
        $start('a.mp4', 101 * 1024 * 1024)->assertJsonValidationErrors('size');
        $put($start('a.txt', 3)->json('url'), 'dài hơn đã khai')->assertStatus(422);
        $put($start('a.png', 20)->json('url'), str_pad('MZ', 20, 'x'))->assertStatus(422);
        $this->assertSame([1, 0, []], [Attachment::count(), PendingUpload::count(), Storage::disk('local')->files('incoming')]);

        // lần chạy vào thùng rác thì evidence cũng đóng lại; phục hồi là mở được
        $this->delete('/projects/CRM/run/CRM-R1');
        $this->get($file->url($this->project))->assertNotFound();
        $this->post("/projects/CRM/trash/test_run/{$run->id}/restore")->assertRedirect();
        $this->get($file->url($this->project))->assertOk();

        $this->travel(3)->hours();
        $put($url, 'x')->assertNotFound(); // link dùng xong là hết
        $start('b.txt', 5);
        $this->travel(3)->hours();
        $this->artisan('trash:purge')->assertSuccessful();
        $this->assertSame(0, PendingUpload::count());
    }

    public function test_failed_result_becomes_a_bug_and_retests_drive_its_status()
    {
        $run = $this->newRun();
        $result = $this->resultOf($run, 0);
        app(TestRunService::class)->record($result, $this->qa, ['result' => 'fail', 'failed_step' => '2']);
        $this->actingAs($this->qa)->post('/projects/CRM/tickets', [
            'type' => 'bug', 'title' => 'Đăng nhập ra trang trắng', 'severity' => 'major', 'test_result_id' => $result->id, 'steps' => '1. Mở', 'expected' => 'Vào', 'actual' => 'Trắng', 'environment' => 'Chrome',
        ])->assertSessionHasNoErrors();
        $bug = WorkItem::sole();
        $this->assertSame([$this->cases[0]->id, $run->id, 'major', $this->cases[0]->module_id], [$bug->bug->test_case_id, $bug->bug->test_run_id, $bug->bug->severity->value, $bug->module_id]);
        $this->get('/projects/CRM/run/CRM-R1?open=CRM_LOGIN_TC_001')->assertInertia(fn ($p) => $p->where('item.bugs.0.key', 'CRM-1')->where('item.bugs.0.from_here', true));
        $this->get('/projects/CRM/ticket/CRM-1')->assertInertia(fn ($p) => $p->where('bug.test_case.key', 'CRM_LOGIN_TC_001')->where('bug.run.key', 'CRM-R1'));

        // kết quả của dự án khác không gắn vào được
        $this->patch('/projects/CRM/ticket/CRM-1', ['test_result_id' => 999])->assertSessionHasErrors('test_result_id');

        $retest = fn (string $outcome) => $this->post('/projects/CRM/ticket/CRM-1/retests', ['result' => $outcome, 'build' => '1.2']);
        $retest('fixed')->assertSessionHasNoErrors();
        $this->assertSame(['done', 'fixed'], [$bug->refresh()->status, $bug->bug->resolution->value]);
        $retest('not_fixed');
        $bug = WorkItem::sole();
        $this->assertSame(['todo', null], [$bug->status, $bug->bug->resolution]);
        $retest('cannot_verify');
        $this->assertSame(['todo', 3], [$bug->refresh()->status, BugRetest::count()]);

        // Developer được giao bug: ghi được kết luận, không retest, không sửa mức ảnh hưởng
        $dev = $this->member($this->project, ['developer']);
        $bug->update(['assignee_id' => $dev->id]);
        $this->actingAs($dev)->post('/projects/CRM/ticket/CRM-1/retests', ['result' => 'fixed'])->assertForbidden();
        $this->patch('/projects/CRM/ticket/CRM-1', ['severity' => 'trivial'])->assertForbidden();
        $this->patch('/projects/CRM/ticket/CRM-1', ['resolution' => 'cannot_reproduce'])->assertSessionHasNoErrors();
        $this->assertSame('cannot_reproduce', $bug->bug()->sole()->resolution->value);
    }

    public function test_progress_uses_the_latest_run_not_the_latest_import()
    {
        $service = app(TestRunService::class);
        $new = $this->newRun([0, 1]);
        $service->record($this->resultOf($new, 0), $this->qa, ['result' => 'pass']);
        $service->record($this->resultOf($new, 1), $this->qa, ['result' => 'fail']);
        // báo cáo cũ nhập sau
        $old = $this->newRun([0]);
        $service->record($this->resultOf($old, 0), $this->qa, ['result' => 'fail'], ['source' => 'import', 'executed_at' => now()->subMonth()]);

        $this->assertSame('pass', LatestResults::for($this->project)[$this->cases[0]->id]->result);
        $counts = ProgressQuery::cases($this->project)['total'];
        $this->assertSame([1, 1, 2, 4], [$counts['pass'], $counts['fail'], $counts['untested'], $counts['total']]);

        // lần chạy trong thùng rác không tính
        $new->moveToTrash($this->qa);
        $this->assertSame('fail', LatestResults::for($this->project)[$this->cases[0]->id]->result);
        $this->actingAs($this->qa)->get('/dashboard')->assertInertia(fn ($p) => $p->where('projects.0.cases.fail', 1)->where('projects.0.open_runs', 1));
        $this->get('/projects/CRM')->assertInertia(fn ($p) => $p->where('progress.total.fail', 1)->has('progress.runs', 1));
        $this->getJson('/search?q=smoke')->assertJsonPath('data.test_run.items.0.key', 'CRM-R2');
    }
}
