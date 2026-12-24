import { useLayoutEffect, useRef } from 'react';

/**
 * Khung cuộn ngang mở ra ở tận cùng bên phải, chỗ có số mới nhất. Khung đổi bề rộng (cột co giãn theo bố cục, đổi cỡ cửa
 * sổ) thì về lại cuối; người dùng tự cuộn thì giữ nguyên.
 */
export function useScrollEnd<T extends HTMLElement>(count: number) {
    const frame = useRef<T>(null);

    useLayoutEffect(() => {
        const el = frame.current;

        if (!el) {
            return;
        }

        const end = () => {
            el.scrollLeft = el.scrollWidth;
        };
        end();
        const observer = new ResizeObserver(end);
        observer.observe(el);

        return () => observer.disconnect();
    }, [count]);

    return frame;
}
