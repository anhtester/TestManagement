import { router } from '@inertiajs/react';
import { useState } from 'react';
import { createPendingFilters } from '@/lib/pending-filters';

type Filters = Record<string, string>;

/** Đổi bộ lọc nằm trên địa chỉ trang. Đổi nhanh nhiều ô liền nhau vẫn giữ đủ, dù server chưa trả lời lượt trước. */
export function useFilterVisit() {
    const [pending] = useState(createPendingFilters<Filters>);

    return (
        url: string,
        /** Bộ lọc và cột đang sắp của trang */
        shown: Filters,
        change: Partial<Filters>,
        /** Chỉ tải lại các phần này */
        only?: string[],
    ): void => {
        const wanted = pending.next(shown, change);

        router.get(
            url,
            Object.fromEntries(
                Object.entries(wanted).filter(([, value]) => value !== ''),
            ),
            {
                ...(only ? { only } : {}),
                preserveState: true,
                preserveScroll: true,
                replace: true,
                // trang lấy từ bản tải sẵn thì Inertia không báo onFinish
                onSuccess: () => pending.done(wanted),
                onFinish: () => pending.done(wanted),
            },
        );
    };
}
