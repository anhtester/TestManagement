<?php

namespace App\Queries;

use App\Models\Project;
use App\Models\RequirementChange;
use App\Support\Search;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/** Nhật ký thay đổi của tài liệu requirement, mới nhất trước. Lọc: module, q. */
class ChangeQuery
{
    /**
     * @param  array<string, string>  $filters
     * @return LengthAwarePaginator<int, RequirementChange>
     */
    public static function page(Request $request, Project $project, array $filters, int $perPage = AssetQuery::PER_PAGE): LengthAwarePaginator
    {
        $module = $filters['module'] ?? '';
        $words = Search::words($filters['q'] ?? '');

        $rows = RequirementChange::query()->where('project_id', $project->id)
            ->when($module !== '', fn ($q) => $q->whereIn('module_id', $project->modules()->reorder()->where('prefix', $module)->select('id')))
            ->with('module')->orderByDesc('changed_on')->orderByDesc('changed_time')->orderBy('id')->get();

        if ($words !== []) {
            $rows = $rows->filter(fn (RequirementChange $c) => Search::matches(
                $words, $c->summary, $c->type, $c->source, $c->affected_requirements, $c->affected_test_cases,
            ))->values();
        }

        $page = max(1, $request->integer('page', 1));

        return (new LengthAwarePaginator($rows->forPage($page, $perPage)->values(), $rows->count(), $perPage, $page, ['path' => $request->url()]))
            ->appends($request->except('page'));
    }
}
