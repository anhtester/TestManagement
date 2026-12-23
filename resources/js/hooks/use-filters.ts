import { router } from '@inertiajs/react';
import { useSearchBox } from '@/hooks/use-search-box';
import { useSort } from '@/hooks/use-sort';

/** Bộ lọc nằm trên địa chỉ trang: ô tìm chờ ngừng gõ rồi mới lọc, các ô khác lọc ngay. */
export function useFilters<K extends string>(
    url: string,
    filters: Record<K | 'q', string>,
) {
    const sort = useSort();
    const visit = (next: Partial<Record<K | 'q', string>>) =>
        router.get(
            url,
            Object.fromEntries(
                Object.entries({ ...filters, ...sort.params, ...next }).filter(
                    ([, value]) => value !== '',
                ),
            ) as Record<string, string>,
            { preserveState: true, preserveScroll: true, replace: true },
        );
    const search = useSearchBox(filters.q, (q) =>
        visit({ q } as Partial<Record<K | 'q', string>>),
    );
    const q = search.q;
    const apply = (next: Partial<Record<K | 'q', string>>) => {
        search.send(next.q ?? q);
        visit({ q, ...next });
    };

    const { q: _, ...others } = filters as Record<string, string>;

    return {
        q,
        setQ: search.type,
        apply,
        /** Số ô lọc đang bật, không kể ô tìm */
        active: Object.values(others).filter((v) => v !== '').length,
        filtered: Object.values(filters).some((v) => v !== ''),
        clear: () => {
            search.send('');
            router.get(url, sort.params, {
                preserveState: true,
                replace: true,
            });
        },
    };
}
