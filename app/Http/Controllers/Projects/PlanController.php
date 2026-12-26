<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Controller;
use App\Models\Milestone;
use App\Models\Module;
use App\Models\Project;
use App\Models\TestCase;
use App\WorkItems\TicketText;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Phần chung của các màn Kế hoạch: mốc release, bộ test, checklist. */
abstract class PlanController extends Controller
{
    /** @return array<string, mixed> */
    protected function shared(Request $request, Project $project): array
    {
        return [
            'project' => ProjectController::projectProps($project),
            'can' => ProjectController::abilities($request->user(), $project),
            'modules' => fn () => $project->modules()->withExists('testCases')->get()->map(fn (Module $m) => ['id' => $m->id, 'prefix' => $m->prefix, 'name' => $m->name, 'has_cases' => (bool) $m->getAttribute('test_cases_exists')]),
        ];
    }

    /**
     * Mốc còn mở, để gắn lần chạy vào.
     *
     * @return list<array{id: int, slug: string, name: string}>
     */
    public static function openMilestones(Project $project, ?int $current = null): array
    {
        return array_values(Milestone::query()->where('project_id', $project->id)->where(fn ($q) => $q->where('status', '!=', 'done')->orWhere('id', $current))
            ->orderByRaw("case status when 'active' then 0 else 1 end")->orderByRaw('due_on is null')->orderBy('due_on')->orderBy('id')->get()
            ->map(fn (Milestone $m) => ['id' => $m->id, 'slug' => $m->slug, 'name' => $m->name])->all());
    }

    /** @return array<int, string> */
    public static function tags(Project $project): array
    {
        return TestCase::query()->where('project_id', $project->id)->whereNotNull('tags')->toBase()->distinct()->pluck('tags')
            ->flatMap(fn ($json) => (array) json_decode((string) $json, true))->filter(fn ($tag) => is_string($tag) && $tag !== '')
            ->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
    }

    /** @param  array<string, mixed>  $texts */
    protected function checkText(Request $request, array $texts): void
    {
        TicketText::check($request, array_filter($texts, is_string(...)));
    }

    /** @param  array<string, string|int>  $with */
    protected function toast(string $key, array $with = []): void
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __($key, $with)]);
    }
}
