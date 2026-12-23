<?php

namespace App\Queries;

use App\Enums\NoteLevel;
use App\Enums\NoteStatus;
use App\Models\ModuleNote;
use App\Models\Project;
use App\Models\User;
use App\Support\Sort;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;

/** Lọc AMB hoặc RISK của project: module, status, level, q. */
class NoteQuery extends AssetQuery
{
    /**
     * Bộ lọc nhận từ REST API và MCP.
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        return [...self::COMMON,
            'status' => ['nullable', Rule::enum(NoteStatus::class)],
            'level' => ['nullable', Rule::enum(NoteLevel::class)],
            'assignee' => ['nullable', 'string', 'regex:/^(none|me|\d{1,18})$/'],
        ];
    }

    /**
     * @param  array<string, string>  $filters
     * @return LengthAwarePaginator<int, int>
     */
    public static function page(Request $request, Project $project, string $kind, array $filters, int $perPage = self::PER_PAGE, bool $sortable = false): LengthAwarePaginator
    {
        return self::pageOfIds($request, self::filtered($project, $kind, $filters), 'code', ['title'], $filters['q'] ?? '', $filters['open'] ?? '', $perPage, $sortable ? self::sortColumns() : []);
    }

    /** @return array<string, string|Closure> */
    private static function sortColumns(): array
    {
        return [
            'item' => self::itemOrder('module_notes.code'),
            'status' => Sort::rank('module_notes.status', ['open', 'answered', 'skipped']),
            'level' => Sort::rank('module_notes.level', ['low', 'medium', 'elevated', 'high']),
            'assignee' => Sort::blankLast('module_notes.assignee_id', User::query()->select('name')->whereColumn('users.id', 'module_notes.assignee_id')),
        ];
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
            ->when($f('level') !== '', fn ($q) => $q->where('module_notes.level', $f('level')))
            ->when($f('assignee') === 'none', fn ($q) => $q->whereNull('module_notes.assignee_id'))
            ->when($f('assignee') === 'me', fn ($q) => $q->where('module_notes.assignee_id', auth()->id()))
            ->when(ctype_digit($f('assignee')), fn ($q) => $q->where('module_notes.assignee_id', (int) $f('assignee')));
    }
}
