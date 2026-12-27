<?php

namespace Tests\Feature\Admin;

use App\Background\BackgroundTasks;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\Installer;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Việc nền chạy được khi máy chủ không có cron: trình duyệt gọi ngầm, đúng nhịp, không trùng với cron. */
class BackgroundTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo('2026-12-23 03:00:00');
    }

    private function ping(int $wait = 60): void
    {
        $this->postJson('/background/run')->assertOk()->assertExactJson(['wait' => $wait]);
    }

    /** @return array<string, int|null> phút của lần chạy gần nhất, tính từ 03:00 */
    private function minutes(): array
    {
        return array_map(function (string $name): ?int {
            $last = BackgroundTasks::last($name);

            return $last === null ? null : intdiv($last['at'] - strtotime('2026-12-23 03:00:00 UTC'), 60);
        }, array_combine(array_keys(BackgroundTasks::TASKS), array_keys(BackgroundTasks::TASKS)));
    }

    public function test_every_task_runs_from_the_browser_at_its_own_pace()
    {
        $this->assertSame('off', BackgroundTasks::mode());
        $this->ping();
        $this->assertSame('browser', BackgroundTasks::mode());
        $this->assertSame(array_fill_keys(array_keys(BackgroundTasks::TASKS), 0), $this->minutes());

        foreach (array_keys(BackgroundTasks::TASKS) as $name) {
            $this->assertTrue(BackgroundTasks::last($name)['ok'], $name);
        }

        $this->travel(1)->minutes();
        $this->ping();
        $this->assertSame(['avatars' => 0, 'trash' => 0, 'tokens' => 0, 'jobs' => 0, 'web_sync' => 0, 'chat' => 1, 'queue' => 1, 'telegram' => 1, 'issues' => 0, 'github' => 0], $this->minutes());

        $this->travel(4)->minutes();
        $this->ping();
        $this->assertSame(['avatars' => 0, 'trash' => 0, 'tokens' => 0, 'jobs' => 5, 'web_sync' => 5, 'chat' => 5, 'queue' => 5, 'telegram' => 5, 'issues' => 5, 'github' => 5], $this->minutes());
    }

    public function test_the_browser_stays_idle_while_cron_runs_and_takes_over_when_it_stops()
    {
        Installer::beat();
        $this->ping(600);
        $this->assertNull(BackgroundTasks::last('queue'));
        $this->assertSame('cron', BackgroundTasks::mode());

        $this->travel(16)->minutes();
        $this->ping();
        $this->assertSame(16, $this->minutes()['queue']);
    }

    public function test_trash_purged_from_the_browser_is_logged_as_the_system_not_the_visitor()
    {
        $project = $this->project();
        $requirement = $project->requirements()->make(['module_id' => $project->modules()->create(['prefix' => 'LOGIN', 'name' => 'x'])->id]);
        $requirement->applyVersioned(['req_id' => 'REQ-LOGIN-01', 'title' => 'x'], 'upload');
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin);
        $requirement->delete();
        $this->travel(31)->days();
        app('auth')->forgetGuards();
        $this->ping();

        $log = AuditLog::query()->where('event', 'purged')->sole();
        $this->assertNull($log->causer_id);
        $this->assertSame('console', $log->properties['via']);
        $this->assertArrayNotHasKey('ip', $log->properties->all());
        $this->assertFalse(BackgroundTasks::running());
    }

    public function test_a_broken_task_does_not_stop_the_others()
    {
        Artisan::command('jobs:sweep', fn () => throw new \RuntimeException('hỏng'));
        $this->ping();

        $this->assertFalse(BackgroundTasks::last('jobs')['ok']);
        $this->assertTrue(BackgroundTasks::last('github')['ok']);
    }

    public function test_only_admins_see_the_page_and_run_everything_now()
    {
        $member = User::factory()->create();
        $this->actingAs($member)->get('/admin/background')->assertForbidden();
        $this->postJson('/admin/background')->assertForbidden();

        $this->ping();
        Installer::beat();
        $this->travel(1)->minutes();
        $this->actingAs(User::factory()->create(['is_admin' => true]))->postJson('/admin/background')->assertOk();
        $this->ping(600); // có cron vẫn chạy, một lần
        $this->assertSame(array_fill_keys(array_keys(BackgroundTasks::TASKS), 1), $this->minutes());
        $this->travel(1)->minutes();
        $this->ping(600);
        $this->assertSame(1, $this->minutes()['queue']);

        $this->get('/admin/background')->assertInertia(fn (Assert $page) => $page->component('admin/background')
            ->where('mode', 'cron')->has('tasks', count(BackgroundTasks::TASKS))->where('tasks.0.name', 'avatars')->where('tasks.0.ok', true));
    }

    public function test_cron_covers_the_same_tasks()
    {
        $commands = collect(app(Schedule::class)->events())->map(fn ($e) => (string) $e->command)->implode("\n");

        foreach (BackgroundTasks::TASKS as $task) {
            $this->assertStringContainsString($task['command'], $commands);
        }
    }

    /** Máy cá nhân có khi tắt đúng giờ hẹn: việc mỗi ngày phải chạy bù khi máy mở lại, không đợi tới giờ đó hôm sau */
    public function test_cron_catches_up_daily_tasks_missed_while_the_machine_was_off()
    {
        $picked = function (bool $spawn): array {
            $schedule = new Schedule;
            BackgroundTasks::schedule($schedule, $spawn);
            $names = array_keys(BackgroundTasks::TASKS);

            return array_values(array_filter($names, fn (string $name, int $i) => $schedule->events()[$i]->isDue($this->app) && $schedule->events()[$i]->filtersPass($this->app), ARRAY_FILTER_USE_BOTH));
        };

        foreach ([true, false] as $spawn) {
            $this->travelTo('2026-12-23 14:20:00');
            BackgroundTasks::record('trash', true);
            BackgroundTasks::record('avatars', true);
            $this->assertNotContains('trash', $picked($spawn)); // vừa chạy xong
            $this->travelTo('2026-12-24 03:15:00');
            $this->assertNotContains('trash', $picked($spawn)); // chưa đủ một ngày
            $this->assertContains('jobs', $picked($spawn));

            $this->travelTo('2026-12-26 08:35:00'); // máy tắt hai ngày, mở lại lúc bất kỳ
            $this->assertContains('trash', $picked($spawn));
            $this->assertContains('avatars', $picked($spawn));
        }
    }

    public function test_cron_runs_the_tasks_itself_when_the_host_forbids_new_processes()
    {
        Artisan::command('jobs:sweep', fn () => throw new \RuntimeException('hỏng'));
        $schedule = new Schedule;
        BackgroundTasks::schedule($schedule, spawn: false);
        $this->assertCount(count(BackgroundTasks::TASKS), $schedule->events());

        foreach ($schedule->events() as $event) {
            $this->assertNull($event->command); // không gọi tiến trình con
            $event->run($this->app);
        }

        // một việc hỏng không làm dừng việc sau
        $this->assertFalse(BackgroundTasks::last('jobs')['ok']);
        $this->assertTrue(BackgroundTasks::last('github')['ok']);
        $this->assertTrue(BackgroundTasks::last('queue')['ok']);
    }
}
