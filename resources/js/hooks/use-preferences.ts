import { router, usePage } from '@inertiajs/react';
import { useCallback, useSyncExternalStore } from 'react';
import { update as updatePreferences } from '@/routes/preferences';
import type { Preferences, SidebarPalette } from '@/types/preferences';

/**
 * Cài đặt giao diện của người dùng. Nguồn sự thật là server (users.preferences hoặc cookie với khách),
 * gửi xuống qua shared prop "preferences". Đổi cài đặt: áp ngay lên <html> (window.TMPrefs.apply)
 * rồi lưu lên server; đổi ngôn ngữ thì tải lại props để có bản dịch mới.
 */
const listeners = new Set<() => void>();
let local: Preferences | null = null;

const subscribe = (fn: () => void) => {
    listeners.add(fn);

    return () => listeners.delete(fn);
};

export function applyPreferences(prefs: Preferences): SidebarPalette | null {
    return typeof window !== 'undefined' && window.TMPrefs
        ? window.TMPrefs.apply(prefs)
        : null;
}

export function usePreferences() {
    const server = usePage().props.preferences;
    const current = useSyncExternalStore(
        subscribe,
        () => local ?? server,
        () => server,
    );

    const update = useCallback(
        (patch: Partial<Preferences>) => {
            const next = { ...(local ?? server), ...patch };
            local = next;
            applyPreferences(next);
            listeners.forEach((fn) => fn());

            router.patch(updatePreferences.url(), patch, {
                preserveScroll: true,
                preserveState: true,
                // ngôn ngữ đổi thì cần bản dịch và nhãn mới từ server
                only: patch.lang ? undefined : ['preferences'],
                onFinish: () => {
                    local = null;
                    listeners.forEach((fn) => fn());
                },
            });
        },
        [server],
    );

    return { preferences: current, update } as const;
}
