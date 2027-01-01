<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Controller;
use App\Models\AgentJob;
use App\Models\Project;
use App\Models\Runner;
use App\Models\User;
use App\Notify\NoticePresenter;
use App\Runners\RunnerService;
use App\Support\MobileDevice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Runner của dự án: đăng ký máy của mình, cho dùng chung, đổi token, gỡ. Ai quản lý token của dự án thì gỡ được mọi runner. */
class RunnerController extends Controller
{
    public function __construct(private RunnerService $runners) {}

    public function index(Request $request, Project $project): Response
    {
        $this->authorize('manageRunners', $project);
        $user = $request->user();
        NoticePresenter::markSeen($user, 'api_token_id', array_values(Runner::query()->where('project_id', $project->id)->where('user_id', $user->id)->pluck('token_id')->filter()->map(intval(...))->all()));

        return Inertia::render('projects/agents/runners', [
            'project' => ProjectController::projectProps($project),
            'can' => ProjectController::abilities($user, $project),
            'serverUrl' => url('/'),
            'mode' => $project->runner_mode,
            'runners' => fn () => Runner::query()->where('project_id', $project->id)->whereNull('revoked_at')->with(['owner', 'token'])
                ->withCount(['jobs as active_jobs' => fn ($q) => $q->whereIn('status', AgentJob::ACTIVE), 'jobs'])->orderBy('name')->get()
                ->map(fn (Runner $r) => [
                    ...self::props($r, $user), 'os' => $r->os, 'host' => $r->host, 'version' => $r->version,
                    'last_seen_at' => $r->last_seen_at?->toIso8601String(), 'expires_at' => $r->token?->expires_at?->toIso8601String(),
                    'active_jobs' => $r->getAttribute('active_jobs'), 'jobs' => $r->getAttribute('jobs_count'),
                    'can' => ['edit' => $r->user_id === $user->id, 'revoke' => $this->mayRevoke($user, $project, $r)],
                ]),
        ]);
    }

    /** Token chỉ trả về đúng một lần, trong phản hồi này. */
    public function store(Request $request, Project $project): JsonResponse
    {
        $this->authorize('manageRunners', $project);
        $data = $this->input($request);
        $made = $this->runners->register($project, $request->user(), $data['name'], (bool) $data['shared']);

        return response()->json(['token' => $made['token']], 201)->header('Cache-Control', 'no-store');
    }

    public function update(Request $request, Project $project, Runner $runner): RedirectResponse
    {
        $this->own($request, $project, $runner);
        $data = $this->input($request);
        $this->runners->update($runner, $request->user(), $data['name'], (bool) $data['shared']);

        return back();
    }

    public function token(Request $request, Project $project, Runner $runner): JsonResponse
    {
        $this->own($request, $project, $runner);

        return response()->json(['token' => $this->runners->renewToken($runner, $request->user())], 201)->header('Cache-Control', 'no-store');
    }

    public function destroy(Request $request, Project $project, Runner $runner): RedirectResponse
    {
        $this->authorize('view', $project);
        $this->active($project, $runner);
        abort_unless($this->mayRevoke($request->user(), $project, $runner), 403);
        $this->runners->revoke($runner, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('runners.toast.revoked', ['name' => $runner->name])]);

        return back();
    }

    /** Project Manager chọn AI chạy bằng tài khoản nào. Job đang chờ trên máy không còn hợp chế độ sẽ báo hỏng khi runner nhận. */
    public function mode(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('update', $project);
        $project->update(['runner_mode' => $request->validate(['mode' => ['required', Rule::in(Runner::MODES)]])['mode']]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('runners.toast.mode')]);

        return back();
    }

    /** @return array<string, mixed> */
    public static function props(Runner $r, User $user): array
    {
        return [
            'id' => $r->id, 'name' => $r->name, 'owner' => $r->owner?->name, 'mine' => $r->user_id === $user->id, 'shared' => $r->is_shared,
            'state' => $r->state(), 'agents' => $r->agents ?? [], 'workflows' => $r->workflows ?? [],
            'devices' => array_map(MobileDevice::label(...), $r->devices ?? []),
        ];
    }

    private function mayRevoke(User $user, Project $project, Runner $runner): bool
    {
        return $runner->user_id === $user->id || $user->can('trustToken', $project);
    }

    /** Chỉ chủ máy đổi được: cho người khác dùng máy và tài khoản AI của mình là việc của chính họ. */
    private function own(Request $request, Project $project, Runner $runner): void
    {
        $this->authorize('manageRunners', $project);
        $this->active($project, $runner);
        abort_unless($runner->user_id === $request->user()->id, 403);
    }

    private function active(Project $project, Runner $runner): void
    {
        abort_unless($runner->project_id === $project->id && $runner->revoked_at === null, 404);
    }

    /** @return array<string, mixed> */
    private function input(Request $request): array
    {
        return $request->validate(['name' => ['required', 'string', 'max:100'], 'shared' => ['required', 'boolean']]);
    }
}
