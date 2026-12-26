import { Link } from '@inertiajs/react';
import { Fact } from '@/components/asset-browser';
import Markdown from '@/components/markdown';
import { TicketStatusPill } from '@/components/tickets/pills';
import { formatDateTime } from '@/lib/audit';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { StatusInfo, TicketStatus } from '@/types/ticket';

/** App\Queries\RelatedItems */
export type RelatedGroup = {
    kind:
        | 'story'
        | 'bug'
        | 'ticket'
        | 'change_request'
        | 'ambiguity'
        | 'risk'
        | 'suite'
        | 'automation'
        | 'run'
        | 'job';
    items: {
        key: string;
        title: string | null;
        url: string;
        at: string | null;
        status: TicketStatus | null;
        status_info: StatusInfo | null;
    }[];
    total: number;
    /** Danh sách đầy đủ, khi có trang lọc sẵn được */
    more: string | null;
};

/**
 * Mục Liên quan của trang chi tiết: đi thẳng sang Story, bug, bộ test, change request… (người dùng yêu cầu 27-12-2026).
 * Không có gì liên quan thì không hiện.
 */
export default function Related({ groups }: { groups: RelatedGroup[] }) {
    const t = useT();
    const locale = useLocale();

    if (groups.length === 0) {
        return null;
    }

    return (
        <section className="grid gap-2" data-test="related">
            <h3 className="text-base font-semibold text-[var(--muted)]">
                {t('related.title')}
            </h3>
            <dl className="facts">
                {groups.map((group) => (
                    <Fact
                        key={group.kind}
                        wide
                        label={`${t(`related.${group.kind}`)} (${formatNumber(group.total, locale)})`}
                    >
                        <ul
                            className="grid gap-2"
                            data-test={`related-${group.kind}`}
                        >
                            {group.items.map((item) => (
                                <li
                                    key={item.url}
                                    className="flex flex-wrap items-center gap-x-3 gap-y-1"
                                >
                                    <Link
                                        className={cn(
                                            'item-link [overflow-wrap:anywhere]',
                                            // bộ test chỉ có tên, không có mã
                                            group.kind !== 'suite' &&
                                                'font-mono',
                                        )}
                                        href={item.url}
                                    >
                                        {item.key}
                                    </Link>
                                    {item.status && (
                                        <TicketStatusPill
                                            status={item.status}
                                            info={item.status_info}
                                        />
                                    )}
                                    {item.title && (
                                        <span className="min-w-0 break-words">
                                            <Markdown
                                                inline
                                                text={item.title}
                                            />
                                        </span>
                                    )}
                                    {item.at && (
                                        <span className="text-[var(--muted)]">
                                            {formatDateTime(item.at, locale)}
                                        </span>
                                    )}
                                </li>
                            ))}
                            {group.total > group.items.length && (
                                <li>
                                    {group.more ? (
                                        <Link
                                            className="text-link"
                                            href={group.more}
                                        >
                                            {t('related.all', {
                                                count: formatNumber(
                                                    group.total,
                                                    locale,
                                                ),
                                            })}
                                        </Link>
                                    ) : (
                                        <span className="text-[var(--muted)]">
                                            {t('related.more', {
                                                count: formatNumber(
                                                    group.total -
                                                        group.items.length,
                                                    locale,
                                                ),
                                            })}
                                        </span>
                                    )}
                                </li>
                            )}
                        </ul>
                    </Fact>
                ))}
            </dl>
        </section>
    );
}
