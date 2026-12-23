import { router, usePage } from '@inertiajs/react';
import { useLocale } from '@/lib/i18n';

export type SortDir = 'asc' | 'desc';
export type SortValue = string | number | null | undefined;

/**
 * Sắp xếp theo cột nằm trên địa chỉ (?sort=<mã cột>&dir=asc|desc), nên giữ được khi đổi trang, mở mục và quay lại.
 * Bảng phân trang thì server sắp; bảng nạp đủ dòng (local) thì sắp ngay trên trình duyệt.
 */
export function useSort() {
    const { url } = usePage();
    const [path, search = ''] = url.split('?');
    const query = new URLSearchParams(search);
    const key = query.get('sort') ?? '';
    const dir: SortDir = query.get('dir') === 'desc' ? 'desc' : 'asc';

    return {
        key,
        dir,
        /** Đem theo khi trang tự dựng lại địa chỉ: đổi bộ lọc, mở hay đóng một mục */
        params: (key ? { sort: key, dir } : {}) as Record<string, string>,
        /** Bấm tiêu đề cột: chiều đầu, bấm nữa thì đảo, bấm lần ba về thứ tự mặc định. Luôn về trang 1. */
        toggle(column: string, first: SortDir = 'asc', local = false) {
            const next = new URLSearchParams(search);
            next.delete('page');

            if (key === column && dir !== first) {
                next.delete('sort');
                next.delete('dir');
            } else {
                next.set('sort', column);
                next.set(
                    'dir',
                    key !== column ? first : first === 'asc' ? 'desc' : 'asc',
                );
            }

            const target = next.size ? `${path}?${next}` : path;

            if (local) {
                router.replace({
                    url: target,
                    preserveState: true,
                    preserveScroll: true,
                });
            } else {
                router.get(
                    target,
                    {},
                    {
                        preserveState: true,
                        preserveScroll: true,
                        replace: true,
                    },
                );
            }
        },
    };
}

/** Sắp một bản sao của rows; dòng bằng nhau giữ thứ tự cũ, giá trị trống luôn nằm cuối. */
export function sortRows<T>(
    rows: T[],
    value: (row: T) => SortValue,
    dir: SortDir,
    locale: string,
): T[] {
    const sign = dir === 'desc' ? -1 : 1;

    return rows.toSorted((a, b) => {
        const x = value(a);
        const y = value(b);
        const blankX = x === null || x === undefined || x === '';
        const blankY = y === null || y === undefined || y === '';

        if (blankX || blankY) {
            return Number(blankX) - Number(blankY);
        }

        return (
            sign *
            (typeof x === 'number' && typeof y === 'number'
                ? x - y
                : String(x).localeCompare(String(y), locale, {
                      numeric: true,
                      sensitivity: 'base',
                  }))
        );
    });
}

/** Cho bảng nạp đủ dòng: trả về rows đã sắp theo cột đang chọn trên địa chỉ. */
export function useSortedRows<T>(
    rows: T[],
    values: Record<string, (row: T) => SortValue>,
): T[] {
    const { key, dir } = useSort();
    const locale = useLocale();
    const value = values[key];

    return value ? sortRows(rows, value, dir, locale) : rows;
}
