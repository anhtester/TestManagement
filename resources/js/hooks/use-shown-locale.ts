import { useSyncExternalStore } from 'react';
import type { Locale } from '@/types/preferences';

/**
 * Ngôn ngữ đang hiển thị, đọc thẳng lang trên <html>. Như use-resolved-theme.ts: không cần usePage, dùng được ngoài cây
 * Inertia (Toaster trong withApp). Trong trang thì dùng useLocale().
 */
const subscribe = (fn: () => void) => {
    const observer = new MutationObserver(fn);
    observer.observe(document.documentElement, {
        attributes: true,
        attributeFilter: ['lang'],
    });

    return () => observer.disconnect();
};

const read = (): Locale =>
    document.documentElement.lang === 'en' ? 'en' : 'vi';

export function useShownLocale(): Locale {
    return useSyncExternalStore(subscribe, read, () => 'vi');
}
