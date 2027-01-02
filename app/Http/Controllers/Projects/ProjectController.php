<?php

namespace App\Http\Controllers\Projects;

use App\Enums\Priority;
use App\Enums\ProjectRole;
use App\Export\ProjectExporter;
use App\Http\Controllers\Controller;
use App\Ingest\ImportFiles;
use App\Ingest\ReviewLimits;
use App\Models\Project;
use App\Models\User;
use App\Queries\ProgressQuery;
use App\Services\MembershipService;
use App\WorkItems\BugDefaults;
use App\WorkItems\Mentions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Project = hệ thống / namespace của repo skills. Tạo project và chỉ định PM: chỉ Admin. Sửa thông tin: PM. */
class ProjectController extends Controller
{
    public function __construct(private MembershipService $members) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $projects = $user->accessibleProjects()->withCount(['modules', 'requirements', 'testCases'])->orderBy('code')->get();

        return Inertia::render('projects/index', [
            'projects' => $projects->map(fn (Project $p) => [
                'code' => $p->code,
                'name' => $p->name,
                'namespace' => $p->namespace,
                'description' => $p->description,
                'modules_count' => $p->modules_count,
                'requirements_count' => $p->requirements_count,
                'test_cases_count' => $p->test_cases_count,
                'members_count' => $p->members()->distinct()->count('users.id'),
                'my_roles' => $user->rolesInProject($p),
            ]),
            'can' => ['create' => $user->can('create', Project::class)],
            'users' => $user->can('create', Project::class)
                ? User::query()->whereNull('disabled_at')->orderBy('name')->get(['id', 'name', 'email'])
                : [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Project::class);

        // ô nhập hiện chữ in hoa dù người dùng gõ chữ thường
        $request->merge(['code' => Str::upper(trim((string) $request->string('code')))]);
        $this->addNamespacePrefix($request);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z][A-Z0-9]*$/', Rule::unique('projects', 'code')],
            'name' => ['required', 'string', 'max:255'],
            'namespace' => ['nullable', 'string', 'max:100', 'regex:/^_[a-z0-9-]+$/'],
            'description' => ['nullable', 'string', 'max:2000'],
            'manager_ids' => ['nullable', 'array'], // để trống thì Admin quản lý, chỉ định PM sau
            'manager_ids.*' => ['integer', Rule::exists('users', 'id')->whereNull('disabled_at')],
        ], ['code.regex' => __('projects.code_format')], ['code' => __('projects.code_name')]);

        $project = DB::transaction(function () use ($data, $request) {
            $project = Project::create([...collect($data)->except('manager_ids')->all(), 'created_by' => $request->user()->id]);

            foreach (array_unique($data['manager_ids'] ?? []) as $id) {
                $this->members->setRoles($project, User::query()->findOrFail((int) $id), [ProjectRole::ProjectManager->value], $request->user());
            }

            return $project;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('projects.created', ['code' => $project->code])]);

        return redirect()->route('projects.show', $project);
    }

    /** Xuất cả dự án thành một file zip, đúng cây docs/ của repo skills (đợt 2) */
    public function export(Request $request, Project $project): BinaryFileResponse
    {
        $this->authorize('view', $project);
        set_time_limit(300);

        return (new ProjectExporter($project))->zip($request->user());
    }

    public function show(Request $request, Project $project): Response
    {
        $this->authorize('view', $project);
        $user = $request->user();

        return Inertia::render('projects/show', [
            'project' => $this->projectProps($project),
            'modules' => $project->modules()->withCount(['requirements', 'testCases'])->get()
                ->map(fn ($m) => [
                    'id' => $m->id, 'prefix' => $m->prefix, 'name' => $m->name, 'folder' => $m->folder,
                    'description' => $m->description, 'requirements_count' => $m->requirements_count, 'test_cases_count' => $m->test_cases_count,
                ]),
            'can' => $this->abilities($user, $project),
            'bugDefaults' => fn () => $user->can('update', $project) ? $this->bugDefaults($project) : null,
            // vai trò không được xem test case, requirement thì không thấy số liệu của phần đó
            'progress' => fn () => $user->can('viewRuns', $project)
                ? [...ProgressQuery::cases($project), 'runs' => ProgressQuery::recentRuns($project)] : null,
            'coverage' => fn () => $user->can('viewRequirements', $project) ? ProgressQuery::coverage($project) : null,
            'bugs' => fn () => ProgressQuery::openBugs($project),
        ]);
    }

    public function update(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('update', $project);
        $this->addNamespacePrefix($request);

        $project->update($request->validate([
            'name' => ['required', 'string', 'max:255'],
            'namespace' => ['nullable', 'string', 'max:100', 'regex:/^_[a-z0-9-]+$/'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('projects.updated')]);

        return back();
    }

    /** Ngưỡng chờ duyệt của lô API / MCP trong project này. Đúng bằng mức chung thì không lưu riêng. */
    public function reviewLimits(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('update', $project);
        $limits = array_map(intval(...), $request->validate(array_map(
            fn (array $range) => ['required', 'integer', "between:{$range[0]},{$range[1]}"], ReviewLimits::RANGES,
        )));

        $project->update(['review_limits' => $limits == ReviewLimits::defaults() ? null : $limits]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('projects.review_limits_saved')]);

        return back();
    }

    /** Bug mới giao cho ai theo module, priority ban đầu; dùng cho cả bug do AI mở */
    public function saveBugDefaults(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('update', $project);
        $members = Mentions::members($project)->pluck('id')->all();
        $data = $request->validate([
            'priority' => ['nullable', Rule::enum(Priority::class)],
            'auto_assign' => ['required', 'boolean'],
            'assignees' => ['present', 'array'],
            'assignees.*' => ['nullable', 'integer', Rule::in($members)],
        ]);

        DB::transaction(function () use ($project, $data): void {
            $project->update(['bug_priority' => $data['priority'] ?? null, 'bug_auto_assign' => $data['auto_assign']]);

            foreach ($project->modules()->whereKey(array_keys($data['assignees']))->get() as $module) {
                $module->update(['bug_assignee_id' => $data['assignees'][$module->id]]);
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('projects.bug_defaults_saved')]);

        return back();
    }

    /** @return array<string, mixed> */
    private function bugDefaults(Project $project): array
    {
        $members = Mentions::options($project);
        $ids = array_values($members->map(fn (array $m): int => $m['id'])->all());

        return [
            'priority' => $project->bug_priority, 'auto_assign' => (bool) $project->bug_auto_assign, 'members' => $members,
            // người đã rời dự án không còn trong ô chọn: hiện là chưa đặt
            'assignees' => (object) $project->modules()->reorder()->whereIn('bug_assignee_id', $ids)->pluck('bug_assignee_id', 'id')->all(),
            'suggested' => (object) (new BugDefaults($project))->busiest($ids),
        ];
    }

    /** @return array<string, mixed> */
    public static function projectProps(Project $project): array
    {
        return ['code' => $project->code, 'name' => $project->name, 'namespace' => $project->namespace, 'description' => $project->description, 'limits' => ImportFiles::limits()];
    }

    /** @return array<string, bool> */
    public static function abilities(User $user, Project $project): array
    {
        return [
            'participate' => $user->can('participate', $project),
            'update' => $user->can('update', $project),
            'manageModules' => $user->can('manageModules', $project),
            'manageMembers' => $user->can('manageMembers', $project),
            'assignManager' => $user->can('assignManager', $project),
            'viewRequirements' => $user->can('viewRequirements', $project),
            'viewTestCases' => $user->can('viewTestCases', $project),
            'editRequirements' => $user->can('editRequirements', $project),
            'deleteRequirements' => $user->can('deleteRequirements', $project),
            'editTestCases' => $user->can('editTestCases', $project),
            'deleteTestCases' => $user->can('deleteTestCases', $project),
            'manageRuns' => $user->can('manageRuns', $project),
            'managePlans' => $user->can('managePlans', $project),
            'manageRunners' => $user->can('manageRunners', $project),
            'runJobs' => $user->can('runJobs', $project),
            'viewChats' => $user->can('viewChats', $project),
            'chatAi' => $user->can('chatAi', $project),
            'viewAudit' => $user->can('viewAudit', $project),
            'import' => $user->can('import', $project),
            'tokens' => $user->can('createToken', $project) || $user->can('trustToken', $project),
            'manageTrash' => $user->can('manageTrash', $project),
            'purgeTrash' => $user->can('purgeTrash', $project),
        ];
    }

    /** Repo skills đặt thư mục của hệ thống có dấu "_" ở đầu (_book-api) để không nhầm với module; người dùng chỉ cần gõ book-api */
    private function addNamespacePrefix(Request $request): void
    {
        $folder = Str::lower(trim((string) $request->string('namespace'), " \t/"));

        if ($folder !== '') {
            $request->merge(['namespace' => Str::start($folder, '_')]);
        }
    }
}
