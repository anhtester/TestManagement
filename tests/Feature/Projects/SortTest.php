<?php

namespace Tests\Feature\Projects;

use App\Models\Project;
use App\Models\Requirement;
use App\Models\TestCase as TestCaseModel;
use App\Models\User;
use App\TestRuns\TestRunService;
use App\WorkItems\WorkItemService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Sắp xếp theo cột trên bảng web: ?sort=<cột>&dir=asc|desc. */
class SortTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private Project $project;

    private User $pm;

    private int $moduleId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = $this->project();
        $this->pm = $this->member($this->project, ['project_manager']);
        $this->moduleId = $this->project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập'])->id;
        $this->actingAs($this->pm);
    }

    /** @param  array<string, mixed>  $data */
    private function newCase(string $tcId, array $data = []): TestCaseModel
    {
        $case = new TestCaseModel(['project_id' => $this->project->id, 'module_id' => $this->moduleId]);
        $case->applyVersioned(['tc_id' => $tcId, 'platform' => 'web', 'scenario' => $tcId, ...$data], 'upload');

        return $case;
    }

    private function requirement(string $reqId): Requirement
    {
        $requirement = new Requirement(['project_id' => $this->project->id, 'module_id' => $this->moduleId]);
        $requirement->applyVersioned(['req_id' => $reqId, 'title' => $reqId], 'upload');

        return $requirement;
    }

    /** @return list<string> các giá trị của một trường, theo đúng thứ tự dòng trên trang */
    private function column(string $url, string $prop, string $field): array
    {
        $values = [];
        $this->get($url)->assertOk()->assertInertia(function (AssertableInertia $page) use ($prop, $field, &$values): void {
            $values = array_column(data_get($page->toArray(), "props.{$prop}.data"), $field);
        });

        return $values;
    }

    public function test_test_cases_sort_by_priority_rank_not_by_letter()
    {
        foreach (['1' => 'medium', '2' => 'critical', '3' => null, '4' => 'low', '5' => 'high'] as $n => $priority) {
            $this->newCase("CRM_LOGIN_TC_00{$n}", ['priority' => $priority]);
        }

        $url = '/projects/CRM/test-cases';
        $ids = fn (string $query) => array_map(fn (string $k) => (int) substr($k, -1), $this->column($url.$query, 'items', 'key'));

        $this->assertSame([2, 5, 1, 4, 3], $ids('?sort=priority&dir=desc'));
        $this->assertSame([3, 4, 1, 5, 2], $ids('?sort=priority&dir=asc'));
        $this->assertSame([5, 4, 3, 2, 1], $ids('?sort=item&dir=desc'));
        // cột lạ, hay không chọn gì: giữ thứ tự mặc định
        $this->assertSame([1, 2, 3, 4, 5], $ids('?sort=password&dir=desc'));
        $this->assertSame([1, 2, 3, 4, 5], $ids(''));
    }

    public function test_opening_a_case_goes_to_its_page_in_the_sorted_list()
    {
        foreach (range(1, 60) as $n) {
            $this->newCase(sprintf('CRM_LOGIN_TC_%03d', $n));
        }

        $this->get('/projects/CRM/test-cases?sort=item&dir=desc&open=CRM_LOGIN_TC_001')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('items.current_page', 2)
                ->where('items.prev_page_url', fn (string $link) => str_contains($link, 'sort=item') && str_contains($link, 'dir=desc')));
    }

    public function test_requirements_sort_by_number_of_test_cases_in_use()
    {
        [$none, $two, $one] = [$this->requirement('REQ-LOGIN-1'), $this->requirement('REQ-LOGIN-2'), $this->requirement('REQ-LOGIN-3')];
        $two->testCases()->attach([$this->newCase('CRM_LOGIN_TC_001')->id, $this->newCase('CRM_LOGIN_TC_002')->id]);
        $one->testCases()->attach($this->newCase('CRM_LOGIN_TC_003')->id);
        // Deprecated không tính là phủ
        $none->testCases()->attach($this->newCase('CRM_LOGIN_TC_004', ['is_deprecated' => true])->id);

        $this->assertSame(['REQ-LOGIN-2', 'REQ-LOGIN-3', 'REQ-LOGIN-1'], $this->column('/projects/CRM/requirements?sort=test_cases&dir=desc', 'items', 'key'));
    }

    public function test_ticket_list_sorts_and_keeps_empty_values_last()
    {
        $service = app(WorkItemService::class);
        $service->create($this->project, $this->pm, ['type' => 'task', 'title' => 'A', 'priority' => 'low', 'due_date' => '2026-12-30']);
        $service->create($this->project, $this->pm, ['type' => 'task', 'title' => 'B', 'priority' => 'critical', 'assignee_id' => $this->pm->id]);
        $service->create($this->project, $this->pm, ['type' => 'task', 'title' => 'C', 'due_date' => '2026-12-25']);

        $titles = fn (string $query) => $this->column('/projects/CRM/tickets/list'.$query, 'items', 'title');

        $this->assertSame(['B', 'A', 'C'], $titles('?sort=priority&dir=desc'));
        $this->assertSame(['C', 'A', 'B'], $titles('?sort=due&dir=asc'));
        $this->assertSame(['A', 'C', 'B'], $titles('?sort=due&dir=desc'));
        $this->assertSame(['B', 'C', 'A'], $titles('?sort=assignee&dir=asc'));
        $this->assertSame(['C', 'B', 'A'], $titles(''));
    }

    public function test_runs_can_be_listed_oldest_first()
    {
        $case = $this->newCase('CRM_LOGIN_TC_001');

        foreach (['Một', 'Hai'] as $name) {
            app(TestRunService::class)->create($this->project, $this->pm, ['name' => $name, 'platform' => 'web'], [$case->id]);
        }

        $this->assertSame(['Hai', 'Một'], $this->column('/projects/CRM/runs', 'runs', 'name'));
        $this->assertSame(['Một', 'Hai'], $this->column('/projects/CRM/runs?sort=run&dir=asc', 'runs', 'name'));
    }

    public function test_every_sortable_column_of_every_list_works()
    {
        $this->newCase('CRM_LOGIN_TC_001');
        $lists = [
            '/projects/CRM/test-cases' => ['item', 'priority', 'platform', 'automation'],
            '/projects/CRM/requirements' => ['item', 'status', 'test_cases'],
            '/projects/CRM/requirements/ambiguities' => ['item', 'status', 'level', 'assignee'],
            '/projects/CRM/requirements/risks' => ['item'],
            '/projects/CRM/requirements/documents' => ['item', 'module', 'updated_at'],
            '/projects/CRM/tickets/list' => ['ticket', 'status', 'assignee', 'priority', 'due'],
            '/projects/CRM/runs' => ['run', 'status', 'platform', 'date'],
            '/projects/CRM/automation' => ['run', 'flaky', 'platform', 'duration', 'date'],
            '/projects/CRM/automation/cases' => ['case', 'kind', 'last', 'priority', 'platform'],
            '/projects/CRM/automation/github' => ['run', 'result', 'date'],
            '/projects/CRM/jobs' => ['job', 'status', 'agent', 'created'],
            '/projects/CRM/jobs/activity' => ['time', 'agent'],
            '/projects/CRM/imports' => ['time', 'file', 'status'],
            '/projects/CRM/audit' => ['time', 'actor', 'group', 'action'],
        ];

        foreach ($lists as $url => $columns) {
            foreach ($columns as $column) {
                foreach (['asc', 'desc'] as $dir) {
                    $this->assertSame(200, $this->get("{$url}?sort={$column}&dir={$dir}")->status(), "{$url} {$column} {$dir}");
                }
            }
        }
    }
}
