<?php

namespace App\Queries;

use App\Models\Project;
use App\Models\Requirement;
use App\Models\TestCase;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/** Lọc requirement: module, group (số của Story, hoặc none), status, platform, covered, q. */
class RequirementQuery extends AssetQuery
{
    /** Giá trị "không có Story" của bộ lọc Story */
    public const NO_STORY = 'none';

    /**
     * @param  array<string, string>  $filters
     * @return LengthAwarePaginator<int, int>
     */
    public static function page(Request $request, Project $project, array $filters, int $perPage = self::PER_PAGE): LengthAwarePaginator
    {
        return self::pageOfIds($request, self::filtered($project, $filters), 'req_id', ['title'], $filters['q'] ?? '', $filters['open'] ?? '', $perPage);
    }

    /**
     * @param  array<string, string>  $filters
     * @return Builder<Requirement>
     */
    public static function filtered(Project $project, array $filters): Builder
    {
        $f = fn (string $key) => $filters[$key] ?? '';

        return Requirement::query()->where('requirements.project_id', $project->id)
            ->when($f('module') !== '', fn ($q) => $q->whereIn('requirements.module_id', $project->modules()->reorder()->where('prefix', $f('module'))->select('id')))
            ->when($f('group') === self::NO_STORY, fn ($q) => $q->whereDoesntHave('story'))
            ->when(ctype_digit($f('group')), fn ($q) => $q->where('requirements.story_id', (int) $f('group')))
            ->when($f('status') !== '', fn ($q) => $q->where('requirements.status', $f('status')))
            ->when($f('platform') !== '', fn ($q) => $q->whereJsonContains('requirements.platforms', $f('platform')))
            ->when($f('covered') === 'yes', fn ($q) => $q->whereHas('testCases', self::inUse(...)))
            ->when($f('covered') === 'no', fn ($q) => $q->whereDoesntHave('testCases', self::inUse(...)));
    }

    /**
     * Test case Deprecated không tính là phủ.
     *
     * @param  Builder<TestCase>  $query
     */
    public static function inUse(Builder $query): void
    {
        $query->where('test_cases.is_deprecated', false);
    }
}
