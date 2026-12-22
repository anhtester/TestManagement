import type { DraggableSyntheticListeners } from '@dnd-kit/core';
import { useSortable } from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import { Link } from '@inertiajs/react';
import { Bot, GripVertical, ListTree, MessageSquare } from 'lucide-react';
import type { ReactNode } from 'react';
import { LevelDot } from '@/components/asset-pills';
import { SeverityDot } from '@/components/runs/pills';
import {
    DueDate,
    LabelPill,
    PersonLabel,
    TicketStatusPill,
    TypeIcon,
    TypePill,
} from '@/components/tickets/pills';
import { useT } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { Card } from '@/types/ticket';

/** Địa chỉ ticket theo mã: /projects/CRM/tickets/CRM-29 */
export function ticketUrl(project: string, number: number): string {
    return `/projects/${project}/tickets/${project}-${number}`;
}

/** Mức ảnh hưởng của bug, và dấu "chưa xác nhận" khi bug do AI mở */
export function BugMeta({ card }: { card: Card }) {
    const t = useT();

    return (
        <>
            {card.unconfirmed && (
                <span className="pill pill-no-dot pill-amber">
                    <Bot className="size-4 shrink-0" aria-hidden="true" />
                    {t('bugs.unconfirmed')}
                </span>
            )}
            {card.severity && <SeverityDot severity={card.severity} />}
        </>
    );
}

/** Nhãn, priority, hạn, số comment, số Subtask: chỉ hiện thứ nào có */
export function CardMeta({ card }: { card: Card }) {
    const t = useT();
    const [done, total] = card.subtasks;

    return (
        <>
            <BugMeta card={card} />
            {card.priority && <LevelDot level={card.priority} />}
            <DueDate card={card} />
            {total > 0 && (
                <span className="inline-flex items-center gap-1.5 text-[var(--muted)]">
                    <ListTree className="size-4 shrink-0" aria-hidden="true" />
                    <span>
                        {done}/{total}
                    </span>
                    <span className="sr-only">{t('tickets.type.subtask')}</span>
                </span>
            )}
            {card.comments > 0 && (
                <span className="inline-flex items-center gap-1.5 text-[var(--muted)]">
                    <MessageSquare
                        className="size-4 shrink-0"
                        aria-hidden="true"
                    />
                    <span>{card.comments}</span>
                    <span className="sr-only">{t('tickets.comments')}</span>
                </span>
            )}
        </>
    );
}

/** Nội dung thẻ Kanban; handle: nút cầm để kéo bằng bàn phím */
export function CardBody({
    project,
    card,
    handle,
}: {
    project: string;
    card: Card;
    handle?: ReactNode;
}) {
    return (
        <>
            <div className="flex items-start gap-2">
                <span className="flex min-w-0 flex-1 flex-wrap items-center gap-x-2 gap-y-1">
                    <TypePill type={card.type} />
                    <span className="font-mono whitespace-nowrap text-[var(--muted)]">
                        {card.key}
                    </span>
                </span>
                {handle}
            </div>
            <Link
                href={ticketUrl(project, card.number)}
                className="kcard__title"
                draggable={false}
            >
                {card.title}
            </Link>
            {card.parent && (
                <span className="flex items-start gap-2 text-[var(--muted)]">
                    <span className="mt-0.5 flex-none">
                        <TypeIcon type={card.parent.type} />
                    </span>
                    <span className="min-w-0 break-words">
                        {card.parent.title}
                    </span>
                </span>
            )}
            {card.labels.length > 0 && (
                <span className="flex flex-wrap gap-1.5">
                    {card.labels.map((l) => (
                        <LabelPill key={l.id} name={l.name} color={l.color} />
                    ))}
                </span>
            )}
            <span className="flex flex-wrap items-center gap-x-4 gap-y-1 empty:hidden">
                <CardMeta card={card} />
            </span>
            <PersonLabel person={card.assignee} />
        </>
    );
}

type Handle = {
    ref: (node: HTMLElement | null) => void;
    listeners: DraggableSyntheticListeners;
    attributes: object;
};

/** Nút cầm: rê chuột kéo được cả thẻ, còn bàn phím thì dùng nút này (Space cầm và thả, mũi tên để chuyển) */
export function DragHandle({
    label,
    handle,
}: {
    label: string;
    handle: Handle;
}) {
    return (
        <button
            type="button"
            ref={handle.ref}
            className="drag-handle"
            aria-label={label}
            {...handle.attributes}
            onKeyDown={
                handle.listeners?.onKeyDown as React.KeyboardEventHandler
            }
        >
            <GripVertical className="size-4" aria-hidden="true" />
        </button>
    );
}

/** Phần kéo thả dùng chung của thẻ Kanban và dòng backlog */
export function useDragItem(card: Card) {
    const sortable = useSortable({ id: card.id, disabled: !card.can_move });

    return {
        node: {
            ref: sortable.setNodeRef,
            style: {
                transform: CSS.Translate.toString(sortable.transform),
                transition: sortable.transition,
            },
            'data-dragging': sortable.isDragging || undefined,
            onMouseDown: sortable.listeners
                ?.onMouseDown as React.MouseEventHandler,
            onTouchStart: sortable.listeners
                ?.onTouchStart as React.TouchEventHandler,
        },
        handle: {
            ref: sortable.setActivatorNodeRef,
            listeners: sortable.listeners,
            attributes: sortable.attributes,
        },
    };
}

export function SortableCard({
    project,
    card,
}: {
    project: string;
    card: Card;
}) {
    const t = useT();
    const { node, handle } = useDragItem(card);

    return (
        <li
            {...node}
            className={cn('kcard', card.can_move && 'is-movable')}
            data-key={card.key}
        >
            <CardBody
                project={project}
                card={card}
                handle={
                    card.can_move && (
                        <DragHandle
                            label={t('tickets.drag', { key: card.key })}
                            handle={handle}
                        />
                    )
                }
            />
        </li>
    );
}

/** Một dòng ticket gọn: dùng cho ticket con, ticket liên kết */
export function TicketLine({
    project,
    ticket,
    children,
}: {
    project: string;
    /** status bỏ trống: không hiện (ticket cha) */
    ticket: Pick<Card, 'key' | 'number' | 'title' | 'type'> &
        Partial<Pick<Card, 'status'>>;
    children?: ReactNode;
}) {
    return (
        <span className="flex flex-wrap items-center gap-x-3 gap-y-1">
            <TypePill type={ticket.type} />
            <Link
                href={ticketUrl(project, ticket.number)}
                className="text-link font-mono"
            >
                {ticket.key}
            </Link>
            <span className="min-w-0 flex-1 basis-[200px] break-words">
                {ticket.title}
            </span>
            {children}
            {ticket.status && <TicketStatusPill status={ticket.status} />}
        </span>
    );
}
