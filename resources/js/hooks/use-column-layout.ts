import { usePage } from '@inertiajs/react';
import { useCallback, useEffect, useSyncExternalStore } from 'react';
import { patchJson } from '@/lib/http';
import { saveQueue } from '@/lib/save-queue';
import { update } from '@/routes/preferences';

const listeners = new Set<() => void>();
/** Lần đổi trong tab này, theo tài khoản và bảng: dùng ngay, không chờ server */
const chosen = new Map<string, unknown>();
const push = saveQueue<unknown>((table, layout) =>
    patchJson(update.url(), { columns: { [table]: layout } }),
);

const subscribe = (fn: () => void) => {
    listeners.add(fn);

    return () => listeners.delete(fn);
};

/** Trước 26-12-2026 lựa chọn nằm ở trình duyệt */
function readOld(key: string): unknown {
    try {
        return JSON.parse(window.localStorage.getItem(key) ?? 'null');
    } catch {
        return null;
    }
}

/** Tuỳ chỉnh cột của một bảng, lưu vào tài khoản (users.preferences.columns). null là mặc định. */
export function useColumnLayout(
    table: string,
): [unknown, (layout: unknown) => void] {
    const { auth, preferences } = usePage().props;
    const user = auth.user?.id ?? 0;
    const id = `${user}:${table}`;
    const oldKey = `tm:${user}:columns:${table}`;
    const server =
        (preferences.columns as Record<string, unknown>)[table] ?? null;
    const mine = useSyncExternalStore(
        subscribe,
        () => chosen.get(id),
        () => undefined,
    );

    const save = useCallback(
        (layout: unknown) => {
            chosen.set(id, layout);
            listeners.forEach((fn) => fn());
            push(table, layout);
        },
        [id, table],
    );

    // chuyển bản lưu cũ trên trình duyệt vào tài khoản một lần; tài khoản đã có thì theo tài khoản
    useEffect(() => {
        const old = readOld(oldKey);

        if (old === null) {
            return;
        }

        if (server === null && !chosen.has(id)) {
            save(old);
        }

        try {
            window.localStorage.removeItem(oldKey);
        } catch {
            // trình duyệt chặn lưu trữ
        }
    }, [id, oldKey, save, server]);

    return [mine === undefined ? server : mine, save];
}
