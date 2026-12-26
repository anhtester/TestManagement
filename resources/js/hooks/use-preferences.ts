import { router, usePage } from '@inertiajs/react';
import { useCallback, useSyncExternalStore } from 'react';
import { loadWords } from '@/lib/words';
import { update as updatePreferences } from '@/routes/preferences';
import type { Preferences, SidebarPalette } from '@/types/preferences';

/**
 * Cài đặt giao diện của người dùng. Nguồn sự thật là server (users.preferences hoặc cookie với khách),
 * gửi xuống qua shared prop "preferences". Đổi cài đặt: áp ngay lên <html> (window.TMPrefs.apply)
 * rồi lưu lên server; đổi ngôn ngữ thì tải lại props (nhãn từ server) và file chữ của ngôn ngữ đó (lib/words.ts).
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
        (patch: Partial<Omit<Preferences, 'columns'>>) => {
            const next = { ...(local ?? server), ...patch };
            local = next;
            applyPreferences(next);
            listeners.forEach((fn) => fn());

            if (patch.lang) {
                void loadWords(patch.lang).catch(() => {}); // tải song song với việc lưu
            }

            router.patch(updatePreferences.url(), patch, {
                preserveScroll: true,
                preserveState: true,
                // ngôn ngữ đổi thì cần bản dịch và nhãn mới từ server
                only: patch.lang ? undefined : ['preferences'],
                // trang đã prefetch mang cài đặt cũ: bỏ hết
                onSuccess: () => router.flushAll(),
                onFinish: () => {
                    // còn lần đổi mới hơn đang chờ thì giữ giá trị mới, không nhảy về số cũ
                    if (local === next) {
                        local = null;
                    }

                    listeners.forEach((fn) => fn());
                },
            });
        },
        [server],
    );

    return { preferences: current, update } as const;
}

/**
 * Giữ ngôn ngữ / cài đặt đúng khi trang không lấy từ server: nút Back / Forward (Inertia khôi phục
 * props cũ từ history) hoặc trang đã prefetch trước lúc đổi cài đặt. Nếu cài đặt của trang đó khác
 * lần mới nhất server trả về thì tải lại trang từ server. Gọi một lần trong app.tsx.
 */
let latest: { locale?: string; preferences?: Preferences } | null = null;

// tuỳ chỉnh cột có chỗ nhớ riêng (use-column-layout.ts): đổi cột không phải lý do để tải lại trang cũ
const keyOf = (props: { locale?: string; preferences?: Preferences }) =>
    JSON.stringify([
        props.locale,
        { ...props.preferences, columns: undefined },
    ]);

/** Ghi nhận props server vừa trả (partial reload chỉ có một phần thì giữ phần còn lại). */
const remember = (props: { locale?: string; preferences?: Preferences }) => {
    latest = {
        locale: props.locale ?? latest?.locale,
        preferences: props.preferences ?? latest?.preferences,
    };
};

export function installPreferencesSync(): void {
    // mọi phản hồi từ server, kể cả PATCH /preferences quay về đúng trang đang đứng (không phát navigate)
    router.on('success', (event) => {
        remember(event.detail.page.props);
        // ngôn ngữ đổi ở chỗ khác (tab khác, Back / Forward): lấy chữ của trang vừa nhận
        void loadWords(event.detail.page.props.locale).catch(() => {});
    });

    router.on('navigate', (event) => {
        const { page, type, cached } = event.detail;
        void loadWords(page.props.locale).catch(() => {});

        if (type === 'history' || cached) {
            if (latest !== null && keyOf(page.props) !== keyOf(latest)) {
                router.reload();
            }

            return;
        }

        remember(page.props);
    });
}
