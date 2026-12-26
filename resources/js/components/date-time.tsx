import { formatDate, useLocale } from '@/lib/i18n';

/** Mốc giờ trong bảng: ngày ở trên, giờ phút giây ở dưới (người dùng yêu cầu 27-12-2026: nhật ký, danh sách phải có giờ) */
export default function DateTime({ iso }: { iso: string | null | undefined }) {
    const locale = useLocale();

    if (!iso) {
        return <>-</>;
    }

    return (
        <time dateTime={iso} className="whitespace-nowrap">
            <span className="block">{formatDate(iso, locale)}</span>
            <span className="block text-[var(--muted)]">
                {new Date(iso).toLocaleTimeString(
                    locale === 'en' ? 'en-US' : 'vi-VN',
                    { hour: '2-digit', minute: '2-digit', second: '2-digit' },
                )}
            </span>
        </time>
    );
}
