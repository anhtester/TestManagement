import { useEffect } from 'react';

const KEY = 'tm:background-next';
let blocked = 0; // trình duyệt chặn lưu trữ thì nhớ trong lần mở này

function next(): number {
    try {
        return Number(window.localStorage.getItem(KEY)) || blocked;
    } catch {
        return blocked;
    }
}

function setNext(at: number) {
    blocked = at;

    try {
        window.localStorage.setItem(KEY, String(at));
    } catch {
        // đã nhớ ở blocked
    }
}

/** Nhờ server chạy các việc nền đã tới hạn. Trả false khi không gọi được. */
export async function runBackground(): Promise<boolean> {
    setNext(Date.now() + 60_000);

    try {
        const res = await fetch('/background/run', {
            method: 'POST',
            headers: { Accept: 'application/json' },
            credentials: 'omit',
        });

        if (!res.ok) {
            return false;
        }

        const { wait } = (await res.json()) as { wait: number };
        setNext(Date.now() + wait * 1000);

        return true;
    } catch {
        return false; // mất mạng, phút sau gọi lại
    }
}

/**
 * Máy chủ không có cron thì trình duyệt đang mở gọi ngầm mỗi phút để việc nền vẫn chạy (App\Background\BackgroundTasks).
 * Mở nhiều tab cũng chỉ một tab gọi; máy chủ đã có cron thì 10 phút mới hỏi lại một lần.
 */
export function useBackground() {
    useEffect(() => {
        const tick = () => {
            if (Date.now() >= next()) {
                void runBackground();
            }
        };
        const first = window.setTimeout(tick, 2000); // trang tải xong đã
        const timer = window.setInterval(tick, 15_000);

        return () => {
            window.clearTimeout(first);
            window.clearInterval(timer);
        };
    }, []);
}
