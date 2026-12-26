import { router } from '@inertiajs/react';

/** Bấm đúp nhanh nhất cũng nằm trong chừng này */
const DOUBLE_CLICK = 600;

/** Nội dung gửi đi thành chữ để so; file so theo tên, cỡ, ngày sửa */
function bodyOf(data: unknown): string {
    const entries = data instanceof FormData ? [...data.entries()] : data;

    return (
        JSON.stringify(entries, (_, value: unknown) =>
            value instanceof File
                ? [value.name, value.size, value.lastModified]
                : value,
        ) ?? ''
    );
}

type Sent = { method: string; url: URL | string; data?: unknown };

export const requestKey = ({ method, url, data }: Sent) => ({
    target: `${method} ${String(url)}`,
    body: bodyOf(data),
});

type Key = ReturnType<typeof requestKey>;

/**
 * Nhớ lần ghi gần nhất tới từng địa chỉ. Gửi lại y hệt khi lần đó chưa xong, hoặc trong lúc còn có thể là bấm đúp, thì bỏ.
 * Sửa rồi gửi lại, bấm lại sau đó, hay bật – tắt – bật nhanh (nội dung xen kẽ) vẫn đi bình thường.
 */
export function createDuplicateGuard(now: () => number = Date.now) {
    const last = new Map<
        string,
        { body: string; at: number; waiting: boolean }
    >();

    return {
        /** false: bản trùng, đừng gửi */
        start({ target, body }: Key): boolean {
            const before = last.get(target);

            if (
                before?.body === body &&
                (before.waiting || now() - before.at < DOUBLE_CLICK)
            ) {
                return false;
            }

            last.set(target, { body, at: now(), waiting: true });

            return true;
        },
        /** Người dùng vừa sửa ô nhập: lần bấm sau là chủ ý, không phải bấm đúp */
        edited(): void {
            for (const [target, sent] of last) {
                if (!sent.waiting) {
                    last.delete(target);
                }
            }
        },
        finish({ target, body }: Key): void {
            const sent = last.get(target);

            if (sent?.body === body) {
                sent.waiting = false;
            }
        },
    };
}

/** Một chỗ cho cả app: mọi lệnh ghi đi qua Inertia đều được chặn gửi hai lần */
export function installDuplicateGuard(): void {
    const guard = createDuplicateGuard();
    document.addEventListener('input', () => guard.edited(), true);

    router.on('before', (event) => {
        const { visit } = event.detail;

        if (visit.method !== 'get' && !guard.start(requestKey(visit))) {
            event.preventDefault();
        }
    });
    router.on('finish', (event) => {
        const { visit } = event.detail;

        if (visit.method !== 'get') {
            guard.finish(requestKey(visit));
        }
    });
}
