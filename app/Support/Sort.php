<?php

namespace App\Support;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Sắp xếp theo cột của bảng trên web: ?sort=<mã cột>&dir=asc|desc. Cột lạ thì bỏ qua, danh sách giữ thứ tự mặc định.
 * Thứ tự đã chọn đứng trước, thứ tự sẵn có của truy vấn phân xử các dòng bằng nhau, nhờ vậy phân trang không trùng dòng.
 * REST API và MCP không dùng.
 */
final class Sort
{
    /**
     * @param  array<string, mixed>  $columns  mã cột => cách xếp
     * @return array{0: string, 1: 'asc'|'desc'}|null mã cột và chiều, khi địa chỉ chọn một cột sắp được
     */
    public static function of(Request $request, array $columns): ?array
    {
        $key = $request->query('sort');

        return is_string($key) && isset($columns[$key]) ? [$key, $request->query('dir') === 'desc' ? 'desc' : 'asc'] : null;
    }

    /**
     * @template T of Builder
     *
     * @param  T  $query
     * @param  array<string, string|Closure>  $columns  mã cột => tên cột trong CSDL, hoặc hàm (query, 'asc'|'desc')
     * @return T
     */
    public static function apply(Builder $query, Request $request, array $columns): Builder
    {
        if (($sort = self::of($request, $columns)) === null) {
            return $query;
        }

        [$key, $dir] = $sort;
        $base = $query->getQuery();
        [$orders, $bindings] = [$base->orders ?? [], $base->bindings['order']];
        $base->reorder();

        $column = $columns[$key];
        $column instanceof Closure ? $column($query, $dir) : $query->orderBy($column, self::direction($dir));

        $base->orders = [...($base->orders ?? []), ...$orders];
        $base->bindings['order'] = [...$base->bindings['order'], ...$bindings];

        return $query;
    }

    /** @return 'asc'|'desc' */
    public static function direction(string $dir): string
    {
        return $dir === 'desc' ? 'desc' : 'asc';
    }

    /**
     * Xếp theo thứ bậc (Low < Medium < High < Critical) thay vì theo chữ cái; giá trị lạ hay để trống đứng dưới cùng.
     *
     * @param  literal-string  $column
     * @param  list<string>  $lowToHigh
     */
    public static function rank(string $column, array $lowToHigh): Closure
    {
        $sql = "case {$column}".str_repeat(' when ? then ?', count($lowToHigh)).' else 0 end';
        $bindings = [];

        foreach ($lowToHigh as $i => $value) {
            array_push($bindings, $value, $i + 1);
        }

        return function (Builder $query, string $dir) use ($sql, $bindings): void {
            $query->orderByRaw($sql.' '.self::direction($dir), $bindings);
        };
    }

    /**
     * Xếp theo một giá trị có thể trống (hạn, người làm): dòng trống luôn nằm cuối, dù xếp chiều nào.
     *
     * @param  literal-string  $column  cột quyết định dòng nào trống
     * @param  Builder<*>|null  $by  truy vấn con lấy giá trị đem so, khi $column chỉ là khoá ngoại
     */
    public static function blankLast(string $column, ?Builder $by = null): Closure
    {
        return function (Builder $query, string $dir) use ($column, $by): void {
            $query->orderByRaw("case when {$column} is null then 1 else 0 end")->orderBy($by ?? $column, self::direction($dir));
        };
    }

    /**
     * Sắp một danh sách đã nằm trong bộ nhớ. Dòng bằng nhau giữ thứ tự cũ, dòng trống luôn nằm cuối.
     *
     * @template T
     *
     * @param  list<T>  $rows
     * @param  array<string, Closure(T): (int|float|string|null)>  $columns
     * @return list<T>
     */
    public static function rows(array $rows, Request $request, array $columns): array
    {
        if (($sort = self::of($request, $columns)) === null) {
            return $rows;
        }

        [$key, $dir] = $sort;
        $value = $columns[$key];

        usort($rows, function ($a, $b) use ($value, $dir): int {
            [$x, $y] = [$value($a), $value($b)];

            if ($x === null || $y === null) {
                return ($x === null) <=> ($y === null);
            }

            $order = is_string($x) || is_string($y) ? strnatcasecmp((string) $x, (string) $y) : $x <=> $y;

            return $dir === 'desc' ? -$order : $order;
        });

        return $rows;
    }
}
