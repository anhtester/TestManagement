import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

/** Đang có lệnh ghi (tạo, sửa, xoá) chờ server trả lời */
export function useSending(): boolean {
    const [sending, setSending] = useState(false);

    useEffect(() => {
        const stops = [
            router.on(
                'start',
                (e) => e.detail.visit.method !== 'get' && setSending(true),
            ),
            router.on(
                'finish',
                (e) => e.detail.visit.method !== 'get' && setSending(false),
            ),
        ];

        return () => stops.forEach((stop) => stop());
    }, []);

    return sending;
}
