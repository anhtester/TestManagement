import { formatNumber } from '@/lib/i18n';
import type { Locale } from '@/types/preferences';

/** Số giây → "1 giờ 5 phút", "2 phút 15 giây", "40 giây" theo ngôn ngữ */
export function formatDuration(
    seconds: number,
    t: (key: string, replace?: Record<string, string | number>) => string,
    locale: Locale,
): string {
    const h = Math.floor(seconds / 3600);
    const m = Math.floor((seconds % 3600) / 60);
    const s = Math.round(seconds % 60);
    const n = (v: number) => formatNumber(v, locale);

    if (h > 0) {
        return t(m > 0 ? 'time.h_m' : 'time.h', { h: n(h), m: n(m) });
    }

    if (m > 0) {
        return t(s > 0 ? 'time.m_s' : 'time.m', { m: n(m), s: n(s) });
    }

    return t('time.s', { s: n(s) });
}
