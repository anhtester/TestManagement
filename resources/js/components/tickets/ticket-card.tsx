import type { DraggableSyntheticListeners } from '@dnd-kit/core';
import { useSortable } from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import { Link } from '@inertiajs/react';
import {
    Bot,
    Check,
    GripVertical,
    Link2,
    ListTree,
    MessageSquare,
} from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { LevelDot, PriorityIcon } from '@/components/asset-pills';
import { SeverityDot, SeverityIcon } from '@/components/runs/pills';
import CardMenu, {
    AssigneeButton,
    RenameField,
} from '@/components/tickets/card-menu';
import {
    DueDate,
    LabelPill,
    TicketStatusPill,
    TypeIcon,
    TypePill,
    useTicketType,
} from '@/components/tickets/pills';
import { useCopyOnce } from '@/hooks/use-clipboard';
import { useT } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { Card } from '@/types/ticket';

/** Địa chỉ ticket theo mã: /projects/CRM/tickets/CRM-29 */
export function ticketUrl(project: string, number: number): string {
    return `/projects/${project}/ticket/${project}-${number}`;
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

/** Thông tin phụ: chỉ hiện thứ nào có, mỗi thứ một icon kèm số; tên đầy đủ ở tooltip */
function CardExtra({ project, card }: { project: string; card: Card }) {
    const t = useT();
    const [done, total] = card.subtasks;

    return (
        <span className="kcard__extra empty:hidden">
            {card.unconfirmed && (
                <span className="pill pill-no-dot pill-amber">
                    <Bot className="size-4 shrink-0" aria-hidden="true" />
                    {t('bugs.unconfirmed')}
                </span>
            )}
            {card.labels.map((l) => (
                <LabelPill key={l.id} name={l.name} color={l.color} />
            ))}
            {card.parent && (
                <span
                    className="kcard__fact"
                    data-tip={`${card.parent.key} · ${card.parent.title ?? ''}`}
                >
                    <TypeIcon type={card.parent.type} />
                    <Link
                        href={ticketUrl(project, card.parent.number)}
                        className="kcard__key"
                        draggable={false}
                    >
                        {card.parent.key}
                    </Link>
                </span>
            )}
            <DueDate card={card} />
            {total > 0 && (
                <span
                    className="kcard__fact"
                    data-tip={t('tickets.type.subtask')}
                >
                    <ListTree className="size-4 shrink-0" aria-hidden="true" />
                    <span>
                        {done}/{total}
                    </span>
                    <span className="sr-only">{t('tickets.type.subtask')}</span>
                </span>
            )}
            {card.comments > 0 && (
                <span className="kcard__fact" data-tip={t('tickets.comments')}>
                    <MessageSquare
                        className="size-4 shrink-0"
                        aria-hidden="true"
                    />
                    <span>{card.comments}</span>
                    <span className="sr-only">{t('tickets.comments')}</span>
                </span>
            )}
        </span>
    );
}

/** Icon loại ticket: rê chuột vào thành icon link, bấm để sao chép link của ticket (người dùng yêu cầu 25-12-2026) */
function CopyLink({ project, card }: { project: string; card: Card }) {
    const t = useT();
    const type = useTicketType()(card.type);
    const [done, copy] = useCopyOnce(
        `${window.location.origin}${ticketUrl(project, card.number)}`,
    );

    return (
        <button
            type="button"
            className="kcard__link"
            data-done={done || undefined}
            data-tip={
                done
                    ? t('common.copied')
                    : `${type.name} · ${t('tickets.card.copy_link')}`
            }
            data-tip-live=""
            data-test="copy-link"
            aria-label={`${type.name} ${card.key} · ${t('tickets.card.copy_link')}`}
            onClick={() => void copy()}
        >
            <TypeIcon type={card.type} />
            {done ? <Check aria-hidden="true" /> : <Link2 aria-hidden="true" />}
        </button>
    );
}

/** Icon có tooltip và lời đọc: Priority, mức ảnh hưởng ở chân thẻ */
function Mark({ label, children }: { label: string; children: ReactNode }) {
    return (
        <span className="inline-flex" data-tip={label}>
            {children}
            <span className="sr-only">{label}</span>
        </span>
    );
}

/**
 * Nội dung thẻ Kanban, gọn hai dòng như Jira (người dùng yêu cầu 25-12-2026): tên, rồi loại + mã bên trái, Priority và
 * người phụ trách bên phải. title: thay tên bằng ô đổi tên; tools: nút bút chì, ba chấm.
 */
export function CardBody({
    project,
    card,
    title,
    tools,
}: {
    project: string;
    card: Card;
    title?: ReactNode;
    tools?: ReactNode;
}) {
    const t = useT();
    return (
        <>
            {tools}
            {title || (
                <Link
                    href={ticketUrl(project, card.number)}
                    className="kcard__title"
                    draggable={false}
                >
                    {card.title}
                </Link>
            )}
            <CardExtra project={project} card={card} />
            <span className="kcard__foot">
                <span className="kcard__fact" data-test={`type-${card.type}`}>
                    <CopyLink project={project} card={card} />
                    <Link
                        href={ticketUrl(project, card.number)}
                        className="kcard__key"
                        draggable={false}
                    >
                        {card.key}
                    </Link>
                </span>
                <span className="kcard__marks">
                    {card.severity && (
                        <Mark
                            label={`Severity: ${t(`bugs.severity.${card.severity}`)}`}
                        >
                            <SeverityIcon severity={card.severity} />
                        </Mark>
                    )}
                    {card.priority && (
                        <Mark
                            label={`Priority: ${t(`assets.level.${card.priority}`)}`}
                        >
                            <PriorityIcon level={card.priority} />
                        </Mark>
                    )}
                    <AssigneeButton project={project} card={card} />
                </span>
            </span>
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
    first,
    last,
}: {
    project: string;
    card: Card;
    first?: number;
    last?: number;
}) {
    const t = useT();
    const { node, handle } = useDragItem(card);
    const [renaming, setRenaming] = useState(false);

    return (
        <li
            {...node}
            className={cn('kcard', card.can_move && 'is-movable')}
            data-key={card.key}
        >
            <CardBody
                project={project}
                card={card}
                title={
                    renaming && (
                        <RenameField
                            project={project}
                            card={card}
                            onDone={() => setRenaming(false)}
                        />
                    )
                }
                tools={
                    !renaming && (
                        <span className="kcard__tools">
                            {card.can_move && (
                                <DragHandle
                                    label={t('tickets.drag', { key: card.key })}
                                    handle={handle}
                                />
                            )}
                            <CardMenu
                                project={project}
                                card={card}
                                first={first}
                                last={last}
                                onRename={() => setRenaming(true)}
                            />
                        </span>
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
