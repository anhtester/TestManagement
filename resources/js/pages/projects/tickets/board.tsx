import {
    closestCorners,
    DndContext,
    DragOverlay,
    pointerWithin,
    useDroppable,
} from '@dnd-kit/core';
import type {
    CollisionDetection,
    DragEndEvent,
    DragOverEvent,
    UniqueIdentifier,
} from '@dnd-kit/core';
import {
    arrayMove,
    SortableContext,
    verticalListSortingStrategy,
} from '@dnd-kit/sortable';
import { Head, Link, router } from '@inertiajs/react';
import { ChevronsLeftRight, ChevronsRightLeft, EyeOff } from 'lucide-react';
import { useRef, useState } from 'react';
import { toast } from 'sonner';
import HScroll from '@/components/h-scroll';
import ColumnActions from '@/components/tickets/column-actions';
import { useStatus } from '@/components/tickets/pills';
import { ColumnCreate } from '@/components/tickets/quick-create';
import { CardBody, SortableCard } from '@/components/tickets/ticket-card';
import TicketToolbar from '@/components/tickets/toolbar';
import { Button } from '@/components/ui/button';
import { useStored } from '@/hooks/use-stored';
import { useTicketDrag } from '@/hooks/use-ticket-drag';
import ProjectLayout from '@/layouts/project-layout';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';
import type { CSSProperties, ReactNode } from 'react';
import type {
    Card,
    TicketContext,
    TicketStatus,
    TicketType,
} from '@/types/ticket';

type Column = { status: TicketStatus; total: number; cards: Card[] };
type Order = Record<TicketStatus, number[]>;

const orderOf = (columns: Column[]) =>
    Object.fromEntries(
        columns.map((c) => [c.status, c.cards.map((card) => card.id)]),
    ) as Order;

function BoardColumn({
    project,
    column,
    cards,
    count,
    moreUrl,
    filtered,
    hiding,
    collapsed,
    onCollapse,
    actions,
    types,
}: {
    project: string;
    column: Column;
    cards: Card[];
    /** Số thẻ của cột đã tải về, kể cả thẻ đang ẩn */
    count: number;
    moreUrl: string;
    filtered: boolean;
    /** Đang ẩn ticket đã xong: cột vẫn thả vào được */
    hiding: boolean;
    /** Cột thu gọn: chỉ còn tên và số ticket, vẫn thả vào được */
    collapsed: boolean;
    onCollapse: (collapsed: boolean) => void;
    /** Nút ba chấm, chỉ người được sửa cột */
    actions: ReactNode;
    /** loại ticket tạo được ngay trong cột này */
    types: TicketType[];
}) {
    const t = useT();
    const locale = useLocale();
    const { setNodeRef, isOver } = useDroppable({ id: column.status });
    const view = useStatus()(column.status);
    const { Icon } = view;
    // đang kéo dở thì số thẻ đổi ngay theo thao tác
    const total = column.total + count - column.cards.length;

    if (collapsed) {
        return (
            <section
                ref={setNodeRef}
                className="kanban__col is-collapsed"
                data-status={column.status}
                data-over={isOver || undefined}
                style={{ '--col': view.ink } as CSSProperties}
            >
                <button
                    type="button"
                    className="kanban__expand"
                    aria-expanded="false"
                    aria-label={t('tickets.column_expand', { name: view.name })}
                    data-tip={t('tickets.column_expand', { name: view.name })}
                    data-test="column-expand"
                    onClick={() => onCollapse(false)}
                >
                    <ChevronsLeftRight aria-hidden="true" />
                    <span className="kanban__count">
                        {formatNumber(total, locale)}
                    </span>
                    <span className="kanban__vertical">{view.name}</span>
                </button>
            </section>
        );
    }

    return (
        <section
            className="kanban__col"
            aria-labelledby={`col-${column.status}`}
            data-status={column.status}
            style={{ '--col': view.ink } as CSSProperties}
        >
            <h2 id={`col-${column.status}`} className="kanban__head">
                <Icon className="size-4 shrink-0" aria-hidden="true" />
                <span>{view.name}</span>
                <span className="kanban__count">
                    {formatNumber(total, locale)}
                </span>
                <button
                    type="button"
                    className="kanban__btn"
                    aria-expanded="true"
                    aria-label={t('tickets.column_collapse', {
                        name: view.name,
                    })}
                    data-tip={t('tickets.column_collapse', {
                        name: view.name,
                    })}
                    data-test="column-collapse"
                    onClick={() => onCollapse(true)}
                >
                    <ChevronsRightLeft aria-hidden="true" />
                </button>
                {actions}
            </h2>
            <SortableContext
                items={cards.map((c) => c.id)}
                strategy={verticalListSortingStrategy}
            >
                <ul
                    ref={setNodeRef}
                    className="kanban__list"
                    data-over={isOver || undefined}
                >
                    {cards.map((card) => (
                        <SortableCard
                            key={card.id}
                            project={project}
                            card={card}
                            // cột nhóm Xong xếp theo lúc xong, không đổi thứ tự được
                            first={
                                view.category === 'done'
                                    ? undefined
                                    : cards[0]?.id
                            }
                            last={
                                total > cards.length
                                    ? undefined
                                    : cards[cards.length - 1]?.id
                            }
                        />
                    ))}
                    {cards.length === 0 && (
                        <li className="kanban__empty">
                            {t(
                                hiding && total > 0
                                    ? 'tickets.column_hidden'
                                    : filtered
                                      ? 'tickets.column_no_match'
                                      : 'tickets.column_empty',
                                { count: formatNumber(total, locale) },
                            )}
                        </li>
                    )}
                </ul>
            </SortableContext>
            {!hiding && total > cards.length && (
                <Link href={moreUrl} className="text-link">
                    {t('tickets.column_more', {
                        count: formatNumber(total - cards.length, locale),
                    })}
                </Link>
            )}
            {types.length > 0 && (
                <ColumnCreate
                    project={project}
                    id={`quick-${column.status}`}
                    status={column.status}
                    types={types}
                />
            )}
        </section>
    );
}

