import { Head, Link, router } from '@inertiajs/react';
import { LevelDot } from '@/components/asset-pills';
import ColumnMenu from '@/components/column-menu';
import DataTable from '@/components/data-table';
import Pager from '@/components/pager';
import type { Paginated } from '@/components/pager';
import {
    DueDate,
    LabelPill,
    PersonLabel,
    TicketStatusPill,
    TypeIcon,
} from '@/components/tickets/pills';
import { BugMeta, ticketUrl } from '@/components/tickets/ticket-card';
import TicketToolbar from '@/components/tickets/toolbar';
import { useColumns } from '@/hooks/use-columns';
import ProjectLayout from '@/layouts/project-layout';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';
import type { Card, TicketContext } from '@/types/ticket';

export default function TicketList({
    project,
    can,
    items,
    ...context
}: TicketContext & {
    project: ProjectSummary;
    can: ProjectAbilities;
    items: Paginated<Card>;
}) {
    const t = useT();
    const locale = useLocale();

    // điện thoại: chỉ còn cột Ticket, trạng thái nằm cạnh mã
    const side = 'hidden md:table-cell';
    const columns = useColumns<Card>('tickets', [
        {
            id: 'ticket',
            label: 'Ticket',
            className: 'w-full',
            cell: (card) => (
                <Link
                    href={ticketUrl(project.code, card.number)}
                    className="grid gap-1 text-[var(--text)] no-underline"
                >
                    <span className="flex flex-wrap items-center gap-2">
                        <TypeIcon type={card.type} />
                        <span className="code-chip">{card.key}</span>
                        <BugMeta card={card} />
                        {card.labels.map((l) => (
                            <LabelPill
                                key={l.id}
                                name={l.name}
                                color={l.color}
                            />
                        ))}
                        <span className="md:hidden">
                            <TicketStatusPill status={card.status} />
                        </span>
                    </span>
                    <span className="break-words">{card.title}</span>
                    {card.parent && (
                        <span className="text-[var(--muted)]">
                            {card.parent.key} · {card.parent.title}
                        </span>
                    )}
                </Link>
            ),
        },
        {
            id: 'status',
            label: t('audit.field.status'),
            className: side,
            cell: (card) => <TicketStatusPill status={card.status} />,
        },
        {
            id: 'assignee',
            label: t('audit.field.assignee_id'),
            className: `${side} min-w-[180px]`,
            cell: (card) => <PersonLabel person={card.assignee} />,
        },
        {
            id: 'priority',
            label: t('audit.field.priority'),
            className: side,
            cell: (card) => <LevelDot level={card.priority} />,
        },
        {
            id: 'due',
            label: t('audit.field.due_date'),
            className: `${side} whitespace-nowrap`,
            cell: (card) =>
                card.due_date ? (
                    <DueDate card={card} />
                ) : (
                    <span className="text-[var(--muted)]">—</span>
                ),
        },
    ]);

    return (
        <>
            <Head title={`${t('tickets.list')} · ${project.code}`} />
            <ProjectLayout project={project} can={can}>
                <TicketToolbar
                    project={project.code}
                    can={can}
                    context={context}
                    showStatus
                    end={<ColumnMenu columns={columns} />}
                />
                <section className="card grid gap-4">
                    <p className="muted" aria-live="polite" data-test="summary">
                        {t('tickets.total', {
                            count: formatNumber(items.total, locale),
                        })}
                    </p>
                    {items.data.length === 0 ? (
                        <div className="empty">{t('assets.no_match')}</div>
                    ) : (
                        <DataTable
                            columns={columns}
                            rows={items.data}
                            minWidth={960}
                            compact
                            rowProps={(card) => ({
                                className: 'cursor-pointer',
                                onClick: (e) => {
                                    // link tự xử lý, kể cả mở tab mới
                                    if (
                                        !(e.target as HTMLElement).closest('a')
                                    ) {
                                        router.visit(
                                            ticketUrl(
                                                project.code,
                                                card.number,
                                            ),
                                        );
                                    }
                                },
                            })}
                        />
                    )}
                    <Pager page={items} />
                </section>
            </ProjectLayout>
        </>
    );
}

TicketList.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
