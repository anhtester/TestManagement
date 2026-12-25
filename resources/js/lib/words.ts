import { useSyncExternalStore } from 'react';
import type { Locale } from '@/types/preferences';
import enUrl from '../../../lang/en.json?url';
import viUrl from '../../../lang/vi.json?url';

/**
 * Chữ giao diện (lang/{locale}.json, khoảng 4.000 câu): mỗi ngôn ngữ là một file riêng do Vite đóng gói, tên có mã băm nên
 * trình duyệt tải một lần rồi giữ. Trước 26-12-2026 cả bộ nằm trong từng trang, mỗi trang nặng thêm 370KB (docs/BUGS.md, L-66).
 * app.tsx đợi có chữ rồi mới vẽ; đổi ngôn ngữ thì chữ cũ còn hiện tới khi tải xong chữ mới, không lộ khoá.
 */
export type Words = Record<string, string>;

const URLS: Record<Locale, string> = { vi: viUrl, en: enUrl };
const TRIES = 3;

const loaded: Partial<Record<Locale, Words>> = {};
const pending: Partial<Record<Locale, Promise<void>>> = {};
const listeners = new Set<() => void>();
let shown: Words = {};

async function download(locale: Locale): Promise<Words> {
    for (let i = 1; ; i++) {
        try {
            const res = await fetch(URLS[locale], {
                // lần đầu hỏng (đứt mạng giữa chừng): bỏ bản trong cache, tải lại
                cache: i === 1 ? 'default' : 'reload',
            });

            if (!res.ok) {
                throw new Error(`${URLS[locale]}: ${res.status}`);
            }

            return (await res.json()) as Words;
        } catch (error) {
            if (i === TRIES) {
                throw error;
            }

            await new Promise((done) => setTimeout(done, 300 * i));
        }
    }
}

/** Tải chữ của một ngôn ngữ; đã có thì thôi */
export function loadWords(locale: Locale): Promise<void> {
    pending[locale] ??= download(locale).then(
        (words) => {
            loaded[locale] = words;
            shown = words;
            listeners.forEach((fn) => fn());
        },
        (error: unknown) => {
            delete pending[locale]; // lần sau thử lại được
            throw error;
        },
    );

    return pending[locale];
}

const subscribe = (fn: () => void) => {
    listeners.add(fn);

    return () => listeners.delete(fn);
};

export function useWords(locale: Locale): Words {
    return useSyncExternalStore(subscribe, () => loaded[locale] ?? shown);
}
