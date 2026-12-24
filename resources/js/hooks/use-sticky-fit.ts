import { useEffect } from 'react';

/**
 * Cột dính có thanh cuộn riêng (cây, chi tiết, danh sách chat, mục lục): khung chỉ cao tới đáy màn hình tính từ chỗ nó
 * đang đứng (biến CSS --fit-top), không phải từ mép trên như lúc đã dính. Trang chưa cuộn thì cột còn nằm thấp, nếu cao
 * theo mức lúc dính thì đáy cột lọt ra ngoài màn hình; cột lại chặn cuộn lan (overscroll-behavior: contain) nên phần cuối
 * không bao giờ cuộn tới được (người dùng báo 22-12-2026 ở màn test case).
 */
const SELECTOR = '.split__tree, .split__detail, .chat-list, .doc-toc';

export function useStickyFit(): void {
    useEffect(() => {
        let frame = 0;

        const update = () => {
            frame = 0;
            document.querySelectorAll<HTMLElement>(SELECTOR).forEach((el) => {
                const top = `${Math.max(0, Math.round(el.getBoundingClientRect().top))}px`;

                if (el.style.getPropertyValue('--fit-top') !== top) {
                    el.style.setProperty('--fit-top', top);
                }
            });
            // Kanban không dính: cần chỗ đứng tính từ đầu trang, không đổi khi cuộn
            document.querySelectorAll<HTMLElement>('.kanban').forEach((el) => {
                const top = `${Math.round(el.getBoundingClientRect().top + window.scrollY)}px`;

                if (el.style.getPropertyValue('--page-top') !== top) {
                    el.style.setProperty('--page-top', top);
                }
            });
        };
        const schedule = () => {
            if (frame === 0) {
                frame = requestAnimationFrame(update);
            }
        };

        update();
        window.addEventListener('scroll', schedule, { passive: true });
        window.addEventListener('resize', schedule);
        // nội dung phía trên đổi cao, mở / đóng chi tiết, chuyển trang: chỗ đứng của cột đổi theo
        const resized = new ResizeObserver(schedule);
        resized.observe(document.body);
        const changed = new MutationObserver(schedule);
        changed.observe(document.body, { childList: true, subtree: true });

        return () => {
            cancelAnimationFrame(frame);
            window.removeEventListener('scroll', schedule);
            window.removeEventListener('resize', schedule);
            resized.disconnect();
            changed.disconnect();
        };
    }, []);
}
