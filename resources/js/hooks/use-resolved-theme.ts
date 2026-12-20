import { useSyncExternalStore } from 'react';

/**
 * Sáng / tối đang hiển thị, đọc thẳng data-theme trên <html> (do preferences-boot áp).
 * Không cần usePage: dùng được cả ngoài cây Inertia (Toaster trong withApp).
 */
const subscribe = (fn: () => void) => {
    const observer = new MutationObserver(fn);
    observer.observe(document.documentElement, {
        attributes: true,
        attributeFilter: ['data-theme'],
    });

    return () => observer.disconnect();
};

const read = (): 'light' | 'dark' =>
    document.documentElement.getAttribute('data-theme') === 'dark'
        ? 'dark'
        : 'light';

export function useResolvedTheme(): 'light' | 'dark' {
    return useSyncExternalStore(subscribe, read, () => 'light');
}
