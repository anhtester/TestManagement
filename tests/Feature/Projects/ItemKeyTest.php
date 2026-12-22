<?php

namespace Tests\Feature\Projects;

use App\Models\Project;
use App\Models\RunEnvironment;
use App\Models\TestCase as TestCaseModel;
use App\Models\TestResult;
use App\Models\User;
use App\TestRuns\TestRunService;
use App\WorkItems\WorkItemService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Mã làm định danh trên địa chỉ (người dùng yêu cầu 22-12-2026), thời gian chạy, lọc test case đã duyệt. */
class ItemKeyTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private Project $project;

    private User $qa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = $this->project();
        $this->qa = $this->member($this->project, ['qa']);
        $module = $this->project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập']);

        foreach (['001' => 'approved', '002' => 'draft'] as $n => $review) {
            TestCaseModel::create(['project_id' => $this->project->id, 'module_id' => $module->id, 'tc_id' => "CRM_LOGIN_TC_{$n}", 'platform' => 'web', 'scenario' => $n, 'review_status' => $review]);
        }
    }

    public function test_ticket_and_run_pages_use_their_key()
    {
        $ticket = app(WorkItemService::class)->create($this->project, $this->qa, ['type' => 'task', 'title' => 'Việc']);
        $run = app(TestRunService::class)->create($this->project, $this->qa, ['name' => 'Đợt 1', 'platform' => 'web'], TestCaseModel::pluck('id')->all());
        $this->actingAs($this->qa);

        $this->get('/projects/CRM/ticket/CRM-1')->assertOk()->assertInertia(fn ($p) => $p->where('ticket.key', 'CRM-1'));
        $this->get('/projects/CRM/ticket/1?tab=x')->assertRedirect('/projects/CRM/ticket/CRM-1?tab=x')->assertStatus(301);
        // địa chỉ cũ số nhiều vẫn mở được
        $this->get('/projects/CRM/tickets/1')->assertRedirect('/projects/CRM/ticket/CRM-1')->assertStatus(301);
        $this->get('/projects/CRM/tickets/CRM-1')->assertRedirect('/projects/CRM/ticket/CRM-1');
        $this->get('/projects/CRM/jobs/CRM-J9')->assertRedirect('/projects/CRM/job/CRM-J9');
        $this->get('/projects/CRM/run/CRM-R1')->assertOk();
        $this->get('/projects/CRM/runs/1')->assertRedirect('/projects/CRM/run/CRM-R1');
        $this->get('/projects/CRM/run/1')->assertRedirect('/projects/CRM/run/CRM-R1');
        // mã của loại khác hay dự án khác thì không có
        $this->get('/projects/CRM/ticket/CRM-R1')->assertNotFound();
        $this->get('/projects/CRM/tickets/BK-1')->assertNotFound();
        // thao tác gửi tới địa chỉ có mã, cũng như địa chỉ số cũ
        $this->patch('/projects/CRM/ticket/CRM-1', ['title' => 'Việc mới'])->assertRedirect();
        $this->assertSame('Việc mới', $ticket->refresh()->title);
        $this->post("/projects/CRM/ticket/{$ticket->number}/watch", ['watch' => false])->assertRedirect();
        $this->post('/projects/CRM/tickets', ['type' => 'task', 'title' => 'Hai'])->assertRedirect('/projects/CRM/ticket/CRM-2');
        $this->assertSame('CRM-R1', $run->key());
    }

    public function test_run_records_duration_and_can_pick_only_approved_cases()
    {
        $run = app(TestRunService::class)->create($this->project, $this->qa, ['name' => 'Đợt 1', 'platform' => 'web'], TestCaseModel::pluck('id')->all());
        $result = TestResult::query()->orderBy('id')->firstOrFail();
        $this->actingAs($this->qa)->patch("/projects/CRM/run/CRM-R1/results/{$result->id}", ['result' => 'pass', 'duration' => 95])->assertSessionHasNoErrors();
        $this->assertSame(95, $result->refresh()->duration_seconds);
        // bỏ chấm thì không còn thời gian
        $this->patch("/projects/CRM/run/CRM-R1/results/{$result->id}", ['result' => null])->assertSessionHasNoErrors();
        $this->assertNull($result->refresh()->duration_seconds);
        $this->patch("/projects/CRM/run/CRM-R1/results/{$result->id}", ['result' => 'fail', 'duration' => 30, 'actual' => 'Lỗi']);
        $this->get('/projects/CRM/run/CRM-R1')->assertInertia(fn ($p) => $p->where('run.duration', ['seconds' => 30, 'measured' => 1]));

        $keys = fn (string $query) => array_column($this->getJson("/projects/CRM/runs/cases?platform=web{$query}")->assertOk()->json('data'), 'key');
        $this->assertSame(['CRM_LOGIN_TC_001', 'CRM_LOGIN_TC_002'], $keys(''));
        $this->assertSame(['CRM_LOGIN_TC_001'], $keys('&review=approved'));
        $this->assertSame(1, $run->number);
    }

    public function test_run_configurations_are_listed_and_make_one_run_each()
    {
        $this->actingAs($this->qa);
        foreach ([['environment', 'Staging'], ['environment', 'UAT'], ['device', 'Chrome'], ['device', 'Safari']] as [$kind, $name]) {
            $this->post('/projects/CRM/run-environments', ['kind' => $kind, 'name' => $name])->assertSessionHasNoErrors();
        }
        // trùng tên cùng loại thì báo lỗi, khác loại thì được
        $this->post('/projects/CRM/run-environments', ['kind' => 'device', 'name' => 'Chrome'])->assertSessionHasErrors(['name' => 'Danh sách đã có `Chrome`. Tích mục đó ở trên, hoặc đặt tên khác, ví dụ `Chrome 2`.']);
        $this->get('/projects/CRM/runs/new')->assertInertia(fn ($p) => $p->has('environments', 4)->where('maxConfigs', 12));

        $cases = TestCaseModel::pluck('id')->all();
        $configs = [];
        foreach (['Staging', 'UAT'] as $env) {
            foreach (['Chrome', 'Safari'] as $device) {
                $configs[] = ['environment' => $env, 'device' => $device];
            }
        }
        $this->post('/projects/CRM/runs', ['name' => 'Hồi quy', 'platform' => 'web', 'build' => '1.2', 'test_cases' => $cases, 'configs' => $configs])
            ->assertRedirect('/projects/CRM/runs');
        $runs = $this->project->testRuns()->orderBy('number')->get();
        $this->assertSame(['Hồi quy · Staging · Chrome', 'Hồi quy · Staging · Safari', 'Hồi quy · UAT · Chrome', 'Hồi quy · UAT · Safari'], $runs->pluck('name')->all());
        $this->assertSame(['UAT', 'Safari', '1.2', 2], [$runs[3]->environment, $runs[3]->device, $runs[3]->build, $runs[3]->results()->count()]);
        // quá số tổ hợp cho phép
        $this->post('/projects/CRM/runs', ['name' => 'x', 'platform' => 'web', 'test_cases' => $cases, 'configs' => array_fill(0, 13, ['environment' => 'UAT'])])->assertSessionHasErrors('configs');

        // xoá khỏi danh sách: lần chạy đã tạo vẫn giữ chữ của nó
        $chrome = RunEnvironment::where('name', 'Chrome')->firstOrFail();
        $this->delete("/projects/CRM/run-environments/{$chrome->id}")->assertRedirect();
        $this->assertSame('Chrome', $runs[0]->refresh()->device);
        // người không tạo được lần chạy thì không sửa được danh sách
        $this->actingAs($this->member($this->project, ['developer']))->post('/projects/CRM/run-environments', ['kind' => 'device', 'name' => 'Edge'])->assertForbidden();
    }
}
