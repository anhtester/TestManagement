import { Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useT } from '@/lib/i18n';
import { pageNumbers, pageUrl } from '@/lib/page-numbers';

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

    // từ hai trang trở lên thì luôn có trang trước hoặc trang sau
    const sample = page.next_page_url ?? page.prev_page_url ?? '';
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
                {pageNumbers(page.current_page, page.last_page).map((n, i) =>
                    n === null ? (
                        <span
                            key={`gap-${i}`}
                            className="pager__gap"
                            aria-hidden="true"
                        >
                            …
                        </span>
                    ) : n === page.current_page ? (
                        <span
                            key={n}
                            className="pager__page"
                            aria-current="page"
                        >
                            {n}
                        </span>
                    ) : (
                        <Link
                            key={n}
                            className="pager__page"
                            href={pageUrl(sample, n)}
                            aria-label={t('common.page', { n })}
                            data-test={`page-${n}`}
                            preserveScroll
                            preserveState
                        >
                            {n}
                        </Link>
                    ),
                )}
                {step(
                    page.next_page_url,
                    t('common.next'),
                    <ChevronRight className="size-4" />,
                )}
            </div>
        </div>
    );
}
