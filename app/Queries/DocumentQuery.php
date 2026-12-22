<?php

namespace App\Queries;

use App\Models\Project;
use App\Models\ProjectDocument;
use App\Support\Search;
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
     * Tìm ở tên và đường dẫn trước, rồi tới nội dung. Mục có ?open mà không có ?page thì mở trang chứa mục đó.
     *
     * @param  array<string, string>  $filters
     * @return LengthAwarePaginator<int, int> trang chỉ gồm id
     */
    public static function page(Request $request, Project $project, array $filters, int $perPage = self::PER_PAGE): LengthAwarePaginator
    {
        $words = Search::words($filters['q'] ?? '');
        $query = self::filtered($project, $filters);
        $rows = (clone $query)->orderBy('path')->toBase()->get(['id', 'path', 'title']);

        if ($words !== []) {
            // nội dung dài: để CSDL tìm, chỉ lấy id về
            $inText = $query->where('content', 'like', '%'.addcslashes(trim($filters['q']), '%_\\').'%')->pluck('id')->flip();
            [$named, $rest] = $rows->partition(fn ($row) => Search::matches($words, $row->path, $row->title));
            $rows = $named->concat($rest->filter(fn ($row) => $inText->has($row->id)))->values();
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
