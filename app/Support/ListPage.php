<?php

namespace App\Support;

use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Giữ người dùng đúng chỗ trong danh sách trên web. REST API và MCP không dùng: trang vượt quá cuối phải trả rỗng để
 * agent biết là hết.
 */
class ListPage
{
    /**
     * Trang đang xem hết mục (vừa xoá hoặc sửa hàng loạt ở trang cuối) thì lấy trang cuối còn lại.
     *
     * @template T of LengthAwarePaginator
     *
     * @param  Closure(): T  $query
     * @return T
     */
    public static function clamp(Request $request, Closure $query): LengthAwarePaginator
    {
        $page = $query();

        if ($page->currentPage() > 1 && count($page->items()) === 0) {
            $request->query->set('page', (string) $page->lastPage());
            $page = $query();
        }

        return $page;
    }

    /**
     * Xoá xong về đúng danh sách đang xem: giữ bộ lọc và trang, chỉ bỏ mục đang mở. Không biết đang xem gì thì về $fallback.
     */
    public static function back(string $list, string $fallback): RedirectResponse
    {
        $previous = parse_url((string) url()->previous()) ?: [];

        if (($previous['path'] ?? '') !== parse_url(url($list), PHP_URL_PATH)) {
            return redirect($fallback);
        }

        parse_str($previous['query'] ?? '', $query);
        unset($query['open']);

        return redirect($list.($query === [] ? '' : '?'.http_build_query($query)));
    }
}
