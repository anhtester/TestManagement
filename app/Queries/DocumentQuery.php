<?php

namespace App\Queries;

use App\Models\Module;
use App\Models\Project;
use App\Models\ProjectDocument;
use App\Support\Search;
use App\Support\Sort;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/** Lọc, tìm, phân trang kho Tài liệu, dùng chung cho web, REST API và MCP. */
class DocumentQuery extends AssetQuery
{
    /** Giá trị lọc cho tài liệu không thuộc module nào */
    public const NO_MODULE = '-';

    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        return self::COMMON;
    }

    /**
     * Tìm ở tên, đường dẫn và nội dung; mục khớp ngay ở tên đứng trước. Mục có ?open mà không có ?page thì mở trang chứa mục đó.
     *
     * @param  array<string, string>  $filters
     * @return LengthAwarePaginator<int, int> trang chỉ gồm id
     */
    public static function page(Request $request, Project $project, array $filters, int $perPage = self::PER_PAGE, bool $sortable = false): LengthAwarePaginator
    {
        $words = Search::words($filters['q'] ?? '');
        $query = self::filtered($project, $filters);
        $columns = $sortable ? self::sortColumns() : [];
        $sorted = Sort::of($request, $columns) !== null;
        $rows = Sort::apply((clone $query)->orderBy('path'), $request, $columns)->toBase()->get(['id', 'path', 'title']);

        if ($words !== []) {
            // nội dung dài: để CSDL tìm, chỉ lấy id về
            Search::inDatabase($query, $filters['q'], 'content', 'path', 'title');
            $inText = $query->pluck('id')->flip();
            [$named, $rest] = $rows->partition(fn ($row) => Search::matches($words, $row->path, $row->title));
            // đang chọn cột sắp thì giữ đúng thứ tự đó, không đưa mục khớp tên lên đầu
            $rows = $sorted
                ? $rows->filter(fn ($row) => $inText->has($row->id) || Search::matches($words, $row->path, $row->title))->values()
                : $named->concat($rest->filter(fn ($row) => $inText->has($row->id)))->values();
        }

        $page = max(1, $request->integer('page', 1));

        if (($filters['open'] ?? '') !== '' && ! $request->has('page')) {
            $index = $rows->search(fn ($row) => $row->path === $filters['open']);
            $page = $index === false ? 1 : intdiv((int) $index, $perPage) + 1;
        }

        return (new LengthAwarePaginator(
            $rows->forPage($page, $perPage)->pluck('id')->map(fn ($id) => (int) $id)->values(),
            $rows->count(), $perPage, $page, ['path' => $request->url()],
        ))->appends($request->except(['page', 'open']));
    }

    /** @return array<string, string|Closure> */
    private static function sortColumns(): array
    {
        return [
            'item' => 'path',
            'module' => Sort::blankLast('project_documents.module_id', Module::query()->select('prefix')->whereColumn('modules.id', 'project_documents.module_id')),
            'updated_at' => 'updated_at',
        ];
    }

    /**
     * @param  array<string, string>  $filters
     * @return Builder<ProjectDocument>
     */
    public static function filtered(Project $project, array $filters): Builder
    {
        $module = $filters['module'] ?? '';

        return ProjectDocument::query()->where('project_id', $project->id)
            ->when($module === self::NO_MODULE, fn ($q) => $q->whereNull('module_id'))
            ->when(! in_array($module, ['', self::NO_MODULE], true), fn ($q) => $q->whereIn('module_id', $project->modules()->reorder()->where('prefix', $module)->select('id')));
    }
}
