<?php

namespace Tests\Feature\Admin;

use App\Demo\DemoProject;
use App\Enums\ProjectRole;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use App\Services\RolePermissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Tính năng nào cũng phải có quyền canh: thêm route mà quên kiểm quyền thì hỏng ở đây. */
class PermissionCoverageTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    /**
     * Route mà vai trò chỉ có quyền "Xem dự án" đi qua được bước đầu, và vì sao. Trong đó dữ liệu vẫn lọc theo quyền từng loại,
     * thao tác ghi kiểm tiếp theo từng mục.
     */
    private const OPEN = [
        'projects.index', 'projects.show', 'projects.export', 'projects.members.index',
        // ticket ai trong dự án cũng xem, theo dõi; tạo và sửa kiểm theo loại ticket
        'projects.tickets.board', 'projects.tickets.backlog', 'projects.tickets.list', 'projects.tickets.export', 'projects.tickets.candidates',
        'projects.tickets.store', 'projects.tickets.bulk', 'projects.tickets.update', 'projects.tickets.watch', 'projects.tickets.show', 'projects.tickets.legacy',
        // kiểm quyền ngay sau khi biết gửi cho việc gì
        'projects.tickets.uploads', 'projects.uploads.start',
        // chỉ thấy phần của mình
        'projects.imports.index', 'projects.jobs.activity', 'projects.trash.index', 'projects.trash.restore-many', 'projects.trash.restore', 'projects.saved-filters.store',
        // file mẫu trống, không có dữ liệu
        'projects.imports.template',
    ];

    public function test_a_fresh_install_has_four_roles_with_their_default_permissions()
    {
        $current = app(RolePermissionService::class)->current();
        $this->assertSame(['project_manager', 'qa', 'developer', 'ba'], array_keys($current));

        foreach (ProjectRole::cases() as $role) {
            $this->assertEqualsCanonicalizing($role->permissions(), $current[$role->value], $role->value);
        }

        $this->assertEqualsCanonicalizing(ProjectRole::allPermissions(), $current['project_manager']);
    }

    public function test_every_project_route_checks_permissions()
    {
        [$project, $viewer] = $this->sample();
        $outsider = User::factory()->create();
        $leaks = [];

        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'projects/{project}')) {
                continue;
            }

            $url = $this->fill($route->uri(), $project);

            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                // địa chỉ dạng số chuyển về dạng có mã trước khi kiểm quyền; địa chỉ đích kiểm sau
                foreach (['người ngoài' => $outsider, 'chỉ xem dự án' => $viewer] as $who => $user) {
                    $status = $this->actingAs($user)->from('/dashboard')->call($method, $url)->getStatusCode();

                    if (! in_array($status, [301, 403, 404, 405, 410], true) && ($user === $outsider || ! in_array($route->getName(), self::OPEN, true))) {
                        $leaks[] = "{$who}: {$method} {$route->uri()} → {$status}";
                    }
                }
            }
        }

        $this->assertSame([], $leaks);
    }

    /** Người xem mọi dự án: mở được mọi trang xem, không route ghi nào đi qua, kể cả với mục từng là của mình */
    public function test_viewing_all_projects_never_allows_writing()
    {
        [$project] = $this->sample();
        $ceo = User::factory()->create();
        $ceo->forceFill(['can_view_all' => true])->save();
        // từng ở dự án: ticket, comment, file, job, thùng rác còn đứng tên người này
        DB::table('work_items')->update(['created_by' => $ceo->id, 'assignee_id' => $ceo->id]);
        DB::table('work_item_comments')->update(['user_id' => $ceo->id]);
        DB::table('attachments')->update(['uploaded_by' => $ceo->id]);
        DB::table('ingest_batches')->update(['user_id' => $ceo->id]);
        $before = $this->counts();
        [$written, $refused] = [[], []];

        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'projects/{project}')) {
                continue;
            }

            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $status = $this->actingAs($ceo)->from('/dashboard')->call($method, $this->fill($route->uri(), $project))->getStatusCode();

                // 404: dữ liệu mẫu không có mục đó, chưa tới bước kiểm quyền
                if ($method !== 'GET' && ! in_array($status, [403, 404], true) && ! str_starts_with((string) $route->getName(), 'projects.saved-filters.')) {
                    $written[] = "{$method} {$route->uri()} → {$status}";
                }
                if ($method === 'GET' && $status === 403) {
                    $refused[] = (string) $route->getName();
                }
            }
        }

        $this->assertSame([], $written);
        $this->assertSame($before, $this->counts());
        // không mở được: màn để ghi (tạo, nhập, token, runner) và nhật ký hoạt động của Project Manager
        sort($refused);
        $this->assertSame([
            'projects.audit', 'projects.audit.export', 'projects.change-requests.create', 'projects.change-requests.edit', 'projects.imports.create',
            'projects.integrations', 'projects.jobs.options', 'projects.plans.checklists.create', 'projects.plans.create', 'projects.plans.edit',
            'projects.plans.suites.create', 'projects.plans.suites.edit', 'projects.runners.index', 'projects.runs.cases', 'projects.runs.create',
            'projects.runs.quick-options', 'projects.tokens.index',
        ], $refused);
    }

    /** @return array<string, int> */
    private function counts(): array
    {
        return collect(['work_items', 'work_item_comments', 'attachments', 'requirements', 'test_cases', 'test_runs', 'milestones', 'project_documents', 'work_item_watchers'])
            ->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->count()])->all();
    }

    public function test_admin_pages_refuse_project_managers()
    {
        $manager = $this->member($this->project(), ['project_manager']);
        $leaks = [];

        foreach (Route::getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'admin/')) {
                foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                    $status = $this->actingAs($manager)->call($method, '/'.preg_replace('/\{\w+\??\}/', '1', $route->uri()))->getStatusCode();
                    in_array($status, [403, 404], true) || $leaks[] = "{$method} {$route->uri()} → {$status}";
                }
            }
        }

        $this->assertSame([], $leaks);
    }

    public function test_a_token_never_reads_or_writes_more_than_its_owner()
    {
        [$project, $viewer] = $this->sample();
        // cho tạo token, ngoài ra không có quyền gì
        app(RolePermissionService::class)->update(Role::query()->whereNotNull('label')->firstOrFail(), ['token.create'], $this->admin());
        $token = (string) $this->actingAs($viewer)->postJson("/projects/{$project->code}/tokens", ['name' => 't', 'agent' => 'claude-code', 'write' => true, 'days' => 30])->assertCreated()->json('token');
        // ticket theo quyền xem dự án; danh sách module chỉ có tên và prefix
        $open = ['modules', 'ticket-options', 'work-items', 'work-items/{key}', 'pull'];
        $leaks = [];

        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v1/projects/{project}/')) {
                continue;
            }

            $name = substr($route->uri(), strlen('api/v1/projects/{project}/'));

            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                app('auth')->forgetGuards();
                $response = $this->withToken($token)->json($method, $this->fill($route->uri(), $project));
                // cổng ghi trả 200 kèm lý do từng dòng bị chặn
                $blocked = in_array($response->getStatusCode(), [403, 404, 422], true) || in_array($response->json('data.status'), ['blocked', 'unchanged'], true);

                if (! $blocked && ! ($method === 'GET' && in_array($name, $open, true))) {
                    $leaks[] = "{$method} {$name} → {$response->getStatusCode()}";
                }
            }
        }

        $this->assertSame([], $leaks);
        app('auth')->forgetGuards();
        $this->withToken($token)->getJson("/api/v1/projects/{$project->code}/pull")->assertOk()->assertJsonPath('data', []);
    }

    /** @return array{Project, User} dự án mẫu đủ mọi loại dữ liệu, và người có vai trò không có quyền nào ngoài xem dự án */
    private function sample(): array
    {
        Storage::fake('local');
        Http::fake();
        $admin = $this->admin();
        $this->actingAs($admin);
        $project = app(DemoProject::class)->create($admin);
        $role = app(RolePermissionService::class)->create('Chỉ xem', null, null, $admin);

        return [$project, $this->member($project, [$role->name])];
    }

    private function fill(string $uri, Project $project): string
    {
        $first = fn (string $table, string $column = 'id'): string => (string) (DB::table($table)->where('project_id', $project->id)->value($column) ?? 1);
        $number = match (true) {
            str_contains($uri, '/run') => 'R'.$first('test_runs', 'number'),
            str_contains($uri, '/automation') => 'A'.$first('automation_runs', 'number'),
            str_contains($uri, '/job') => 'J1',
            default => $first('work_items', 'number'),
        };
        $values = [
            'project' => $project->code, 'number' => "{$project->code}-{$number}", 'module' => $first('modules'), 'suite' => $first('test_suites'),
            'checklist' => $first('checklists'), 'slug' => $first('milestones', 'slug'), 'label' => $first('labels'), 'status' => $first('ticket_statuses'),
            'reqId' => $first('requirements', 'req_id'), 'tcId' => $first('test_cases', 'tc_id'), 'document' => $first('project_documents'), 'change' => $first('change_requests'),
            'batch' => $first('ingest_batches', 'code'), 'result' => (string) DB::table('test_results')->value('id'), 'comment' => (string) (DB::table('work_item_comments')->value('id') ?? 1),
            'key' => str_contains($uri, 'runs/') ? "{$project->code}-{$number}" : (str_contains($uri, 'automation') ? "{$project->code}-{$number}" : (str_contains($uri, 'assets') ? $first('requirements', 'req_id') : "{$project->code}-{$first('work_items', 'number')}")),
            'provider' => 'jira', 'list' => 'risks', 'type' => 'requirement', 'kind' => str_contains($uri, 'templates') ? 'requirements' : 'requirement', 'id' => $first('requirements'),
            'code' => $first('module_notes', 'code'),
        ];

        return '/'.preg_replace_callback('/\{(\w+)\??\}/', fn (array $m): string => $values[$m[1]] ?? '1', $uri);
    }
}
