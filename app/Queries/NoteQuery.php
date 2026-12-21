<?php

namespace App\Queries;

use App\Models\ModuleNote;
use App\Models\Project;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/** Lọc AMB hoặc RISK của project: module, status, level, q. */
class NoteQuery extends AssetQuery
{
    /**
     * @param  array<string, string>  $filters
     * @return LengthAwarePaginator<int, int>
     */
    public static function page(Request $request, Project $project, string $kind, array $filters, int $perPage = self::PER_PAGE): LengthAwarePaginator
    {
        return self::pageOfIds($request, self::filtered($project, $kind, $filters), 'code', ['title'], $filters['q'] ?? '', $filters['open'] ?? '', $perPage);
    }

    /**
     * @param  array<string, string>  $filters
     * @return Builder<ModuleNote>
     */
    public static function filtered(Project $project, string $kind, array $filters): Builder
    {
        $f = fn (string $key) => $filters[$key] ?? '';

        return ModuleNote::query()->where('module_notes.project_id', $project->id)->where('module_notes.kind', $kind)
            ->when($f('module') !== '', fn ($q) => $q->whereIn('module_notes.module_id', $project->modules()->reorder()->where('prefix', $f('module'))->select('id')))
            ->when($f('status') !== '', fn ($q) => $q->where('module_notes.status', $f('status')))
            ->when($f('level') !== '', fn ($q) => $q->where('module_notes.level', $f('level')));
    }
}
