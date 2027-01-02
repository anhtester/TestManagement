<?php

namespace Tests\Feature\Projects;

use App\Enums\TestOutcome;
use App\Export\BugMarkdown;
use App\Export\MarkdownExport;
use App\Export\ProjectExporter;
use App\Ingest\ImportFiles;
use App\Ingest\IngestService;
use App\Models\BugDetail;
use App\Models\Label;
use App\Models\Milestone;
use App\Models\Module;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\SavedFilter;
use App\Models\TestCase as TestCaseModel;
use App\Models\TestResult;
use App\Models\TicketStatus;
use App\Models\User;
use App\Models\WorkItem;
use App\Reports\TestSelection;
use App\Reports\Traceability;
use App\TestRuns\TestRunService;
use App\WorkItems\WorkItemService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;
use ZipArchive;

/** Lỗi tính năng tìm thấy ở đợt rà 03-01-2027 (docs/BUGS.md). */
class FeatureReviewTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private Project $project;

    private User $pm;

    private Module $login;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->project = $this->project();
        $this->pm = $this->member($this->project, ['project_manager']);
        $this->login = $this->project->modules()->create(['prefix' => 'LOGIN', 'name' => 'Đăng nhập', 'folder' => 'login']);
    }

    /** @param  array<string, mixed>  $data */
    private function case(int $n, array $data = [], ?Module $module = null): TestCaseModel
    {
        $module ??= $this->login;
        $case = new TestCaseModel(['project_id' => $this->project->id, 'module_id' => $module->id]);
        $case->applyVersioned(['tc_id' => "CRM_{$module->prefix}_TC_00{$n}", 'platform' => 'web', 'scenario' => "Kịch bản {$n}", 'steps' => '1. Mở<br>2. Bấm', 'expected_result' => '1. Hiện<br>2. Vào', ...$data], 'upload');

        return $case;
    }

    /** @param  array<string, mixed>  $data */
    private function ticket(array $data = []): WorkItem
    {
        return app(WorkItemService::class)->create($this->project, $this->pm, ['type' => 'bug', 'title' => 'Không lưu được', ...$data]);
    }

    private function judged(TestCaseModel $case): TestResult
    {
        $run = app(TestRunService::class)->create($this->project, $this->pm, ['name' => 'Smoke', 'platform' => 'web'], [$case->id]);

        return $run->results()->sole();
    }

    private function url(TestResult $r): string
    {
        return "/projects/CRM/run/{$r->run->number}/results/{$r->id}";
    }

    public function test_deleting_a_ticket_type_does_not_trap_the_filtered_page_in_a_redirect_loop()
    {
        $this->actingAs($this->pm)->post('/projects/CRM/ticket-types', ['name' => 'Cải tiến', 'description' => null, 'icon' => 'lightbulb', 'color' => 'blue'])->assertSessionHasNoErrors();
        $type = $this->project->ticketTypes()->sole();
        $this->post('/projects/CRM/saved-filters', ['name' => 'Chỉ loại', 'filters' => ['type' => $type->key]])->assertSessionHasNoErrors();
        $this->post('/projects/CRM/saved-filters', ['name' => 'Gấp', 'filters' => ['type' => $type->key, 'priority' => 'high']])->assertSessionHasNoErrors();
        $list = url("/projects/CRM/tickets/list?type={$type->key}");
        $this->from($list)->delete("/projects/CRM/ticket-types/{$type->id}")->assertRedirect($list);

        $this->from($list)->get($list)->assertRedirect(url('/projects/CRM/tickets/list'));
        $this->assertSame([['priority' => 'high']], SavedFilter::query()->get()->pluck('filters')->all());
    }

    public function test_recording_the_same_result_after_the_test_case_changed_counts_as_a_new_run()
    {
        $case = $this->case(1);
        $r = $this->judged($case);
        $this->actingAs($this->pm)->patch($this->url($r), ['result' => 'pass'])->assertSessionHasNoErrors();
        $first = $r->fresh();
        $this->travel(1)->hours();

        // chưa đổi gì thì bấm lại không tính là chạy lại
        $this->patch($this->url($r), ['result' => 'pass']);
        $this->assertEquals($first->executed_at, $r->fresh()->executed_at);

        $case->applyVersioned(['scenario' => 'Kịch bản mới'], 'web', $this->pm);
        $this->patch($this->url($r), ['result' => 'pass'])->assertSessionHasNoErrors();
        $this->assertSame([2, true], [$r->fresh()->test_case_version, $r->fresh()->executed_at->gt($first->executed_at)]);
    }

    public function test_passing_after_a_fail_clears_the_failed_step_marks()
    {
        $r = $this->judged($this->case(1));
        $this->actingAs($this->pm)->patch($this->url($r), ['result' => 'fail', 'failed_step' => '2', 'actual' => 'Lỗi', 'step_results' => ['1' => 'pass', '2' => 'fail']])->assertSessionHasNoErrors();
        $this->patch($this->url($r), ['result' => 'pass', 'step_results' => ['1' => 'pass', '2' => 'fail']])->assertSessionHasNoErrors();

        $this->assertSame([TestOutcome::Pass, ['1' => 'pass']], [$r->fresh()->result, array_map(strval(...), $r->fresh()->step_results)]);
    }

    public function test_renaming_a_run_keeps_it_in_a_milestone_that_is_in_the_trash()
    {
        $milestone = Milestone::create(['project_id' => $this->project->id, 'slug' => 'r1', 'name' => 'R1', 'status' => 'planned']);
        $run = app(TestRunService::class)->create($this->project, $this->pm, ['name' => 'Smoke', 'platform' => 'web', 'milestone_id' => $milestone->id], [$this->case(1)->id]);
        $milestone->moveToTrash($this->pm);
        $seen = $this->actingAs($this->pm)->get("/projects/CRM/run/{$run->key()}")->inertiaProps('run.marks') ?? [];
        $this->patch("/projects/CRM/run/{$run->number}", ['name' => 'Smoke 2', 'seen' => $seen ?: ['name' => md5((string) json_encode('Smoke'))], 'changed' => ['name']])->assertSessionHasNoErrors();

        $this->assertSame(['Smoke 2', $milestone->id], [$run->fresh()->name, $run->fresh()->milestone_id]);
        // đổi sang mốc không dùng được thì vẫn chặn
        $this->patch("/projects/CRM/run/{$run->number}", ['name' => 'Smoke 2', 'milestone_id' => 999])->assertSessionHasErrors('milestone_id');
    }

    public function test_labels_that_differ_only_by_accents_are_different()
    {
        $this->actingAs($this->pm)->post('/projects/CRM/labels', ['name' => 'Bán hàng', 'color' => 'red'])->assertSessionHasNoErrors();
        $this->post('/projects/CRM/labels', ['name' => 'Bàn hàng', 'color' => 'red'])->assertSessionHasNoErrors();
        $this->post('/projects/CRM/labels', ['name' => 'bán HÀNG', 'color' => 'red'])->assertSessionHasErrors('name');
        $old = Label::named($this->project->id, 'Bán hàng');
        $this->delete("/projects/CRM/labels/{$old->id}");
        $this->post('/projects/CRM/labels', ['name' => 'Ban hang', 'color' => 'red'])->assertSessionHasNoErrors();
        $this->assertNotNull(Label::onlyTrashed()->find($old->id), 'nhãn khác dấu ở thùng rác không bị xoá mất');

        foreach (['Máy thật', 'May that'] as $name) {
            $this->post('/projects/CRM/run-environments', ['kind' => 'device', 'name' => $name])->assertSessionHasNoErrors();
        }
        $this->post('/projects/CRM/run-environments', ['kind' => 'device', 'name' => 'máy thật'])->assertSessionHasErrors('name');
    }

    public function test_bugs_reopened_by_removing_a_done_column_lose_their_old_resolution()
    {
        $this->actingAs($this->pm)->post('/projects/CRM/ticket-statuses', ['name' => 'Đã huỷ', 'color' => 'red', 'category' => 'done'])->assertSessionHasNoErrors();
        $column = TicketStatus::query()->where('project_id', $this->project->id)->where('name', 'Đã huỷ')->sole();
        $closed = $this->ticket();
        $this->patch("/projects/CRM/ticket/{$closed->number}", ['status' => $column->key, 'resolution' => 'not_a_bug'])->assertSessionHasNoErrors();
        $open = $this->ticket(['title' => 'Đang làm']);
        BugDetail::query()->where('work_item_id', $open->id)->update(['resolution' => 'fixed']);
        $this->assertSame('not_a_bug', $closed->bug()->sole()->resolution?->value);

        $this->delete("/projects/CRM/ticket-statuses/{$column->id}", ['move_to' => 'todo'])->assertSessionHasNoErrors();
        $this->assertSame([null, null, 'fixed'], [$closed->fresh()->resolved_at, $closed->bug()->sole()->resolution, $open->bug()->sole()->resolution?->value]);
    }

    public function test_bugs_created_in_the_same_second_each_get_their_own_exported_file()
    {
        $this->freezeTime();
        $bugs = array_map(fn (int $n): WorkItem => $this->ticket(['title' => "Lỗi {$n}", 'module_id' => $this->login->id]), [1, 2, 3]);
        $zip = new ZipArchive;
        $zip->open((new ProjectExporter($this->project->fresh()))->zip($this->pm)->getFile()->getPathname());
        $files = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            str_contains($name, '/BUG_') && $files[$name] = (string) $zip->getFromName($name);
        }

        $this->assertCount(3, $files);
        $plan = app(IngestService::class)->preview($this->project, $this->pm, array_map(fn (string $path, string $content) => ImportFiles::document(['path' => $path, 'content' => $content]), array_keys($files), $files));
        $this->assertSame([3, 0], [array_sum(array_column(array_column($plan, 'stats'), 'unchanged')), array_sum(array_column(array_column($plan, 'stats'), 'created'))], (string) json_encode($plan));
        $this->assertCount(3, $bugs);

        // bug tạo một mình trong một giây giữ nguyên tên theo hợp đồng của repo skills
        $this->travel(1)->minutes();
        $alone = $this->ticket(['module_id' => $this->login->id]);
        $this->assertSame('BUG_login_'.$alone->created_at->getTimestamp(), BugMarkdown::code($alone->fresh()));
    }

    public function test_headings_inside_bug_text_survive_export_and_import()
    {
        $text = "Mở đầu\n\n## Môi trường\nChrome\n\n## Expected Result\nkhông phải mục thật\n\n\\## đã có gạch chéo";
        $bug = $this->ticket(['description' => $text, 'steps' => "## Bước\n1. Mở"]);
        $zip = new ZipArchive;
        $zip->open((new ProjectExporter($this->project->fresh()))->zip($this->pm)->getFile()->getPathname());
        $name = collect(range(0, $zip->numFiles - 1))->map(fn (int $i): string => (string) $zip->getNameIndex($i))->first(fn (string $n): bool => str_contains($n, '/BUG_'));
        $entry = ImportFiles::document(['path' => $name, 'content' => (string) $zip->getFromName($name)])->bugs[0]['attributes'];

        $this->assertSame([$text, "## Bước\n1. Mở", null], [$entry['description'], $entry['steps'], $entry['expected']]);
        $this->assertSame($text, $bug->fresh()->description);
    }

    public function test_a_story_keeps_requirements_of_other_modules_after_export_and_import()
    {
        $auth = $this->project->modules()->create(['prefix' => 'AUTH', 'name' => 'Xác thực', 'folder' => 'auth']);
        $story = $this->ticket(['type' => 'story', 'title' => 'Vào hệ thống']);
        $story->forceFill(['external_code' => 'STORY-LOGIN-01'])->save();
        $req = fn (Module $m, string $id, ?int $storyId): Requirement => tap(new Requirement(['project_id' => $this->project->id, 'module_id' => $m->id]), fn (Requirement $r) => $r->applyVersioned(['req_id' => $id, 'title' => $id, 'status' => 'active', 'story_id' => $storyId], 'upload'));
        $req($auth, 'REQ-AUTH-01', $story->id);
        $req($this->login, 'REQ-LOGIN-01', null);
        $files = (new MarkdownExport($this->project))->requirements(Requirement::query()->with('story')->get(), whole: true);

        // nhập cả dự án một lần như gói zip của nút Xuất cả dự án
        app(IngestService::class)->apply($this->project, $this->pm, array_map(fn (string $path, string $content) => ImportFiles::document(['path' => $path, 'content' => $content]), array_keys($files), $files));

        $this->assertSame(['REQ-AUTH-01' => $story->id, 'REQ-LOGIN-01' => null], Requirement::query()->orderBy('req_id')->pluck('story_id', 'req_id')->all());
    }

    public function test_every_group_code_and_name_round_trips()
    {
        $groups = [['A', 'Giao diện'], ['A', null], ['G12', 'Nhóm lớn'], ['smoke', 'Khói'], [null, '2 bước xác thực'], [null, 'Vòng 2 lại'], [null, 'Nhóm Web - chung'], [null, 'Thường'], [null, null]];

        foreach ($groups as $n => [$code, $name]) {
            $this->case($n + 1, ['group_code' => $code, 'group_name' => $name]);
        }

        $files = (new MarkdownExport($this->project))->testCases(TestCaseModel::query()->with('module')->orderBy('id')->get());
        $rows = collect(ImportFiles::document(['path' => (string) array_key_first($files), 'content' => (string) reset($files)])->testCases)->sortBy('key')->values();
        $this->assertSame($groups, $rows->map(fn (array $r): array => [$r['attributes']['group_code'], $r['attributes']['group_name']])->all());
    }

    public function test_test_selection_keeps_seconds_and_tells_missing_cases_from_other_platforms()
    {
        foreach ([1, 2, 3] as $n) {
            $case = $this->case($n, ['req_ids' => ["REQ-LOGIN-0{$n}"]]);
            $run = app(TestRunService::class)->create($this->project, $this->pm, ['name' => 'R', 'platform' => 'web'], [$case->id]);
            $run->results()->update(['result' => 'pass', 'executed_at' => now(), 'duration_seconds' => 2]);
        }
        $this->case(4, ['req_ids' => ['REQ-LOGIN-04'], 'platform' => 'mobile']);
        $this->case(5, ['req_ids' => ['REQ-LOGIN-05'], 'tags' => ['@Deprecated'], 'is_deprecated' => true]);

        // 2 giây mỗi test case, quỹ 0,05 phút (3 giây) chỉ đủ một
        $r = TestSelection::build($this->project, [], [], ['LOGIN'], 'web', 0.05);
        $this->assertSame([1, 2, 0.03], [count($r['picked']), count($r['skipped']), $r['picked'][0]['minutes']]);

        $r = TestSelection::build($this->project, [], ['REQ-LOGIN-01', 'REQ-LOGIN-04', 'REQ-LOGIN-05'], [], 'web', null);
        $this->assertSame([['REQ-LOGIN-05'], ['REQ-LOGIN-04']], [$r['no_case'], $r['other_platform']]);
    }

    public function test_the_short_coverage_count_matches_the_traceability_table()
    {
        foreach (['REQ-LOGIN-01' => 'active', 'REQ-LOGIN-02' => 'active', 'REQ-LOGIN-03' => 'deprecated', 'REQ-LOGIN-04' => 'unverified', 'REQ-LOGIN-10' => 'deprecated'] as $id => $status) {
            (new Requirement(['project_id' => $this->project->id, 'module_id' => $this->login->id]))->applyVersioned(['req_id' => $id, 'title' => $id, 'status' => $status], 'upload');
        }
        $link = fn (string $req, TestCaseModel $case) => DB::table('requirement_test_case')->insert(['requirement_id' => Requirement::query()->where('req_id', $req)->value('id'), 'test_case_id' => $case->id]);
        $link('REQ-LOGIN-01', $this->case(1));
        $link('REQ-LOGIN-02', $this->case(2, ['tags' => ['@Deprecated'], 'is_deprecated' => true]));
        $link('REQ-LOGIN-10', $this->case(3));

        $rows = array_filter(Traceability::requirements($this->project, [$this->login->id]), fn (array $r): bool => $r['coverage'] !== 'excluded');
        $missing = array_values(array_column(array_filter($rows, fn (array $r): bool => $r['test_cases'] === []), 'key'));
        $this->assertSame(['total' => count($rows), 'covered' => count($rows) - count($missing), 'missing' => $missing], Traceability::covered($this->project, [$this->login->id]));
        $this->assertSame(['total' => 3, 'covered' => 2, 'missing' => ['REQ-LOGIN-02']], Traceability::covered($this->project, [$this->login->id]));
    }
}
