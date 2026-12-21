import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

/** Bộ lọc nằm trên địa chỉ trang: ô tìm chờ ngừng gõ rồi mới lọc, các ô khác lọc ngay. */
export function useFilters<K extends string>(
    url: string,
    filters: Record<K | 'q', string>,
) {
    const [q, setQ] = useState(filters.q);
    const apply = (next: Partial<Record<K | 'q', string>>) =>
        router.get(
            url,
            Object.fromEntries(
                Object.entries({ ...filters, q, ...next }).filter(
                    ([, value]) => value !== '',
                ),
            ) as Record<string, string>,
            { preserveState: true, preserveScroll: true, replace: true },
        );
    const latest = useRef(apply);
    useEffect(() => {
        latest.current = apply;
    });
    useEffect(() => {
        if (q === filters.q) {
            return;
        }

        const timer = setTimeout(
            () => latest.current({ q } as Record<K | 'q', string>),
            350,
        );

        return () => clearTimeout(timer);
    }, [q, filters.q]);

    const { q: _, ...others } = filters as Record<string, string>;

    return {
        q,
        setQ,
        apply,
        /** Số ô lọc đang bật, không kể ô tìm */
        active: Object.values(others).filter((v) => v !== '').length,
        filtered: Object.values(filters).some((v) => v !== ''),
        clear: () => {
            setQ('');
            router.get(url, {}, { preserveState: true, replace: true });
        },
    };
}