export default function TicketBoard({
    project,
    can,
    columns,
    ...context
}: TicketContext & {
    project: ProjectSummary;
    can: ProjectAbilities;
    columns: Column[];
}) {
    const t = useT();
    const status = useStatus();
    const [hidden, saveHidden] = useStored('board:hide-done');
    const [folded, saveCollapsed] = useStored(
        `board:collapsed:${project.code}`,
    );
    const collapsed = Array.isArray(folded)
        ? folded.filter((s): s is string => typeof s === 'string')
        : [];
    const { filters } = context;
    /** Đang tìm chữ hay lọc đúng ticket đã xong thì không ẩn, kẻo giấu mất thứ đang tìm */
    const searchingDone =
        filters.q !== '' ||
        filters.state === 'closed' ||
        filters.resolved !== '';
    const hideDone = hidden === true && !searchingDone;
    const keys = columns.map((c) => c.status);
    const isStatus = (id: UniqueIdentifier): id is TicketStatus =>
        typeof id === 'string' && keys.includes(id);
    /** Thứ tự đang thấy; from: dữ liệu server đã sinh ra nó. Server gửi bản mới thì bỏ bản tạm. */
    const [view, setView] = useState({
        from: columns,
        order: orderOf(columns),
    });
    const [dragging, setDragging] = useState<number | null>(null);

    if (view.from !== columns && dragging === null) {
        setView({ from: columns, order: orderOf(columns) });
    }

    const { order } = view;
    const cards = new Map(
        view.from.flatMap((c) => c.cards.map((card) => [card.id, card])),
    );
    const setOrder = (next: Order) => setView({ ...view, order: next });
    const statusOf = (id: UniqueIdentifier): TicketStatus | undefined =>
        isStatus(id) ? id : keys.find((s) => order[s]?.includes(Number(id)));

    const { sensors, accessibility } = useTicketDrag((id) =>
        isStatus(id) ? status(id).name : (cards.get(Number(id))?.key ?? ''),
    );

    /** Sang cột khác thì chuyển thẻ ngay để thấy chỗ sẽ thả */
    const onDragOver = ({ active, over }: DragOverEvent) => {
        const id = Number(active.id);
        const from = statusOf(id);
        const to = over ? statusOf(over.id) : undefined;

        if (!from || !to || !over || from === to) {
            return;
        }

        const at = order[to].indexOf(Number(over.id));
        const next = [...order[to]];
        next.splice(at < 0 ? next.length : at, 0, id);
        setOrder({
            ...order,
            [from]: order[from].filter((n) => n !== id),
            [to]: next,
        });
    };

    /** Cột thu gọn quá hẹp nên góc của nó luôn xa hơn thẻ cột bên: con trỏ nằm trong cột đó thì chọn đúng nó */
    const collide: CollisionDetection = (args) => {
        const narrow = pointerWithin(args).filter((hit) =>
            collapsed.includes(String(hit.id)),
        );

        return narrow.length > 0 ? narrow : closestCorners(args);
    };

    const reset = () => {
        setDragging(null);
        setView({ from: columns, order: orderOf(columns) });
    };

    /** Cột đã gửi lên của thẻ đang chờ server trả lời */
    const sending = useRef(new Map<number, TicketStatus>());

    const onDragEnd = ({ active, over }: DragEndEvent) => {
        const id = Number(active.id);
        const card = cards.get(id);
        const target = statusOf(id);

        if (!over || !card || !target) {
            reset();

            return;
        }

        // đóng bug cần quyền riêng: báo rõ thay vì để server từ chối
        const closing = status(target).category === 'done';
        // vừa kéo xong, server chưa trả lời: thẻ đang ở cột của lần kéo đó chứ không phải cột ghi trong trang
        const from = sending.current.get(id) ?? card.status;

        if (
            card.type === 'bug' &&
            closing &&
            status(from).category !== 'done' &&
            !context.closeBug
        ) {
            toast.error(t('tickets.error.close_bug'));
            reset();

            return;
        }

        const list = order[target];
        const index = list.indexOf(Number(over.id));
        const sorted =
            index < 0 ? list : arrayMove(list, list.indexOf(id), index);
        const at = sorted.indexOf(id);
        const before = view.from.find((c) => c.status === target)?.cards;

        setDragging(null);
        setOrder({ ...order, [target]: sorted });

        if (
            target === from &&
            // cột Xong xếp theo lúc xong: kéo trong cột không đổi gì
            (closing || before?.map((c) => c.id).join() === sorted.join())
        ) {
            return;
        }

        // cột nhóm Xong xếp theo lúc xong, không theo thứ tự kéo
        const place = closing
            ? {}
            : {
                  above: sorted[at - 1] ?? null,
                  below: sorted[at + 1] ?? null,
              };

        sending.current.set(id, target);
        router.post(
            `/projects/${project.code}/ticket/${project.code}-${card.number}/move`,
            // cùng cột thì chỉ đổi thứ tự: thẻ ở đây có thể còn trạng thái cũ
            { ...(target === from ? {} : { status: target }), ...place },
            {
                preserveScroll: true,
                preserveState: true,
                only: ['columns', 'unread'],
                onFinish: () => {
                    if (sending.current.get(id) === target) {
                        sending.current.delete(id);
                    }
                },
                // không ghi được: trả thẻ về chỗ cũ
                onError: reset,
                onHttpException: reset,
                onNetworkError: reset,
            },
        );
    };

    const overlay = dragging === null ? undefined : cards.get(dragging);
    const filtered = Object.values(context.filters).some((v) => v !== '');
    const listUrl = (status: TicketStatus) =>
        `/projects/${project.code}/tickets/list?${new URLSearchParams({
            ...Object.fromEntries(
                Object.entries(context.filters).filter(([, v]) => v !== ''),
            ),
            status,
        })}`;

    return (
        <>
            <Head title={`${t('projects.tab.tickets')} · ${project.code}`} />
            <ProjectLayout project={project} can={can}>
                <TicketToolbar
                    project={project.code}
                    can={can}
                    context={context}
                    quick={
                        !searchingDone && (
                            <Button
                                variant={hideDone ? 'soft' : 'neutral'}
                                aria-pressed={hideDone}
                                data-test="hide-done"
                                data-tour="ticket-hide-done"
                                onClick={() => saveHidden(!hideDone)}
                            >
                                <EyeOff />
                                {t('tickets.hide_done')}
                            </Button>
                        )
                    }
                />
                <DndContext
                    sensors={sensors}
                    accessibility={accessibility}
                    collisionDetection={collide}
                    onDragStart={({ active }) => setDragging(Number(active.id))}
                    onDragOver={onDragOver}
                    onDragEnd={onDragEnd}
                    onDragCancel={reset}
                >
                    <HScroll className="kanban" data-test="board">
                        {columns.map((column) => {
                            const ids = order[column.status] ?? [];
                            const hiding =
                                hideDone &&
                                status(column.status).category === 'done';

                            return (
                                <BoardColumn
                                    key={column.status}
                                    hiding={hiding}
                                    collapsed={collapsed.includes(
                                        column.status,
                                    )}
                                    onCollapse={(next) =>
                                        saveCollapsed(
                                            next
                                                ? [...collapsed, column.status]
                                                : collapsed.filter(
                                                      (s) =>
                                                          s !== column.status,
                                                  ),
                                        )
                                    }
                                    actions={
                                        can.manageModules && (
                                            <ColumnActions
                                                project={project.code}
                                                status={column.status}
                                                statuses={context.statuses}
                                            />
                                        )
                                    }
                                    count={ids.length}
                                    project={project.code}
                                    column={
                                        view.from.find(
                                            (c) => c.status === column.status,
                                        ) ?? column
                                    }
                                    cards={ids
                                        // thẻ đang kéo vẫn hiện để thấy chỗ sẽ thả
                                        .filter(
                                            (id) => !hiding || id === dragging,
                                        )
                                        .flatMap((id) => cards.get(id) ?? [])}
                                    moreUrl={listUrl(column.status)}
                                    types={context.creatable.filter(
                                        (type) =>
                                            type !== 'subtask' &&
                                            // tạo bug ở cột nhóm Xong là đóng bug
                                            (type !== 'bug' ||
                                                context.closeBug ||
                                                status(column.status)
                                                    .category !== 'done'),
                                    )}
                                    filtered={filtered}
                                />
                            );
                        })}
                    </HScroll>
                    <DragOverlay>
                        {overlay && (
                            <div className="kcard is-overlay">
                                <CardBody
                                    project={project.code}
                                    card={overlay}
                                />
                            </div>
                        )}
                    </DragOverlay>
                </DndContext>
            </ProjectLayout>
        </>
    );
}

TicketBoard.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
