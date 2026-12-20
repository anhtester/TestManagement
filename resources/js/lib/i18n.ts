import { usePage } from '@inertiajs/react';
import { useCallback } from 'react';
import type { Locale } from '@/types/preferences';

/**
 * Dịch chữ giao diện. Khoá nằm trong lang/vi.json và lang/en.json (rule song-ngu).
 * Tham số theo kiểu Laravel: t('pager.info', { from: 1, to: 20 }) với chuỗi ":from–:to".
 * Thiếu khoá thì hiện chính khoá để dễ phát hiện; test PreferencesTest bắt vi/en lệch khoá.
 */
export function translate(
    dict: Record<string, string>,
    key: string,
    params?: Record<string, string | number>,
): string {
    let text = dict[key] ?? key;

    if (params) {
        // thay khoá dài trước để ":count" không ăn vào ":countries"
        for (const name of Object.keys(params).sort(
            (a, b) => b.length - a.length,
        )) {
            text = text.split(`:${name}`).join(String(params[name]));
        }
    }

    return text;
}

export function useT() {
    const { translations } = usePage().props;

    return useCallback(
        (key: string, params?: Record<string, string | number>) =>
            translate(translations, key, params),
        [translations],
    );
}

export function useLocale(): Locale {
    return usePage().props.locale;
}

/** Số theo ngôn ngữ: vi 1.040 · en 1,040 */
export function formatNumber(value: number, locale: Locale): string {
    return value.toLocaleString(locale === 'en' ? 'en-US' : 'vi-VN');
}

/** Ngày theo ngôn ngữ: vi 20/12/2026 · en 12/20/2026. Nhận chuỗi ISO yyyy-mm-dd hoặc Date. */
export function formatDate(value: string | Date, locale: Locale): string {
    const date =
        typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value)
            ? new Date(`${value}T00:00:00`)
            : new Date(value);

    return date.toLocaleDateString(locale === 'en' ? 'en-US' : 'vi-VN', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
    });
}
