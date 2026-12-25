import { closestCenter, DndContext } from '@dnd-kit/core';
import type { DragEndEvent } from '@dnd-kit/core';
import {
    arrayMove,
    SortableContext,
    verticalListSortingStrategy,
} from '@dnd-kit/sortable';
import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import CardMenu, { RenameField } from '@/components/tickets/card-menu';
import {
    LabelPill,
    PersonLabel,
    TicketStatusPill,
    TypeIcon,
    TypePill,
} from '@/components/tickets/pills';
import QuickCreate from '@/components/tickets/quick-create';
import {
    CardMeta,
    DragHandle,
    ticketUrl,
    useDragItem,
} from '@/components/tickets/ticket-card';
import TicketToolbar from '@/components/tickets/toolbar';
import { useTicketDrag } from '@/hooks/use-ticket-drag';
import ProjectLayout from '@/layouts/project-layout';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';
import type { Card, TicketContext } from '@/types/ticket';

function Row({
    project,
    card,
    first,
    last,
}: {
    project: string;
    card: Card;
    first: number;
    last: number;
}) {
    const t = useT();
    const { node, handle } = useDragItem(card);
    const [renaming, setRenaming] = useState(false);

    return (
        <li {...node} className="backlog__row" data-key={card.key}>
            {card.can_move ? (
                <DragHandle
                    label={t('tickets.drag', { key: card.key })}
                    handle={handle}
                />
            ) : (
                <span />
            )}
            <span className="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1">
                <TypePill type={card.type} />
                <Link
                    href={ticketUrl(project, card.number)}
                    className="kcard__key"
                    draggable={false}
                >
                    {card.key}
                </Link>
                {renaming ? (
                    <span className="min-w-0 flex-1 basis-[240px]">
                        <RenameField
                            project={project}
                            card={card}
                            onDone={() => setRenaming(false)}
                        />
                    </span>
                ) : (
                    <Link
                        href={ticketUrl(project, card.number)}
                        className="kcard__title min-w-0 flex-1 basis-[240px]"
                        draggable={false}
                    >
                        {card.title}
                    </Link>
                )}
                {card.labels.map((l) => (
                    <LabelPill key={l.id} name={l.name} color={l.color} />
                ))}
                <CardMeta card={card} />
                <TicketStatusPill status={card.status} />
                <PersonLabel person={card.assignee} />
            </span>
            <CardMenu
                project={project}
                card={card}
                first={first}
                last={last}
                onRename={() => setRenaming(true)}
            />
        </li>
    );
}

