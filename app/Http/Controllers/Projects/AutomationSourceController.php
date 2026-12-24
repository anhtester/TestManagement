<?php

namespace App\Http\Controllers\Projects;

use App\Automation\CiFetcher;
use App\Http\Controllers\Controller;
use App\Integrations\GitLab;
use App\Models\AutomationFetch;
use App\Models\AutomationSource;
use App\Models\Project;
use App\Support\Installer;
use App\Support\Sort;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Automation → Tự lấy từ CI (GitHub Actions, GitLab CI): nối repo, tạm dừng, lấy ngay, xem các lượt chạy đã xét. */
class AutomationSourceController extends Controller
{
    private const PER_PAGE = 20;

    /** Bấm Lấy ngay: ít lượt thôi, trình duyệt đang chờ; còn lại để cron */
    private const NOW = 3;

    public function show(Request $request, Project $project): Response
    {
        $this->authorize('viewRuns', $project);
        $source = AutomationSource::query()->with('editor')->where('project_id', $project->id)->first();

        return Inertia::render('projects/automation/github', [
            'project' => ProjectController::projectProps($project),
            'can' => ProjectController::abilities($request->user(), $project),
            'source' => $source === null ? null : [
                ...$source->only(['provider', 'base_url', 'repo', 'branch', 'workflow', 'artifact', 'with_report', 'is_active', 'error', 'token_hint']),
                'login' => $source->github_login, 'editor' => $source->editor?->name,
                'url' => $source->provider === 'gitlab' ? ($source->base_url ?? rtrim((string) config('services.gitlab.url', GitLab::HOST), '/'))."/{$source->repo}/-/pipelines"
                    : rtrim((string) config('services.github.web'), '/')."/{$source->repo}/actions",
                'checked_at' => $source->checked_at?->toIso8601String(), 'updated_at' => $source->updated_at?->toIso8601String(),
            ],
            'fetches' => $source === null ? null : Sort::apply($source->fetches()->getQuery(), $request, ['run' => 'title', 'result' => 'status', 'date' => 'ran_at'])
                ->with('run')->orderByDesc('ran_at')->orderByDesc('id')->paginate(self::PER_PAGE)->withQueryString()
                ->through(fn (AutomationFetch $f) => [
                    ...$f->only(['id', 'title', 'branch', 'conclusion', 'url', 'attempt', 'status', 'reason', 'message', 'kept', 'dropped']),
                    'run' => $f->run === null ? null : "{$project->code}-A{$f->run->number}", 'ran_at' => $f->ran_at->toIso8601String(),
                ]),
            'cron' => Installer::cronRunning(),
        ]);
    }

    public function update(Request $request, Project $project, CiFetcher $fetcher): RedirectResponse
    {
        $this->authorize('update', $project);
        $data = $request->validate([
            'provider' => ['nullable', Rule::in(AutomationSource::PROVIDERS)],
            'base_url' => ['nullable', 'string', 'max:200'],
            'repo' => ['required', 'string', 'max:400'],
            'branch' => ['nullable', 'string', 'max:100', 'regex:/^[\w.\/-]+$/'],
            'workflow' => ['nullable', 'string', 'max:150'],
            'artifact' => ['nullable', 'string', 'max:150'],
            'with_report' => ['required', 'boolean'],
            'token' => ['nullable', 'string', 'max:500'],
        ]);
        set_time_limit(300);
        $source = $fetcher->configure($project, $request->user(), [
            'provider' => $data['provider'] ?? 'github', 'base_url' => $data['base_url'] ?? null, 'repo' => $data['repo'], 'branch' => $data['branch'] ?? null, 'workflow' => $data['workflow'] ?? null, 'artifact' => $data['artifact'] ?? null,
            'with_report' => (bool) $data['with_report'], 'token' => $data['token'] ?? null,
        ]);
        // lấy luôn lượt mới nhất: nối xong là thấy kết quả, sai tên artifact cũng biết ngay
        $this->flash($source, $fetcher->check($source, 1), CiFetcher::text($source->provider, 'saved'));

        return back();
    }

    public function toggle(Request $request, Project $project, CiFetcher $fetcher): RedirectResponse
    {
        $this->authorize('update', $project);
        $on = (bool) $request->validate(['is_active' => ['required', 'boolean']])['is_active'];
        $fetcher->toggle($this->source($project), $request->user(), $on);
        Inertia::flash('toast', ['type' => 'success', 'message' => __($on ? 'automation.github.resumed' : 'automation.github.paused')]);

        return back();
    }

    public function fetch(Project $project, CiFetcher $fetcher): RedirectResponse
    {
        $this->authorize('manageRuns', $project);
        set_time_limit(300);
        $source = $this->source($project);
        $this->flash($source, $fetcher->check($source, self::NOW, retry: true));

        return back();
    }

    public function destroy(Request $request, Project $project, CiFetcher $fetcher): RedirectResponse
    {
        $this->authorize('update', $project);
        $fetcher->disconnect($this->source($project), $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('automation.github.disconnected')]);

        return back();
    }

    private function source(Project $project): AutomationSource
    {
        return AutomationSource::query()->where('project_id', $project->id)->firstOrFail()->setRelation('project', $project);
    }

    /** @param  array{imported: int, skipped: int, failed: int, error: string|null, busy: bool}  $done */
    private function flash(AutomationSource $source, array $done, string $before = ''): void
    {
        [$type, $text] = match (true) {
            $done['busy'] => ['info', __('automation.github.busy')],
            $done['error'] !== null => ['error', CiFetcher::text($source->provider, 'error.'.$done['error'])],
            $done['imported'] > 0 => ['success', __('automation.github.imported', ['count' => $done['imported']])],
            $done['failed'] + $done['skipped'] > 0 => ['warning', __('automation.github.none_taken')],
            default => ['success', __('automation.github.nothing_new')],
        };
        Inertia::flash('toast', ['type' => $type, 'message' => trim("{$before} {$text}")]);
    }
}
