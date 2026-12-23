import { Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useT } from '@/lib/i18n';

/** Kết quả paginate() của Laravel */
export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    from: number | null;
    to: number | null;
    prev_page_url: string | null;
    next_page_url: string | null;
};

/** Phân trang theo UI Kit (.pager). Chỉ có một trang thì không hiện. */
export default function Pager({ page }: { page: Paginated<unknown> }) {
    const t = useT();

    if (page.last_page <= 1) {
        return null;
    }

    const step = (url: string | null, label: string, icon: React.ReactNode) => (
        <Link
            className="pager__page"
            href={url ?? '#'}
            aria-disabled={!url}
            aria-label={label}
            preserveScroll
            // giữ trạng thái của trang, nhất là các mục đã tích để sửa hàng loạt
            preserveState
        >
            {icon}
        </Link>
    );

    return (
        <div className="pager">
            <span className="pager__info">
                {t('audit.pager', {
                    from: page.from ?? 0,
                    to: page.to ?? 0,
                    total: page.total,
                })}
            </span>
            <div className="pager__pages">
                {step(
                    page.prev_page_url,
                    t('common.prev'),
                    <ChevronLeft className="size-4" />,
                )}
                <span className="pager__page" aria-current="page">
                    {page.current_page}
                </span>
                {step(
                    page.next_page_url,
                    t('common.next'),
                    <ChevronRight className="size-4" />,
                )}
            </div>
        </div>
    );
}
