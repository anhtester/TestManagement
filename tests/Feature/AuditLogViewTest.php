<?php

namespace Tests\Feature;

use App\Enums\Platform;
use App\Models\AuditLog;
use App\Models\Project;
use App\Models\TestCase as TestCaseModel;
use App\Models\User;
use App\Support\AuditTrail;
use App\Support\Csv;
use App\Support\Translations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Màn xem audit log: lọc, xuất CSV, lịch sử từng mục (docs/PLAN.md mục 9.1, 9.2). */
class AuditLogViewTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private function makeTestCase(Project $project, string $id): TestCaseModel
    {
        $module = $project->modules()->firstOrCreate(['prefix' => 'LOGIN'], ['name' => 'Đăng nhập']);
        $tc = new TestCaseModel(['project_id' => $project->id, 'module_id' => $module->id]);
        $tc->applyVersioned(['tc_id' => $id, 'platform' => Platform::Web, 'scenario' => 'Đăng nhập đúng', 'steps' => '1. Mở trang'], 'upload');

        return $tc;
    }

    /** @return list<array<string, mixed>> */
    private function rows(User $user, string $url): array
    {
        return $this->actingAs($user)->get($url)->assertOk()->viewData('page')['props']['logs']['data'];
    }

    public function test_filters_by_actor_group_and_event()
    {
        $project = $this->project();
        $pm = $this->member($project, ['project_manager']);
        $other = $this->member($project, ['project_manager']);
        $this->actingAs($pm)->patch('/projects/CRM', ['name' => 'Tên A']);
        $this->actingAs($other)->patch('/projects/CRM', ['name' => 'Tên B']);

        $rows = $this->rows($pm, "/projects/CRM/audit?causer={$pm->id}");
        $this->assertSame([$pm->name], array_values(array_unique(array_map(fn ($r) => $r['causer']['name'], $rows))));

        $rows = $this->rows($pm, '/projects/CRM/audit?log=project&event=updated');
        $this->assertCount(2, $rows);
        $this->assertSame(['CRM', 'CRM'], array_column($rows, 'subject'));

        // dòng do hệ thống ghi, không gắn tài khoản
        foreach ($this->rows($pm, '/projects/CRM/audit?causer=system') as $row) {
            $this->assertNull($row['causer']);
        }

        $this->actingAs($pm)->getJson('/projects/CRM/audit?event=drop_table')->assertJsonValidationErrors('event');
        $this->actingAs($pm)->getJson('/projects/CRM/audit?from=21-12-2026')->assertJsonValidationErrors('from');
    }

    public function test_day_filter_follows_the_timezone_of_the_viewer()
    {
        $project = $this->project();
        $pm = $this->member($project, ['project_manager']);

        // 20:00 ngày 20 theo UTC = 03:00 ngày 21 ở Việt Nam
        $this->travelTo('2026-12-20 20:00:00');
        $this->actingAs($pm)->patch('/projects/CRM', ['name' => 'Đổi lúc 3 giờ sáng']);
        $this->travelTo('2026-12-25 00:00:00');

        $base = '/projects/CRM/audit?log=project&event=updated';
        $vn = '&tz=Asia/Ho_Chi_Minh';
        $this->assertCount(1, $this->rows($pm, "{$base}&from=2026-12-21&to=2026-12-21{$vn}"));
        $this->assertCount(0, $this->rows($pm, "{$base}&from=2026-12-20&to=2026-12-20{$vn}"));
        $this->assertCount(1, $this->rows($pm, "{$base}&from=2026-12-20&to=2026-12-20&tz=UTC"));
    }

    public function test_search_finds_an_item_by_its_id_and_a_person_by_email()
    {
        $project = $this->project();
        $pm = $this->member($project, ['project_manager']);
        $this->makeTestCase($project, 'CRM_LOGIN_TC_001');
        $trashed = $this->makeTestCase($project, 'CRM_LOGIN_TC_002');
        $trashed->moveToTrash($pm);

        $rows = $this->rows($pm, '/projects/CRM/audit?q=LOGIN_TC_002');
        $this->assertNotEmpty($rows);
        $this->assertSame(['CRM_LOGIN_TC_002'], array_values(array_unique(array_column($rows, 'subject'))));

        $this->actingAs($pm)->patch('/projects/CRM', ['name' => 'Tên mới']);
        $this->assertNotEmpty($this->rows($pm, '/projects/CRM/audit?q='.urlencode($pm->email)));
    }

    public function test_export_respects_filters_scope_and_permission()
    {
        $project = $this->project();
        $secret = $this->project('SECRET');
        $pm = $this->member($project, ['project_manager']);
        $qa = $this->member($project, ['qa']);
        $this->actingAs($pm)->patch('/projects/CRM', ['name' => 'Đổi tên']);
        $secret->update(['name' => 'Không được lộ']);

        $csv = $this->actingAs($pm)->get('/projects/CRM/audit/export?log=project')->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('Đổi tên', $csv);
        $this->assertStringContainsString($pm->email, $csv);
        $this->assertStringNotContainsString('SECRET', $csv);
        $this->assertStringNotContainsString('audit.', $csv); // không sót khoá chưa dịch

        // việc xuất cũng nằm trong nhật ký của project
        $this->assertDatabaseHas('activity_log', ['log_name' => 'audit', 'event' => 'exported', 'causer_id' => $pm->id, 'subject_id' => $project->id]);

        $this->actingAs($qa)->get('/projects/CRM/audit/export')->assertForbidden();
        $this->actingAs($pm)->get('/admin/audit/export')->assertForbidden();
        $this->actingAs($this->admin())->get('/admin/audit/export')->assertOk();
    }

    private function entry(int $daysOld, string $log = 'project', string $event = 'updated'): AuditLog
    {
        $entry = activity($log)->event($event)->log($event);
        $this->assertInstanceOf(AuditLog::class, $entry);
        DB::table('activity_log')->where('id', $entry->id)->update(['created_at' => now()->subDays($daysOld)]);

        return $entry;
    }

    public function test_admin_deletes_entries_up_to_a_date_and_the_deletion_is_recorded()
    {
        $admin = $this->admin();
        [$old, $recent] = [$this->entry(100), $this->entry(10)];
        $day = now()->subDays(90)->toDateString();

        // hộp thoại hiện đúng số dòng sẽ mất
        $this->actingAs($admin)->getJson("/admin/audit/clearable?before={$day}")->assertOk()->assertExactJson(['data' => 1]);
        $this->getJson('/admin/audit/clearable?before='.now()->subDays(101)->toDateString())->assertExactJson(['data' => 0]);

        $this->delete('/admin/audit', ['before' => $day, 'sort' => 'time', 'dir' => 'asc'])
            ->assertRedirect('/admin/audit?'.http_build_query(['tz' => config('app.timezone'), 'sort' => 'time', 'dir' => 'asc']));
        $this->assertDatabaseMissing('activity_log', ['id' => $old->id]);
        $this->assertDatabaseHas('activity_log', ['id' => $recent->id]);
        $mark = AuditLog::query()->where('event', 'audit_cleared')->sole();
        $this->assertSame([$admin->id, 1, $day], [$mark->causer_id, $mark->properties['rows'], $mark->properties['before']]);

        // xoá tất cả cũng không xoá được dấu vết của những lần xoá
        $this->delete('/admin/audit', ['all' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(['audit_cleared', 'audit_cleared'], AuditLog::query()->orderBy('id')->pluck('event')->all());
        $this->delete('/admin/audit', ['all' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(2, AuditLog::query()->count()); // không còn gì để xoá thì không ghi thêm
    }

    public function test_the_chosen_day_is_included_in_the_timezone_of_the_admin()
    {
        $entry = $this->entry(0);
        // 23:30 ngày 10 ở Việt Nam, và 00:30 ngày 11 (vẫn là ngày 10 theo UTC)
        DB::table('activity_log')->where('id', $entry->id)->update(['created_at' => '2026-12-10 16:30:00']);
        $next = $this->entry(0);
        DB::table('activity_log')->where('id', $next->id)->update(['created_at' => '2026-12-10 17:30:00']);

        $this->actingAs($this->admin())->delete('/admin/audit', ['before' => '2026-12-10', 'tz' => 'Asia/Ho_Chi_Minh'])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('activity_log', ['id' => $entry->id]);
        $this->assertDatabaseHas('activity_log', ['id' => $next->id]);
    }

    public function test_deleting_entries_stays_inside_the_filters()
    {
        [$project, $login] = [$this->entry(100), $this->entry(100, 'auth', 'login')];

        $this->actingAs($this->admin())->getJson('/admin/audit/clearable?all=1&log=auth')->assertExactJson(['data' => 1]);
        $this->delete('/admin/audit', ['all' => '1', 'log' => 'auth'])->assertSessionHasNoErrors();
        $this->assertSame([$project->id], AuditLog::query()->whereKey([$project->id, $login->id])->pluck('id')->all());
        $this->assertSame(['log' => 'auth'], AuditLog::query()->where('event', 'audit_cleared')->sole()->properties['filters']);
    }

    public function test_only_admin_deletes_entries_and_must_say_what()
    {
        $project = $this->project();
        $pm = $this->member($project, ['project_manager']);
        $entry = $this->entry(100);

        $this->actingAs($pm)->delete('/admin/audit', ['all' => '1'])->assertForbidden();
        $this->actingAs($pm)->getJson('/admin/audit/clearable?all=1')->assertForbidden();
        $this->actingAs($this->admin())->delete('/admin/audit')->assertSessionHasErrors('before');
        $this->delete('/admin/audit', ['before' => ''])->assertSessionHasErrors('before');
        $this->delete('/admin/audit', ['before' => '10-12-2026'])->assertSessionHasErrors('before');
        $this->delete('/admin/audit', ['before' => '2026-12-10', 'all' => '1'])->assertSessionHasErrors('before');
        $this->delete('/admin/audit', ['all' => '1', 'log' => 'khong_co'])->assertSessionHasErrors('log');
        $this->assertDatabaseHas('activity_log', ['id' => $entry->id]);
    }

    public function test_csv_cells_never_become_spreadsheet_formulas()
    {
        $this->assertSame("'=HYPERLINK(\"x\")", Csv::safe('=HYPERLINK("x")'));
        $this->assertSame("'+1", Csv::safe('+1'));
        $this->assertSame("'@SUM(A1)", Csv::safe('@SUM(A1)'));
        $this->assertSame('CRM-12', Csv::safe('CRM-12'));
    }

    public function test_every_member_sees_item_history_without_ip_or_email()
    {
        $project = $this->project();
        $dev = $this->member($project, ['developer']);
        $qa = $this->member($project, ['qa']);
        $tc = $this->makeTestCase($project, 'CRM_LOGIN_TC_001');
        $this->actingAs($qa);
        $tc->moveToTrash($qa);

        $response = $this->actingAs($dev)->getJson("/projects/CRM/history/test_case/{$tc->id}")->assertOk();
        $this->assertSame('deleted', $response->json('data.0.event'));
        $this->assertSame($qa->name, $response->json('data.0.causer'));
        $this->assertStringNotContainsString($qa->email, $response->getContent());
        $this->assertStringNotContainsString('127.0.0.1', $response->getContent());

        $this->actingAs(User::factory()->create())->getJson("/projects/CRM/history/test_case/{$tc->id}")->assertForbidden();
        $this->actingAs($dev)->getJson("/projects/CRM/history/user/{$qa->id}")->assertNotFound();

        // không xem được mục của project khác qua đường dẫn project mình
        $other = $this->makeTestCase($this->project('ERP'), 'ERP_LOGIN_TC_001');
        $this->actingAs($dev)->getJson("/projects/CRM/history/test_case/{$other->id}")->assertNotFound();
    }

    public function test_history_is_gone_after_permanent_deletion()
    {
        $project = $this->project();
        $qa = $this->member($project, ['qa']);
        $tc = $this->makeTestCase($project, 'CRM_LOGIN_TC_001');
        $tc->moveToTrash($qa);
        $tc->purge();

        $this->actingAs($qa)->getJson("/projects/CRM/history/test_case/{$tc->id}")->assertStatus(410);
    }

    public function test_every_group_and_event_has_a_translation()
    {
        foreach (['vi', 'en'] as $locale) {
            $dict = Translations::for($locale);

            foreach (AuditTrail::EVENTS as $log => $events) {
                $this->assertArrayHasKey("audit.log.{$log}", $dict);

                foreach ($events as $event) {
                    $this->assertArrayHasKey("audit.event.{$event}", $dict);
                }
            }
        }
    }

    public function test_recorded_events_are_all_in_the_filter_list()
    {
        $project = $this->project();
        $pm = $this->member($project, ['project_manager']);
        $tc = $this->makeTestCase($project, 'CRM_LOGIN_TC_001');
        $tc->moveToTrash($pm);
        $this->actingAs($pm)->post("/projects/CRM/trash/test_case/{$tc->id}/restore")->assertRedirect();
        $this->actingAs($pm)->get('/projects/CRM/audit/export')->assertOk();

        foreach (AuditLog::query()->get() as $log) {
            $this->assertContains($log->event, AuditTrail::EVENTS[$log->log_name] ?? [], "{$log->log_name}.{$log->event}");
        }
    }

    public function test_rows_carry_path_ip_device_role_and_group_counts()
    {
        $project = $this->project();
        $pm = $this->member($project, ['project_manager']);
        $chrome = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/159.0.0.0 Safari/537.36';
        $this->actingAs($pm)->withHeader('User-Agent', $chrome)->patch('/projects/CRM?secret=1', ['name' => 'Tên mới']);

        $props = $this->get('/projects/CRM/audit?log=project&event=updated')->viewData('page')['props'];
        $row = $props['logs']['data'][0];
        $this->assertSame(['PATCH /projects/CRM', '127.0.0.1'], [$row['request'], $row['ip']]);
        $this->assertSame(['type' => 'desktop', 'system' => 'Windows 10/11', 'browser' => 'Chrome 159'], $row['device']);
        $this->assertSame([__('roles.project_manager')], $row['causer']['roles']);

        // số ở từng phân hệ không phụ thuộc phân hệ đang chọn, nhưng theo các bộ lọc khác
        $this->assertSame(1, $props['counts']->project);
        $this->assertGreaterThan(1, array_sum((array) $this->get('/projects/CRM/audit?log=project')->viewData('page')['props']['counts']));
    }

    public function test_secret_codes_in_links_are_masked()
    {
        $request = Request::create('/reset-password/bi-mat-123');
        $request->setRouteResolver(fn () => (new Route('GET', 'reset-password/{token}', []))->bind($request));
        $this->app->instance('request', $request);
        activity('auth')->event('login')->log('login');
        $this->assertSame('/reset-password/•••', AuditLog::latest('id')->first()->properties['path']);
    }
}
