import { useEffect, useRef, useState } from 'react';

/** Tiêu đề qua khỏi mức này (tính từ mép trên) là đang đọc mục đó: thanh trên cùng 64px + khoảng chừa khi bấm mục lục */
const LINE = 120;

/**
 * Mục đang đọc trong một trang dài, để mục lục sáng theo khi cuộn.
 * ids: id của các tiêu đề, theo thứ tự trong trang. pick: gọi khi bấm một mục trong mục lục.
 */
export function useScrollSpy(ids: string[]): [string, (id: string) => void] {
    const [current, setCurrent] = useState(ids[0] ?? '');
    const picked = useRef(false);
    const key = ids.join(' ');

    useEffect(() => {
        const update = () => {
            if (picked.current) {
                return;
            }

            const { scrollHeight, clientHeight } = document.documentElement;
            const left = scrollHeight - clientHeight - window.scrollY;
            const room = Math.min(clientHeight, scrollHeight - clientHeight);
            // gần cuối trang, các mục ngắn không lên tới mép trên được nữa: hạ dần mức xuống đáy màn hình để mục nào cũng tới lượt
            const line =
                room > 0 && left < room
                    ? LINE + (clientHeight - LINE) * (1 - left / room) ** 3
                    : LINE;
            let found = '';

            for (const id of key.split(' ')) {
                const top = document
                    .getElementById(id)
                    ?.getBoundingClientRect().top;

                if (found && (top === undefined || top > line)) {
                    break;
                }

                found = id;
            }

            setCurrent(found);
        };
        // người dùng tự cuộn thì thôi giữ mục vừa bấm
        const release = () => {
            picked.current = false;
        };

        release();
        update();
        window.addEventListener('scroll', update, { passive: true });
        window.addEventListener('resize', update);

        for (const type of ['wheel', 'touchmove', 'keydown', 'pointerdown']) {
            window.addEventListener(type, release, { passive: true });
        }

        return () => {
            window.removeEventListener('scroll', update);
            window.removeEventListener('resize', update);

            for (const type of [
                'wheel',
                'touchmove',
                'keydown',
                'pointerdown',
            ]) {
                window.removeEventListener(type, release);
            }
        };
    }, [key]);

    return [
        current,
        (id) => {
            picked.current = true;
            setCurrent(id);
        },
    ];
}
