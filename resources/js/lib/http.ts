function xsrfToken(): string {
    const m = /(?:^|; )XSRF-TOKEN=([^;]+)/.exec(document.cookie);

    return m ? decodeURIComponent(m[1]) : '';
}

export type JsonResult<T> =
    | { ok: true; data: T }
    | { ok: false; errors: Record<string, string> };

/** Yêu cầu đang chờ: bấm đúp thì dùng chung một lần gửi (lib/duplicate-guard.ts lo phần đi qua Inertia) */
const waiting = new Map<string, Promise<unknown>>();

/** Gửi JSON tới app khi không cần chuyển trang (xem trước file, tạo token). Lỗi validate gom về một câu cho mỗi ô. */
export function postJson<T>(
    url: string,
    body: unknown,
): Promise<JsonResult<T>> {
    const key = `${url} ${JSON.stringify(body)}`;
    const sent = (waiting.get(key) ??
        send<T>(url, body).finally(() => waiting.delete(key))) as Promise<
        JsonResult<T>
    >;
    waiting.set(key, sent);

    return sent;
}

async function send<T>(url: string, body: unknown): Promise<JsonResult<T>> {
    const res = await fetch(url, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-XSRF-TOKEN': xsrfToken(),
        },
        body: JSON.stringify(body),
    });
    const data = (await res.json()) as T & {
        errors?: Record<string, string[]>;
        message?: string;
    };

    if (res.ok) {
        return { ok: true, data };
    }

    const errors = Object.fromEntries(
        Object.entries(data.errors ?? {}).map(([k, v]) => [k, v[0]]),
    );

    // lỗi không thuộc ô nào (403, 429…): đặt vào ô đầu tiên để vẫn thấy
    return {
        ok: false,
        errors: Object.keys(errors).length
            ? errors
            : { name: data.message ?? '' },
    };
}
