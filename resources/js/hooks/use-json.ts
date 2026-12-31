import { useEffect, useState } from 'react';

/** Đọc JSON khi phần tử hiện ra; url null là chưa cần đọc. Đổi url thì đặt key cho component để bắt đầu lại từ đầu. */
export function useJson<T>(url: string | null): {
    data: T | null;
    failed: boolean;
    retry: () => void;
} {
    const [data, setData] = useState<T | null>(null);
    const [failed, setFailed] = useState(false);
    const [attempt, setAttempt] = useState(0);

    useEffect(() => {
        if (url === null) {
            return;
        }

        const abort = new AbortController();

        fetch(url, {
            headers: { Accept: 'application/json' },
            signal: abort.signal,
        })
            .then((res) =>
                res.ok ? res.json() : Promise.reject(new Error(res.statusText)),
            )
            .then((body: { data: T }) => setData(body.data))
            .catch(() => {
                if (!abort.signal.aborted) {
                    setFailed(true);
                }
            });

        return () => abort.abort();
    }, [url, attempt]);

    return {
        data,
        failed,
        retry: () => {
            setFailed(false);
            setAttempt((n) => n + 1);
        },
    };
}
