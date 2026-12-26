import { useEffect } from 'react';

/**
 * Cột dính có thanh cuộn riêng (cây, chi tiết, danh sách chat, mục lục): khung chỉ cao tới đáy màn hình tính từ chỗ nó
 * đang đứng (biến CSS --fit-top), không phải từ mép trên như lúc đã dính. Trang chưa cuộn thì cột còn nằm thấp, nếu cao
 * theo mức lúc dính thì đáy cột lọt ra ngoài màn hình; cột lại chặn cuộn lan (overscroll-behavior: contain) nên phần cuối
 * không bao giờ cuộn tới được (người dùng báo 22-12-2026 ở màn test case).
 *
 * Khung chia cột nhận thêm --fit-need: chiều cao nội dung của cột dài nhất. Cột cao dần theo chỗ đứng, nên nếu cột kia ngắn
 * thì trang chỉ dài thêm đúng bằng quãng vừa cuộn, lăn chuột ì từng chút (người dùng báo 26-12-2026); CSS dùng biến này để
 * trang dài sẵn đủ cho cột cuộn tới chỗ dính.
 */
const SELECTOR = '.split__tree, .split__detail, .chat-list, .doc-toc';

function put(el: HTMLElement, name: string, px: number): void {
    if (el.style.getPropertyValue(name) !== `${px}px`) {
        el.style.setProperty(name, `${px}px`);
    }
}

export function useStickyFit(): void {
    useEffect(() => {
        let frame = 0;

        const update = () => {
            frame = 0;
            const needs = new Map<HTMLElement, number>();
            // đo hết rồi mới ghi, để trình duyệt chỉ tính bố cục một lần
            const tops = [
                ...document.querySelectorAll<HTMLElement>(SELECTOR),
            ].map((el) => {
                const frame = el.parentElement;

                if (frame) {
                    needs.set(
                        frame,
                        Math.max(
                            needs.get(frame) ?? 0,
                            el.scrollHeight + el.offsetHeight - el.clientHeight,
                        ),
                    );
                }

                return [
                    el,
                    Math.max(0, Math.round(el.getBoundingClientRect().top)),
                ] as const;
            });

            tops.forEach(([el, top]) => put(el, '--fit-top', top));
            needs.forEach((need, frame) => put(frame, '--fit-need', need));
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
