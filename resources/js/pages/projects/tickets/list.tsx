import { Head, Link, router } from '@inertiajs/react';
import { LevelDot } from '@/components/asset-pills';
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

    return (
        <>
            <Head title={`${t('tickets.list')} · ${project.code}`} />
            <ProjectLayout project={project} can={can}>
                <TicketToolbar
                    project={project.code}
                    can={can}
                    context={context}
                    showStatus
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
                        <div className="table-wrap">
                            <table className="table">
                                <thead>
                                    <tr>
                                        <th scope="col">Ticket</th>
                                        <th
                                            scope="col"
                                            className="hidden sm:table-cell"
                                        >
                                            {t('audit.field.status')}
                                        </th>
                                        <th
                                            scope="col"
                                            className="hidden md:table-cell"
                                        >
                                            {t('audit.field.assignee_id')}
                                        </th>
                                        <th
                                            scope="col"
                                            className="hidden lg:table-cell"
                                        >
                                            {t('audit.field.priority')}
                                        </th>
                                        <th
                                            scope="col"
                                            className="hidden xl:table-cell"
                                        >
                                            {t('audit.field.due_date')}
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {items.data.map((card) => {
                                        const url = ticketUrl(
                                            project.code,
                                            card.number,
                                        );

                                        return (
                                            <tr
                                                key={card.id}
                                                className="cursor-pointer"
                                                onClick={(e) => {
                                                    // link tự xử lý, kể cả mở tab mới
                                                    if (
                                                        !(
                                                            e.target as HTMLElement
                                                        ).closest('a')
                                                    ) {
                                                        router.visit(url);
                                                    }
                                                }}
                                            >
                                                <td className="w-full">
                                                    <Link
                                                        href={url}
                                                        className="grid gap-1 text-[var(--text)] no-underline"
                                                    >
                                                        <span className="flex flex-wrap items-center gap-2">
                                                            <TypeIcon
                                                                type={card.type}
                                                            />
                                                            <span className="code-chip">
                                                                {card.key}
                                                            </span>
                                                            <BugMeta
                                                                card={card}
                                                            />
                                                            {card.labels.map(
                                                                (l) => (
                                                                    <LabelPill
                                                                        key={
                                                                            l.id
                                                                        }
                                                                        name={
                                                                            l.name
                                                                        }
                                                                        color={
                                                                            l.color
                                                                        }
                                                                    />
                                                                ),
                                                            )}
                                                            <span className="sm:hidden">
                                                                <TicketStatusPill
                                                                    status={
                                                                        card.status
                                                                    }
                                                                />
                                                            </span>
                                                        </span>
                                                        <span className="break-words">
                                                            {card.title}
                                                        </span>
                                                        {card.parent && (
                                                            <span className="text-[var(--muted)]">
                                                                {
                                                                    card.parent
                                                                        .key
                                                                }{' '}
                                                                ·{' '}
                                                                {
                                                                    card.parent
                                                                        .title
                                                                }
                                                            </span>
                                                        )}
                                                    </Link>
                                                </td>
                                                <td className="hidden sm:table-cell">
                                                    <TicketStatusPill
                                                        status={card.status}
                                                    />
                                                </td>
                                                <td className="hidden min-w-[180px] md:table-cell">
                                                    <PersonLabel
                                                        person={card.assignee}
                                                    />
                                                </td>
                                                <td className="hidden lg:table-cell">
                                                    <LevelDot
                                                        level={card.priority}
                                                    />
                                                </td>
                                                <td className="hidden whitespace-nowrap xl:table-cell">
                                                    {card.due_date ? (
                                                        <DueDate card={card} />
                                                    ) : (
                                                        <span className="text-[var(--muted)]">
                                                            —
                                                        </span>
                                                    )}
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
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