export default function TicketBacklog({
    project,
    can,
    cards,
    total,
    ...context
}: TicketContext & {
    project: ProjectSummary;
    can: ProjectAbilities;
    cards: Card[];
    total: number;
}) {
    const t = useT();
    const locale = useLocale();
    /** Thứ tự đang thấy; server gửi bản mới thì bỏ bản tạm */
    const [view, setView] = useState({ from: cards, order: cards });

    if (view.from !== cards) {
        setView({ from: cards, order: cards });
    }

    const { sensors, accessibility } = useTicketDrag(
        (id) => cards.find((c) => c.id === Number(id))?.key ?? '',
    );
    const types = context.creatable.filter(
        (type) => type !== 'epic' && type !== 'subtask',
    );
    const filtered = Object.values(context.filters).some((v) => v !== '');
    /** Epic của một dòng; tìm ra chính Epic thì nó nằm trong nhóm của nó, còn lọc riêng loại Epic thì để chung một nhóm */
    const epicOf = (c: Card) =>
        c.type === 'epic' && context.filters.type === '' ? c.id : c.epic;
    const groups = [...context.epics, null]
        .map((epic) => ({
            epic,
            // Subtask nằm cùng nhóm với ticket cha của nó, kể cả khi ticket cha không có trong danh sách
            rows: view.order.filter((c) => epicOf(c) === (epic?.id ?? null)),
        }))
        // Epic trống vẫn hiện để tạo ticket vào đó, trừ khi đang lọc
        .filter((g) => g.rows.length > 0 || !filtered);

    // backlog chỉ có việc chưa xong: không thấy thì tìm tiếp ở Danh sách với đúng bộ lọc đang có
    const listUrl = `/projects/${project.code}/tickets/list?${new URLSearchParams(
        Object.entries(context.filters).filter(([, v]) => v !== ''),
    )}`;

    const onDragEnd =
        (rows: Card[]) =>
        ({ active, over }: DragEndEvent) => {
            const from = rows.findIndex((c) => c.id === active.id);
            const to = rows.findIndex((c) => c.id === over?.id);

            if (from < 0 || to < 0 || from === to) {
                return;
            }

            const sorted = arrayMove(rows, from, to);
            const queue = [...sorted];
            const inGroup = new Set(rows.map((c) => c.id));
            // các dòng của nhóm này đổi chỗ cho nhau, nhóm khác đứng yên
            setView({
                ...view,
                order: view.order.map((c) =>
                    inGroup.has(c.id) ? (queue.shift() ?? c) : c,
                ),
            });
            router.post(
                `/projects/${project.code}/ticket/${project.code}-${rows[from].number}/move`,
                {
                    above: sorted[to - 1]?.id ?? null,
                    below: sorted[to + 1]?.id ?? null,
                },
                {
                    preserveScroll: true,
                    preserveState: true,
                    only: ['cards'],
                    onError: () => setView({ from: cards, order: cards }),
                    onHttpException: () =>
                        setView({ from: cards, order: cards }),
                    onNetworkError: () =>
                        setView({ from: cards, order: cards }),
                },
            );
        };

    return (
        <>
            <Head title={`${t('tickets.backlog')} · ${project.code}`} />
            <ProjectLayout project={project} can={can}>
                <TicketToolbar
                    project={project.code}
                    can={can}
                    context={context}
                />
                <p className="muted" aria-live="polite" data-test="summary">
                    {t('tickets.backlog_total', {
                        count: formatNumber(total, locale),
                    })}
                    {total > cards.length &&
                        ` ${t('tickets.backlog_limit', { count: formatNumber(cards.length, locale) })}`}
                </p>
                {groups.length === 0 && (
                    <section className="card">
                        <div className="empty">
                            <span>{t('tickets.backlog_no_match')}</span>
                            <Link href={listUrl} className="text-link">
                                {t('tickets.search_in_list')}
                            </Link>
                        </div>
                    </section>
                )}
                {groups.map(({ epic, rows }) => (
                    <section
                        key={epic?.id ?? 'none'}
                        className="backlog"
                        aria-label={epic?.title ?? t('tickets.no_epic')}
                    >
                        <h2 className="backlog__head">
                            {epic ? (
                                <>
                                    <TypeIcon type="epic" />
                                    <Link
                                        href={ticketUrl(
                                            project.code,
                                            epic.number,
                                        )}
                                        className="text-link font-mono"
                                    >
                                        {epic.key}
                                    </Link>
                                    <span className="min-w-0 break-words">
                                        {epic.title}
                                    </span>
                                </>
                            ) : (
                                <span>{t('tickets.no_epic')}</span>
                            )}
                            <span className="kanban__count">
                                {formatNumber(rows.length, locale)}
                            </span>
                        </h2>
                        <DndContext
                            sensors={sensors}
                            accessibility={accessibility}
                            collisionDetection={closestCenter}
                            onDragEnd={onDragEnd(rows)}
                        >
                            <SortableContext
                                items={rows.map((c) => c.id)}
                                strategy={verticalListSortingStrategy}
                            >
                                <ul>
                                    {rows.map((card) => (
                                        <Row
                                            key={card.id}
                                            project={project.code}
                                            card={card}
                                            first={rows[0].id}
                                            last={rows[rows.length - 1].id}
                                        />
                                    ))}
                                </ul>
                            </SortableContext>
                        </DndContext>
                        {types.length > 0 && (
                            <div className="p-3">
                                <QuickCreate
                                    project={project.code}
                                    id={`quick-${epic?.number ?? 'none'}`}
                                    parentId={epic?.id}
                                    types={types}
                                />
                            </div>
                        )}
                    </section>
                ))}
            </ProjectLayout>
        </>
    );
}

TicketBacklog.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
