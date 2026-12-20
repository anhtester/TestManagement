import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { Fragment } from 'react';
import { useT } from '@/lib/i18n';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';

/** Đường dẫn theo UI Kit (.crumbs). title là khoá dịch, khai trong Page.layout. */
export function Breadcrumbs({
    breadcrumbs,
}: {
    breadcrumbs: BreadcrumbItemType[];
}) {
    const t = useT();

    if (breadcrumbs.length === 0) {
        return null;
    }

    return (
        <nav aria-label={t('common.breadcrumb')}>
            <ol className="crumbs flex-wrap">
                {breadcrumbs.map((item, index) => {
                    const isLast = index === breadcrumbs.length - 1;

                    return (
                        <Fragment key={index}>
                            <li>
                                {isLast ? (
                                    <span aria-current="page">
                                        {t(item.title)}
                                    </span>
                                ) : (
                                    <Link
                                        href={item.href}
                                        className="text-link"
                                    >
                                        {t(item.title)}
                                    </Link>
                                )}
                            </li>
                            {!isLast && (
                                <li aria-hidden="true" className="flex">
                                    <ChevronRight className="size-4" />
                                </li>
                            )}
                        </Fragment>
                    );
                })}
            </ol>
        </nav>
    );
}
