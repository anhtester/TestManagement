import { DndContext, closestCenter } from '@dnd-kit/core';
import type { DragEndEvent, Modifier } from '@dnd-kit/core';
import {
    SortableContext,
    arrayMove,
    useSortable,
    verticalListSortingStrategy,
} from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import * as PopoverPrimitive from '@radix-ui/react-popover';
import {
    Eye,
    EyeOff,
    GripVertical,
    Pin,
    PinOff,
    RotateCcw,
    SlidersVertical,
} from 'lucide-react';
import { useRef } from 'react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import type { Columns } from '@/hooks/use-columns';
import { useTicketDrag } from '@/hooks/use-ticket-drag';
import { returnFocusForKeyboard } from '@/lib/focus';
import { useT } from '@/lib/i18n';

/** Kéo cột chỉ đi lên xuống */
const vertical: Modifier = ({ transform }) => ({ ...transform, x: 0 });

/** Nút Tuỳ chỉnh cột: ẩn / hiện, ghim trái / phải, kéo đổi thứ tự. Ẩn ở điện thoại vì bảng ở đó tự gọn cột. */
export default function ColumnMenu<T>({ columns }: { columns: Columns<T> }) {
    const t = useT();
    const { items } = columns;
    const dragging = useRef(false);
    const { sensors, accessibility } = useTicketDrag(
        (id) => items.find((c) => c.id === id)?.label ?? '',
    );
    const drop = ({ active, over }: DragEndEvent) => {
        dragging.current = false;

        if (over && over.id !== active.id) {
            const ids = items.map((c) => c.id);
            columns.reorder(
                arrayMove(
                    ids,
                    ids.indexOf(String(active.id)),
                    ids.indexOf(String(over.id)),
                ),
            );
        }
    };

    return (
        <PopoverPrimitive.Root>
            <Tooltip>
                <TooltipTrigger asChild>
                    <PopoverPrimitive.Trigger asChild>
                        <Button
                            variant="neutral"
                            size="icon"
                            className="hidden aria-expanded:bg-[var(--accent-bg)] aria-expanded:text-[var(--accent)] md:inline-flex"
                            aria-label={t('table.columns')}
                            data-test="column-menu"
                        >
                            <SlidersVertical />
                        </Button>
                    </PopoverPrimitive.Trigger>
                </TooltipTrigger>
                <TooltipContent>{t('table.columns')}</TooltipContent>
            </Tooltip>
            <PopoverPrimitive.Portal>
                <PopoverPrimitive.Content
                    onCloseAutoFocus={returnFocusForKeyboard}
                    align="end"
                    sideOffset={8}
                    collisionPadding={8}
                    aria-label={t('table.columns')}
                    className="popover colmenu"
                    // vị trí do Radix đặt ở khung ngoài
                    style={{ position: 'static' }}
                    onOpenAutoFocus={(e) => {
                        // không đưa con trỏ vào nút đầu, để gợi ý của nút không bật ngay
                        e.preventDefault();
                        (e.target as HTMLElement).focus();
                    }}
                    onEscapeKeyDown={(e) =>
                        // Esc khi đang kéo là huỷ kéo, chưa đóng menu
                        dragging.current && e.preventDefault()
                    }
                >
                    <div className="colmenu__head">
                        <Button
                            variant="ghost"
                            size="sm"
                            disabled={!columns.customized}
                            onClick={columns.reset}
                            data-test="columns-reset"
                        >
                            <RotateCcw />
                            {t('table.reset')}
                        </Button>
                        <Button
                            variant="ghost"
                            size="sm"
                            disabled={!columns.pinned}
                            onClick={columns.unpin}
                            data-test="columns-unpin"
                        >
                            <PinOff />
                            {t('table.unpin')}
                        </Button>
                    </div>
                    <DndContext
                        sensors={sensors}
                        accessibility={{
                            ...accessibility,
                            screenReaderInstructions: {
                                draggable: t('table.drag_help'),
                            },
                        }}
                        collisionDetection={closestCenter}
                        modifiers={[vertical]}
                        onDragStart={() => {
                            dragging.current = true;
                        }}
                        onDragCancel={() => {
                            dragging.current = false;
                        }}
                        onDragEnd={drop}
                    >
                        <SortableContext
                            items={items.map((c) => c.id)}
                            strategy={verticalListSortingStrategy}
                        >
                            <ul className="colmenu__list">
                                {items.map((c) => (
                                    <ColumnRow
                                        key={c.id}
                                        item={c}
                                        columns={columns}
                                    />
                                ))}
                            </ul>
                        </SortableContext>
                    </DndContext>
                </PopoverPrimitive.Content>
            </PopoverPrimitive.Portal>
        </PopoverPrimitive.Root>
    );
}

function ColumnRow<T>({
    item,
    columns,
}: {
    item: Columns<T>['items'][number];
    columns: Columns<T>;
}) {
    const t = useT();
    const { id, label, hidden, pin } = item;
    const sortable = useSortable({ id });
    const name = { column: label };

    return (
        <li
            ref={sortable.setNodeRef}
            className="colmenu__row"
            data-hidden={hidden || undefined}
            data-dragging={sortable.isDragging || undefined}
            data-test={`column-${id}`}
            style={{
                transform: CSS.Transform.toString(sortable.transform),
                transition: sortable.transition,
            }}
        >
            <button
                type="button"
                ref={sortable.setActivatorNodeRef}
                className="drag-handle"
                {...sortable.attributes}
                {...sortable.listeners}
                aria-label={t('tickets.drag', { key: label })}
            >
                <GripVertical className="size-4" aria-hidden="true" />
            </button>
            <span className="colmenu__name">{label}</span>
            <span className="colmenu__tools" role="group" aria-label={label}>
                <Tool
                    label={t(hidden ? 'table.show' : 'table.hide', name)}
                    pressed={!hidden}
                    onClick={() => columns.toggle(id)}
                >
                    {hidden ? <EyeOff /> : <Eye />}
                </Tool>
                <Tool
                    label={t(
                        pin === 'left' ? 'table.unpin_one' : 'table.pin_left',
                        name,
                    )}
                    pressed={pin === 'left'}
                    disabled={hidden}
                    onClick={() => columns.pin(id, 'left')}
                >
                    <Pin className="rotate-90" />
                </Tool>
                <Tool
                    label={t(
                        pin === 'right' ? 'table.unpin_one' : 'table.pin_right',
                        name,
                    )}
                    pressed={pin === 'right'}
                    disabled={hidden}
                    onClick={() => columns.pin(id, 'right')}
                >
                    <Pin className="-rotate-90" />
                </Tool>
            </span>
        </li>
    );
}

function Tool({
    label,
    pressed,
    disabled,
    onClick,
    children,
}: {
    label: string;
    pressed: boolean;
    disabled?: boolean;
    onClick: () => void;
    children: ReactNode;
}) {
    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <button
                    type="button"
                    aria-label={label}
                    aria-pressed={pressed}
                    disabled={disabled}
                    onClick={onClick}
                >
                    {children}
                </button>
            </TooltipTrigger>
            <TooltipContent>{label}</TooltipContent>
        </Tooltip>
    );
}
