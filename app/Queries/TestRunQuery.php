<?php

namespace App\Queries;

use App\Enums\Platform;
use App\Models\Project;
use App\Models\TestRun;
use App\Support\Search;
use App\Support\Sort;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/** Lọc lần chạy cho web, REST API và MCP. */
class TestRunQuery
{
    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'platform' => ['nullable', Rule::enum(Platform::class)],
            'status' => ['nullable', Rule::in(['open', 'done'])],
            'module' => ['nullable', 'string', 'max:30'],
            'result' => ['nullable', Rule::in(['fail', 'blocked', 'untested'])], // lần chạy còn ít nhất một mục như vậy
        ];
    }

    /** @return array<string, string|Closure> cột cho sắp trên bảng ở web */
    public static function sortColumns(): array
    {
        return [
            'run' => 'number',
            'status' => Sort::rank('status', ['open', 'done']),
            'platform' => 'platform',
            'date' => fn (Builder $query, string $dir) => $query->orderByRaw('coalesce(started_at, created_at) '.($dir === 'desc' ? 'desc' : 'asc')),
        ];
    }

    /**
     * @param  array<string, string>  $filters
     * @return Builder<TestRun>
     */
    public static function filtered(Project $project, array $filters): Builder
    {
        $f = fn (string $key) => $filters[$key] ?? '';
        $words = Search::words($f('q'));
        $query = TestRun::query()->where('project_id', $project->id)
            ->when($f('platform') !== '', fn ($q) => $q->where('platform', $f('platform')))
            ->when($f('status') !== '', fn ($q) => $q->where('status', $f('status')))
            ->when($f('module') !== '', fn ($q) => $q->whereIn('module_id', $project->modules()->reorder()->where('prefix', $f('module'))->select('id')))
            ->when($f('result') !== '', fn ($q) => $q->whereHas('results', fn ($r) => $f('result') === 'untested' ? $r->whereNull('result') : $r->where('result', $f('result'))));

        if ($words === []) {
            return $query;
        }

        $found = TestRun::query()->where('project_id', $project->id)->toBase()->get(['id', 'number', 'name', 'external_code', 'environment', 'build'])
            ->filter(fn ($r) => Search::matches($words, "{$project->code}-R{$r->number}", $r->name, $r->external_code, $r->environment, $r->build))->pluck('id');

        return $query->whereIn('id', $found);
    }
}
