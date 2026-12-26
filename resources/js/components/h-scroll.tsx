import { useEffect, useRef, useState } from 'react';
import type { ComponentProps } from 'react';

/**
 * Khung cuộn ngang có thanh cuộn mỏng dính đáy màn hình: khung cao hơn màn hình vẫn kéo ngang được ngay, không phải
 * cuộn xuống tận cùng (người dùng yêu cầu 25-12-2026 ở Kanban). Thanh ẩn, rê chuột vào khung hoặc đang cuộn mới hiện. Thanh của trình duyệt ở đáy khung được ẩn đi;
 * nội dung vừa khung thì không có thanh nào. Thuộc tính truyền vào là của khung cuộn.
 */
export default function HScroll({ children, ...props }: ComponentProps<'div'>) {
    const frame = useRef<HTMLDivElement>(null);
    const rail = useRef<HTMLDivElement>(null);
    const synced = useRef(0);
    /** Bề rộng nội dung; 0 là vừa khung */
    const [width, setWidth] = useState(0);

    useEffect(() => {
        const el = frame.current;

        if (!el) {
            return;
        }

        const measure = () =>
            setWidth(
                // cộng phần chênh, để hai bên có cùng quãng cuộn dù khung có viền
                el.scrollWidth > el.clientWidth + 1
                    ? el.offsetWidth + el.scrollWidth - el.clientWidth
                    : 0,
            );
        const sized = new ResizeObserver(measure);
        const watch = () => {
            sized.disconnect();
            sized.observe(el);
            [...el.children].forEach((child) => sized.observe(child));
        };
        // thêm, bớt cột thì đo lại
        const changed = new MutationObserver(watch);

        watch();
        changed.observe(el, { childList: true });

        return () => {
            sized.disconnect();
            changed.disconnect();
        };
    }, []);

    // thanh vừa hiện hay đổi bề rộng: đứng đúng chỗ khung đang cuộn tới
    useEffect(() => {
        if (width > 0 && rail.current && frame.current) {
            rail.current.scrollLeft = frame.current.scrollLeft;
            synced.current = rail.current.scrollLeft;
        }
    }, [width]);

    /**
     * Sự kiện scroll tới trễ một nhịp: bên vừa được gán cũng báo lại, lúc đó bên kia đã đi tiếp. Nhớ chỗ vừa gán để bỏ
     * qua tiếng vọng đó, nếu không đang lăn chuột sẽ bị giật lùi.
     */
    const follow = (from: HTMLElement | null, to: HTMLElement | null) => {
        if (!from || !to || Math.abs(from.scrollLeft - synced.current) < 1) {
            return;
        }

        to.scrollLeft = from.scrollLeft;
        synced.current = to.scrollLeft;
    };

    return (
        <div className="hscroll">
            <div
                ref={frame}
                {...props}
                onScroll={(e) => {
                    if (e.target === e.currentTarget) {
                        follow(frame.current, rail.current);
                    }
                }}
            >
                {children}
            </div>
            {width > 0 && (
                <div
                    ref={rail}
                    className="hscroll__rail"
                    aria-hidden="true"
                    tabIndex={-1}
                    data-test="h-scroll"
                    onScroll={() => follow(rail.current, frame.current)}
                >
                    <div style={{ width }} />
                </div>
            )}
        </div>
    );
}
