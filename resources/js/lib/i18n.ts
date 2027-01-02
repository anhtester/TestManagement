import { usePage } from '@inertiajs/react';
import { useCallback, useMemo } from 'react';
import { keyText } from '@/lib/keys';
import { useWords } from '@/lib/words';
import type { Locale } from '@/types/preferences';

/** Danh từ đếm được trong lang/en.json, kèm chữ được phép đứng giữa số và danh từ; tiếng Việt không có các từ này */
const COUNTED =
    /:(\w+) ((?:(?:open|more|custom|live|changed|checklist|flaky|updated|test|Critical|Deprecated|P1) )*)(items|bugs|cases|runs|jobs|tickets|backups|months|days|hours|rows|files|requirements|permissions|points|subtasks|turns|writes|characters|results|scripts|batches|times|people)\b/g;

/** Danh từ mà số ít không chỉ là bỏ chữ s cuối */
const ONE: Record<string, string> = { batches: 'batch', people: 'person' };

/** "1 items" → "1 item", "1 people" → "1 person" */
function singular(
    text: string,
    params: Record<string, string | number>,
): string {
    return text.replace(
        COUNTED,
        (all, name: string, middle: string, noun: string) =>
            String(params[name]) === '1'
                ? `:${name} ${middle}${ONE[noun] ?? noun.slice(0, -1)}`
                : all,
    );
}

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
    let text = keyText(dict[key] ?? key);

    if (params) {
        text = singular(text, params);

        // thay khoá dài trước để ":count" không ăn vào ":countries"
        for (const name of Object.keys(params).sort(
            (a, b) => b.length - a.length,
        )) {
            text = text.split(`:${name}`).join(String(params[name]));
        }
    }

    return text;
}

/** Chữ của ngôn ngữ đang dùng, kèm tên các vai trò Admin tự tạo (theo trang, không nằm trong file chữ) */
export function useDictionary(): Record<string, string> {
    const { locale, roleLabels } = usePage().props;
    const words = useWords(locale);

    return useMemo(() => ({ ...words, ...roleLabels }), [words, roleLabels]);
}

export function useT() {
    const { locale, roleLabels } = usePage().props;
    const words = useWords(locale);

    return useCallback(
        (key: string, params?: Record<string, string | number>) =>
            translate(key in roleLabels ? roleLabels : words, key, params),
        [words, roleLabels],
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
