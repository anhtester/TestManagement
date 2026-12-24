<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Controller;
use App\Integrations\IssueSync;
use App\Models\AiChatSetting;
use App\Models\ApiToken;
use App\Models\AutomationSource;
use App\Models\IssueTracker;
use App\Models\Project;
use App\Models\Runner;
use App\Support\Installer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Trang Kết nối của dự án: nối Jira, GitLab, GitHub để đồng bộ issue; lối vào các kết nối khác. */
class IntegrationController extends Controller
{
    public function __construct(private IssueSync $sync) {}

    public function show(Project $project): Response
    {
        $this->authorize('update', $project);
        $trackers = IssueTracker::query()->where('project_id', $project->id)->with('editor')
            ->withCount(['links' => fn ($q) => $q->whereNotNull('work_item_id'), 'links as failed_count' => fn ($q) => $q->whereNotNull('work_item_id')->whereNotNull('error')])->get()->keyBy('provider');
        $ci = AutomationSource::query()->where('project_id', $project->id)->first();

        return Inertia::render('projects/integrations', [
            'project' => ProjectController::projectProps($project),
            'can' => ProjectController::abilities(request()->user(), $project),
            'trackers' => array_map(fn (string $provider): ?array => ($t = $trackers->get($provider)) === null ? null : [
                ...$t->only(['provider', 'base_url', 'target', 'account', 'token_hint', 'login', 'is_active', 'push_bugs', 'import_issues', 'import_filter', 'bug_type', 'error']),
                'url' => IssueSync::url($t), 'links' => (int) $t->getAttribute('links_count'), 'failed' => (int) $t->getAttribute('failed_count'), 'editor' => $t->editor?->name,
                'checked_at' => $t->checked_at?->toIso8601String(), 'updated_at' => $t->updated_at?->toIso8601String(),
            ], array_combine(IssueTracker::PROVIDERS, IssueTracker::PROVIDERS)),
            'others' => [
                'ci' => $ci === null ? null : ['name' => $ci->provider === 'gitlab' ? 'GitLab CI' : 'GitHub Actions', 'target' => $ci->repo, 'ok' => $ci->is_active && $ci->error === null],
                'chat' => AiChatSetting::query()->where('project_id', $project->id)->count(),
                'tokens' => ApiToken::query()->where('project_id', $project->id)->where('kind', 'user')->whereNull('revoked_at')->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->count(),
                'runners' => Runner::query()->where('project_id', $project->id)->whereNull('revoked_at')->count(),
            ],
            'cron' => Installer::cronRunning(),
        ]);
    }

    public function update(Request $request, Project $project, string $provider): RedirectResponse
    {
        $this->authorize('update', $project);
        $data = $request->validate([
            'base_url' => ['nullable', 'string', 'max:200'],
            'target' => ['required', 'string', 'max:400'],
            'account' => ['nullable', 'email', 'max:255'],
            'token' => ['nullable', 'string', 'max:1000'],
            'push_bugs' => ['required', 'boolean'],
            'import_issues' => ['required', 'boolean'],
            'import_filter' => ['nullable', 'string', 'max:500'],
            'bug_type' => ['nullable', 'string', 'max:60'],
        ]);
        set_time_limit(300);
        $tracker = $this->sync->configure($project, $request->user(), $provider, [
            'target' => (string) $data['target'], 'base_url' => $data['base_url'] ?? null, 'account' => $data['account'] ?? null, 'token' => $data['token'] ?? null,
            'push_bugs' => (bool) $data['push_bugs'], 'import_issues' => (bool) $data['import_issues'], 'import_filter' => $data['import_filter'] ?? null, 'bug_type' => $data['bug_type'] ?? null,
        ]);
        // chạy luôn một lượt: nối xong là thấy issue về
        $this->flash($tracker, $this->sync->sync($tracker), __('integrations.saved', ['name' => $tracker->name()]));

        return back();
    }

    public function toggle(Request $request, Project $project, string $provider): RedirectResponse
    {
        $this->authorize('update', $project);
        $on = (bool) $request->validate(['is_active' => ['required', 'boolean']])['is_active'];
        $this->sync->toggle($this->find($project, $provider), $request->user(), $on);
        Inertia::flash('toast', ['type' => 'success', 'message' => __($on ? 'integrations.resumed' : 'integrations.paused')]);

        return back();
    }

    public function sync(Project $project, string $provider): RedirectResponse
    {
        $this->authorize('update', $project);
        set_time_limit(300);
        $tracker = $this->find($project, $provider);
        $this->flash($tracker, $this->sync->sync($tracker), null);

        return back();
    }

    public function destroy(Request $request, Project $project, string $provider): RedirectResponse
    {
        $this->authorize('update', $project);
        $tracker = $this->find($project, $provider);
        $this->sync->disconnect($tracker, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('integrations.disconnected', ['name' => $tracker->name()])]);

        return back();
    }

    private function find(Project $project, string $provider): IssueTracker
    {
        return IssueTracker::query()->where('project_id', $project->id)->where('provider', $provider)->firstOrFail()->setRelation('project', $project);
    }

    /** @param  array{pushed: int, imported: int, updated: int, error: string|null, busy: bool}  $done */
    private function flash(IssueTracker $tracker, array $done, ?string $saved): void
    {
        $total = $done['pushed'] + $done['imported'] + $done['updated'];
        [$type, $message] = match (true) {
            $done['busy'] => ['info', __('integrations.busy')],
            $done['error'] !== null => ['error', IssueSync::text($done['error'], $tracker->provider)],
            $total === 0 => ['success', $saved === null ? __('integrations.nothing_new') : ''],
            default => ['success', __('integrations.synced', array_intersect_key($done, ['pushed' => 1, 'imported' => 1, 'updated' => 1]))],
        };
        Inertia::flash('toast', ['type' => $type, 'message' => trim("{$saved} {$message}")]);
    }
}
