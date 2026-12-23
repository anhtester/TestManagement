<?php

namespace App\Queries;

use App\Models\ModuleNote;
use App\Models\Requirement;
use App\Models\TestCase;
use App\Support\Search;
use App\Support\Sort;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Phần chung của danh sách requirement, test case, AMB và RISK, dùng cho web, REST API và MCP: tìm, phân trang, mở đúng trang
 * có mục đang xem.
 */
abstract class AssetQuery
{
    public const PER_PAGE = 50;

    protected const COMMON = ['module' => ['nullable', 'string', 'max:30'], 'q' => ['nullable', 'string', 'max:100']];

    /**
     * Danh sách đã lọc, theo thứ tự module rồi tới số trong mã. Tìm bằng PHP trên vài cột ngắn (Search), nên chỉ lấy đúng
     * các cột đó; nội dung đầy đủ chỉ đọc cho một trang.
     *
     * Địa chỉ có ?open=<mã> mà không có ?page thì mở trang chứa mục đó (link từ màn khác tới).
     *
     * @template T of Requirement|TestCase|ModuleNote
     *
     * @param  Builder<T>  $query  đã lọc theo project và bộ lọc
     * @param  literal-string  $idColumn
     * @param  list<string>  $searchIn  các cột đem so với ô tìm
     * @param  array<string, string|Closure>  $sortable  cột cho sắp theo địa chỉ (chỉ web truyền vào)
     * @return LengthAwarePaginator<int, int> trang chỉ gồm id
     */
    protected static function pageOfIds(Request $request, Builder $query, string $idColumn, array $searchIn, string $q, string $open, int $perPage, array $sortable = []): LengthAwarePaginator
    {
        $table = $query->getModel()->getTable();
        $words = Search::words($q);
        $columns = ["{$table}.id", "{$table}.{$idColumn}", ...($words === [] ? [] : array_map(fn ($c) => "{$table}.{$c}", $searchIn))];

        $rows = Sort::apply($query->join('modules', 'modules.id', '=', "{$table}.module_id"), $request, $sortable)
            ->orderBy('modules.prefix')
            // mã dài hơn là số lớn hơn: TC_1000 đứng sau TC_999
            ->orderByRaw("length({$idColumn})")->orderBy("{$table}.{$idColumn}")
            ->toBase()->get($columns);

        if ($words !== []) {
            $rows = $rows->filter(fn ($row) => Search::matches($words, $row->{$idColumn}, ...array_map(
                fn ($c) => self::searchable($row->{$c}), $searchIn,
            )))->values();
        }

        $page = max(1, $request->integer('page', 1));

        if ($open !== '' && ! $request->has('page')) {
            $index = $rows->search(fn ($row) => $row->{$idColumn} === $open);
            $page = $index === false ? 1 : intdiv((int) $index, $perPage) + 1;
        }

        return (new LengthAwarePaginator(
            $rows->forPage($page, $perPage)->pluck('id')->map(fn ($id) => (int) $id)->values(),
            $rows->count(), $perPage, $page,
            ['path' => $request->url()],
        ))->appends($request->except(['page', 'open']));
    }

    /**
     * Cột mã: cùng cách xếp với thứ tự mặc định (module rồi số trong mã), đảo được.
     *
     * @param  literal-string  $idColumn  kèm tên bảng
     */
    protected static function itemOrder(string $idColumn): Closure
    {
        return function (Builder $query, string $dir) use ($idColumn): void {
            $dir = $dir === 'desc' ? 'desc' : 'asc';
            $query->orderBy('modules.prefix', $dir)->orderByRaw("length({$idColumn}) {$dir}")->orderBy($idColumn, $dir);
        };
    }

    /**
     * Trang kết quả gửi ra ngoài: id thay bằng nội dung từng dòng.
     *
     * @param  LengthAwarePaginator<int, int>  $page
     * @param  callable(int): array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public static function present(LengthAwarePaginator $page, callable $row): array
    {
        return [...$page->toArray(), 'data' => array_map($row, $page->items())];
    }

    /** Cột JSON (tag, REQ ID) đọc thẳng từ CSDL là chuỗi: "\u1ea1" phải về lại chữ có dấu mới tìm được */
    private static function searchable(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $decoded = str_starts_with($value, '[') ? json_decode($value, true) : null;

        return is_array($decoded) ? implode(' ', array_filter($decoded, 'is_string')) : $value;
    }
}
