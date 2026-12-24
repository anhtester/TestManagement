import {
    closestCenter,
    DndContext,
    DragOverlay,
    MouseSensor,
    TouchSensor,
    useDraggable,
    useSensor,
    useSensors,
} from '@dnd-kit/core';
import type { DragEndEvent, Modifier } from '@dnd-kit/core';
import {
    arrayMove,
    rectSortingStrategy,
    SortableContext,
    useSortable,
} from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import {
    ArrowDown,
    ArrowLeftRight,
    ArrowUp,
    Eye,
    EyeOff,
    GripVertical,
    Plus,
    RotateCcw,
    Trash2,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import {
    useCallback,
    useEffect,
    useLayoutEffect,
    useRef,
    useState,
} from 'react';
import type { CSSProperties, ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { findHint } from '@/components/dashboard/drop-hint';
import type { Hint } from '@/components/dashboard/drop-hint';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useTicketDrag } from '@/hooks/use-ticket-drag';
import {
    addRow,
    COLUMN_KINDS,
    COLUMNS,
    DEFAULT_LAYOUT,
    MAX_ROWS,
    placeWidget,
    removeRow,
    sameLayout,
    setColumns,
    stepTarget,
    swapRows,
    trimRows,
} from '@/lib/dashboard-layout';
import type {
    Columns,
    DashboardLayout,
    StatId,
    Target,
    WidgetId,
} from '@/lib/dashboard-layout';
import { useT } from '@/lib/i18n';

export type WidgetInfo = {
    icon: LucideIcon;
    title: string;
    /** Đang bật mà trang chưa hiện (chưa có dữ liệu): nói rõ để khỏi tưởng lỗi */
    note?: string;
};
export type StatInfo = { icon: LucideIcon; tone: string; label: string };
type Infos = Partial<Record<WidgetId, WidgetInfo>>;

/** Tỉ lệ các cột, cho CSS */
export const gridOf = (weights: readonly number[]) =>
    ({
        '--dash-cols': weights.map((n) => `minmax(0, ${n}fr)`).join(' '),
    }) as CSSProperties;

/** Kéo gần mép thì trang tự cuộn: đủ nhanh để tới hàng khác, nhưng không trôi mất chỗ định thả như mức mặc định */
const SCROLL = { threshold: { x: 0, y: 0.2 }, acceleration: 4 };

const pointOf = (e: Event | null): { x: number; y: number } | null => {
    if (e instanceof MouseEvent) {
        return { x: e.clientX, y: e.clientY };
    }

    const touch =
        typeof TouchEvent !== 'undefined' && e instanceof TouchEvent
            ? e.touches[0]
            : undefined;

    return touch ? { x: touch.clientX, y: touch.clientY } : null;
};

/** Ô đang kéo nằm lệch xuống dưới con trỏ, để không che khung gợi ý */
const besidePointer: Modifier = ({
    activatorEvent,
    draggingNodeRect: rect,
    transform,
}) => {
    const p = pointOf(activatorEvent);

    return rect && p
        ? {
              ...transform,
              x: transform.x + p.x - rect.left + 14,
              y: transform.y + p.y - rect.top + 14,
          }
        : transform;
};

/** Hình nhỏ của một kiểu chia cột */
function Shape({ columns }: { columns: Columns }) {
    return (
        <span className="dash-shape" aria-hidden="true">
            {COLUMNS[columns].map((n, i) => (
                <span key={i} style={{ flexGrow: n }} />
            ))}
        </span>
    );
}

function Shapes({
    label,
    value,
    disabled,
    onPick,
    test,
}: {
    label: string;
    value?: Columns;
    disabled?: boolean;
    onPick: (columns: Columns) => void;
    test: string;
}) {
    const t = useT();

    return (
        <span className="dash-shapes" role="group" aria-label={label}>
            {COLUMN_KINDS.map((c) => (
                <button
                    key={c}
                    type="button"
                    disabled={disabled}
                    aria-pressed={value === undefined ? undefined : value === c}
                    aria-label={t(`dashboard.layout.columns.${c}`)}
                    data-tip={t(`dashboard.layout.columns.${c}`)}
                    onClick={() => onPick(c)}
                    data-test={`${test}-${c}`}
                >
                    <Shape columns={c} />
                </button>
            ))}
        </span>
    );
}

function Tile({
    id,
    info,
    hidden,
    onStep,
    children,
}: {
    id: WidgetId;
    info: WidgetInfo;
    hidden: boolean;
    /** Phím mũi tên trên nút sáu chấm */
    onStep: (key: string) => boolean;
    children: ReactNode;
}) {
    const t = useT();
    const drag = useDraggable({ id });

    return (
        <li
            ref={drag.setNodeRef}
            className="dash-tile"
            data-dragging={drag.isDragging || undefined}
            data-widget={id}
            data-test={`widget-${id}`}
            // kéo được cả ô; bàn phím dùng nút sáu chấm
            onMouseDown={drag.listeners?.onMouseDown as React.MouseEventHandler}
            onTouchStart={
                drag.listeners?.onTouchStart as React.TouchEventHandler
            }
        >
            <button
                type="button"
                ref={drag.setActivatorNodeRef}
                className="drag-handle"
                aria-label={t('tickets.drag', { key: info.title })}
                aria-describedby="dash-drag-help"
                onKeyDown={(e) => {
                    if (onStep(e.key)) {
                        e.preventDefault();
                    }
                }}
            >
                <GripVertical className="size-4" aria-hidden="true" />
            </button>
            <info.icon className="dash-tile__icon" aria-hidden="true" />
            <span className="dash-tile__text">
                <strong>{info.title}</strong>
                <span className="muted">{t(`dashboard.about.${id}`)}</span>
                {info.note && !hidden && (
                    <span className="dash-tile__note">{info.note}</span>
                )}
            </span>
            <span className="dash-tile__tools">{children}</span>
        </li>
    );
}

function StatTile({
    id,
    info,
    hidden,
    onToggle,
}: {
    id: StatId;
    info: StatInfo;
    hidden: boolean;
    onToggle: () => void;
}) {
    const t = useT();
    const s = useSortable({ id });
    const label = t(
        hidden ? 'dashboard.layout.show_card' : 'dashboard.layout.hide_card',
        { name: info.label },
    );

    return (
        <li
            ref={s.setNodeRef}
            className="dash-tile"
            style={{
                transform: CSS.Translate.toString(s.transform),
                transition: s.transition,
            }}
            data-dragging={s.isDragging || undefined}
            data-hidden={hidden || undefined}
            data-test={`stat-${id}`}
            onMouseDown={s.listeners?.onMouseDown as React.MouseEventHandler}
            onTouchStart={s.listeners?.onTouchStart as React.TouchEventHandler}
        >
            <button
                type="button"
                className="drag-handle"
                ref={s.setActivatorNodeRef}
                {...s.attributes}
                onKeyDown={s.listeners?.onKeyDown as React.KeyboardEventHandler}
                aria-label={t('tickets.drag', { key: info.label })}
            >
                <GripVertical className="size-4" aria-hidden="true" />
            </button>
            <info.icon className="dash-tile__icon" aria-hidden="true" />
            <span className="dash-tile__text">{info.label}</span>
            <button
                type="button"
                className="dash-tile__eye"
                aria-pressed={!hidden}
                aria-label={label}
                data-tip={label}
                onClick={onToggle}
                data-test={`toggle-${id}`}
            >
                {hidden ? (
                    <EyeOff aria-hidden="true" />
                ) : (
                    <Eye aria-hidden="true" />
                )}
            </button>
        </li>
    );
}

/** Thẻ số liệu: kéo đổi thứ tự, con mắt ẩn hiện từng thẻ */
function StatCards({
    draft,
    stats,
    onChange,
}: {
    draft: DashboardLayout;
    stats: Partial<Record<StatId, StatInfo>>;
    onChange: (layout: DashboardLayout) => void;
}) {
    const t = useT();
    const { sensors, accessibility } = useTicketDrag(
        (id) => stats[id as StatId]?.label ?? '',
    );
    const cards = draft.stats.filter((id) => stats[id]);
    const end = ({ active, over }: DragEndEvent) => {
        if (over && over.id !== active.id) {
            onChange({
                ...draft,
                stats: arrayMove(
                    draft.stats,
                    draft.stats.indexOf(active.id as StatId),
                    draft.stats.indexOf(over.id as StatId),
                ),
            });
        }
    };

    return (
        <section
            className="dash-zone"
            data-test="zone-stats"
            data-tour="dashboard-zone-stats"
        >
            <h3 className="dash-zone__title">{t('dashboard.layout.cards')}</h3>
            <DndContext
                sensors={sensors}
                accessibility={{
                    ...accessibility,
                    screenReaderInstructions: {
                        draggable: t('dashboard.layout.drag_help'),
                    },
                }}
                collisionDetection={closestCenter}
                onDragEnd={end}
            >
                <SortableContext items={cards} strategy={rectSortingStrategy}>
                    <ul className="dash-cards">
                        {cards.map((id) => {
                            const off = draft.stats_hidden.includes(id);

                            return (
                                <StatTile
                                    key={id}
                                    id={id}
                                    info={stats[id] as StatInfo}
                                    hidden={off}
                                    onToggle={() =>
                                        onChange({
                                            ...draft,
                                            stats_hidden: off
                                                ? draft.stats_hidden.filter(
                                                      (s) => s !== id,
                                                  )
                                                : [...draft.stats_hidden, id],
                                        })
                                    }
                                />
                            );
                        })}
                    </ul>
                </SortableContext>
            </DndContext>
        </section>
    );
}

/**
 * Sắp xếp trang Tổng quan: trang là nhiều hàng, mỗi hàng 1 đến 4 cột, mỗi widget là một ô gọn. Kéo tới đâu khung gợi ý hiện
 * tới đó: chèn vào giữa hai widget, thành cột mới ở mép trái / phải của một ô, thành hàng mới ở khe giữa hai hàng, hoặc ẩn.
 * Bố cục đứng yên lúc kéo, chỉ đổi khi thả (drop-hint.ts). Làm trên ô gọn thay vì widget thật: widget cao cả màn hình thì
 * không kéo nổi, trên điện thoại lại càng không.
 * widgets / stats chỉ gồm phần vai trò của người dùng xem được; phần còn lại giữ nguyên trong bố cục.
 */
export default function LayoutEditor({
    layout,
    widgets,
    stats,
    onSave,
    onCancel,
}: {
    layout: DashboardLayout;
    widgets: Infos;
    stats: Partial<Record<StatId, StatInfo>>;
    onSave: (layout: DashboardLayout) => void;
    onCancel: () => void;
}) {
    const t = useT();
    const [draft, setDraft] = useState(layout);
    const [active, setActive] = useState<WidgetId | null>(null);
    const [hint, setHint] = useState<Hint | null>(null);
    const [said, setSaid] = useState('');
    const root = useRef<HTMLDivElement>(null);
    const pointer = useRef<{ x: number; y: number } | null>(null);
    /** Widget vừa dời bằng bàn phím: ô được dựng lại ở chỗ mới nên phải đưa con trỏ về nút của nó */
    const refocus = useRef<WidgetId | null>(null);
    const sensors = useSensors(
        useSensor(MouseSensor, { activationConstraint: { distance: 6 } }),
        // chạm giữ, để vuốt cuộn trang bình thường
        useSensor(TouchSensor, {
            activationConstraint: { delay: 220, tolerance: 8 },
        }),
    );
    const show = (ids: WidgetId[]) => ids.filter((id) => widgets[id]);
    const cellName = (row: number, cell: number) =>
        t(
            draft.rows[row].cells.length > 1
                ? 'dashboard.layout.place'
                : 'dashboard.layout.row',
            { row: row + 1, column: cell + 1 },
        );

    const aim = useCallback(
        (id: WidgetId) => {
            const p = pointer.current;
            setHint(
                root.current && p
                    ? findHint(root.current, draft, id, p.x, p.y)
                    : null,
            );
        },
        [draft],
    );

    // tự theo con trỏ và theo cuộn: dnd-kit chỉ báo khi ô dời chỗ, trang tự cuộn dưới con trỏ đứng yên thì không
    useEffect(() => {
        if (!active) {
            return;
        }

        const move = (e: Event) => {
            pointer.current = pointOf(e) ?? pointer.current;
            aim(active);
        };
        window.addEventListener('mousemove', move);
        window.addEventListener('touchmove', move, { passive: true });
        window.addEventListener('scroll', move, true);

        return () => {
            window.removeEventListener('mousemove', move);
            window.removeEventListener('touchmove', move);
            window.removeEventListener('scroll', move, true);
        };
    }, [active, aim]);

    useLayoutEffect(() => {
        if (refocus.current) {
            root.current
                ?.querySelector<HTMLElement>(
                    `[data-widget="${refocus.current}"] .drag-handle`,
                )
                ?.focus();
            refocus.current = null;
        }
    }, [draft]);

    const put = (id: WidgetId, to: Target) => {
        const next = placeWidget(draft, id, to);
        const row = next.rows.findIndex((r) => r.cells.flat().includes(id));
        const cell = next.rows[row]?.cells.findIndex((c) => c.includes(id));
        setDraft(next);
        setSaid(
            row < 0
                ? t('dashboard.layout.said_hidden', {
                      name: widgets[id]?.title ?? '',
                  })
                : t('dashboard.layout.said', {
                      name: widgets[id]?.title ?? '',
                      row: row + 1,
                      column: cell + 1,
                      n: next.rows[row].cells[cell].indexOf(id) + 1,
                  }),
        );
    };
    const step = (id: WidgetId) => (key: string) => {
        if (
            key !== 'ArrowUp' &&
            key !== 'ArrowDown' &&
            key !== 'ArrowLeft' &&
            key !== 'ArrowRight'
        ) {
            return false;
        }

        const to = stepTarget(draft, id, key);

        if (to) {
            refocus.current = id;
            put(id, to);
        }

        return true;
    };

    /** Menu chọn thẳng chỗ đặt, không cần kéo */
    const places = (id: WidgetId) => (
        <DropdownMenuContent
            align="end"
            className="max-h-(--radix-dropdown-menu-content-available-height) overflow-y-auto"
        >
            {draft.rows.flatMap((r, row) =>
                r.cells.map(
                    (c, cell) =>
                        !c.includes(id) && (
                            <DropdownMenuItem
                                key={`${row}.${cell}`}
                                onSelect={() =>
                                    put(id, {
                                        kind: 'cell',
                                        row,
                                        cell,
                                        index: c.length,
                                    })
                                }
                                data-test={`to-${row + 1}-${cell + 1}`}
                            >
                                <Shape columns={r.columns} />
                                {cellName(row, cell)}
                            </DropdownMenuItem>
                        ),
                ),
            )}
            {draft.rows.length < MAX_ROWS &&
                (
                    [
                        ['new-first', 0],
                        ['new-last', draft.rows.length],
                    ] as const
                ).map(([key, at]) => (
                    <DropdownMenuItem
                        key={key}
                        onSelect={() => put(id, { kind: 'row', at })}
                        data-test={`to-${key}`}
                    >
                        <Plus aria-hidden="true" />
                        {t(
                            at === 0
                                ? 'dashboard.layout.new_first'
                                : 'dashboard.layout.new_last',
                        )}
                    </DropdownMenuItem>
                ))}
        </DropdownMenuContent>
    );
    const tile = (id: WidgetId) => {
        const info = widgets[id] as WidgetInfo;
        const hidden = draft.hidden.includes(id);

        return (
            <Tile
                key={id}
                id={id}
                info={info}
                hidden={hidden}
                onStep={step(id)}
            >
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <Button
                            variant={hidden ? 'soft' : 'neutral'}
                            size="sm"
                            aria-label={t(
                                hidden
                                    ? 'dashboard.layout.add_one'
                                    : 'dashboard.layout.move_one',
                                { name: info.title },
                            )}
                            data-test={`${hidden ? 'add' : 'move'}-${id}`}
                        >
                            {hidden ? <Plus /> : <ArrowLeftRight />}
                            {t(
                                hidden
                                    ? 'dashboard.layout.add'
                                    : 'dashboard.layout.move',
                            )}
                        </Button>
                    </DropdownMenuTrigger>
                    {places(id)}
                </DropdownMenu>
                {!hidden && (
                    <Button
                        variant="neutral"
                        size="sm"
                        aria-label={t('dashboard.layout.hide_one', {
                            name: info.title,
                        })}
                        onClick={() => put(id, { kind: 'hidden' })}
                        data-test={`hide-${id}`}
                    >
                        <EyeOff />
                        {t('dashboard.layout.hide')}
                    </Button>
                )}
            </Tile>
        );
    };
    const hiddenIds = show(draft.hidden);
    /** Ô trống: chọn luôn widget đang ẩn để đặt vào, không cần kéo */
    const emptyCell = (row: number, cell: number) => (
        <div className="dash-zone__empty">
            <span>{t('dashboard.layout.drop_here')}</span>
            {hiddenIds.length > 0 && (
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <Button
                            variant="soft"
                            size="sm"
                            data-test={`fill-${row + 1}-${cell + 1}`}
                        >
                            <Plus />
                            {t('dashboard.layout.pick')}
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent className="max-h-(--radix-dropdown-menu-content-available-height) overflow-y-auto">
                        {hiddenIds.map((id) => {
                            const info = widgets[id] as WidgetInfo;

                            return (
                                <DropdownMenuItem
                                    key={id}
                                    onSelect={() =>
                                        put(id, {
                                            kind: 'cell',
                                            row,
                                            cell,
                                            index: 0,
                                        })
                                    }
                                    data-test={`pick-${id}`}
                                >
                                    <info.icon aria-hidden="true" />
                                    {info.title}
                                </DropdownMenuItem>
                            );
                        })}
                    </DropdownMenuContent>
                </DropdownMenu>
            )}
        </div>
    );
    const dragged = active && widgets[active];
    const stop = () => {
        setActive(null);
        setHint(null);
    };
    const full = draft.rows.length >= MAX_ROWS;

    return (
        <div className="dash-edit" data-test="layout-editor">
            <p className="muted">{t('dashboard.layout.intro')}</p>
            <p id="dash-drag-help" className="sr-only">
                {t('dashboard.layout.arrow_help')}
            </p>
            <p className="sr-only" aria-live="polite">
                {said}
            </p>
            <DndContext
                sensors={sensors}
                autoScroll={SCROLL}
                onDragStart={({ active: a, activatorEvent }) => {
                    pointer.current = pointOf(activatorEvent);
                    setActive(a.id as WidgetId);
                }}
                onDragEnd={() => {
                    if (active && hint) {
                        put(active, hint.target);
                    }

                    stop();
                }}
                onDragCancel={stop}
            >
                <div
                    ref={root}
                    className="dash-rows"
                    data-active={active ? '' : undefined}
                >
                    {draft.rows.map((r, row) => (
                        <section
                            key={row}
                            className="dash-line"
                            data-row={row}
                            data-test={`row-${row + 1}`}
                            data-tour={
                                row === 0 ? 'dashboard-first-row' : undefined
                            }
                            aria-label={t('dashboard.layout.row', {
                                row: row + 1,
                            })}
                        >
                            <header className="dash-line__head">
                                <h3 className="dash-zone__title">
                                    {t('dashboard.layout.row', {
                                        row: row + 1,
                                    })}
                                </h3>
                                <Shapes
                                    label={t('dashboard.layout.columns_label')}
                                    value={r.columns}
                                    onPick={(c) =>
                                        setDraft(setColumns(draft, row, c))
                                    }
                                    test={`columns-${row + 1}`}
                                />
                                <span className="dash-line__tools">
                                    <Button
                                        variant="ghost"
                                        size="icon-sm"
                                        disabled={row === 0}
                                        aria-label={t('dashboard.layout.up', {
                                            row: row + 1,
                                        })}
                                        data-tip={t('dashboard.layout.up', {
                                            row: row + 1,
                                        })}
                                        onClick={() =>
                                            setDraft(
                                                swapRows(draft, row, row - 1),
                                            )
                                        }
                                        data-test={`row-up-${row + 1}`}
                                    >
                                        <ArrowUp />
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="icon-sm"
                                        disabled={row === draft.rows.length - 1}
                                        aria-label={t('dashboard.layout.down', {
                                            row: row + 1,
                                        })}
                                        data-tip={t('dashboard.layout.down', {
                                            row: row + 1,
                                        })}
                                        onClick={() =>
                                            setDraft(
                                                swapRows(draft, row, row + 1),
                                            )
                                        }
                                        data-test={`row-down-${row + 1}`}
                                    >
                                        <ArrowDown />
                                    </Button>
                                    <Button
                                        variant="ghost-danger"
                                        size="icon-sm"
                                        aria-label={t(
                                            'dashboard.layout.remove_row',
                                            { row: row + 1 },
                                        )}
                                        data-tip={t(
                                            'dashboard.layout.remove_row',
                                            { row: row + 1 },
                                        )}
                                        onClick={() =>
                                            setDraft(removeRow(draft, row))
                                        }
                                        data-test={`row-remove-${row + 1}`}
                                    >
                                        <Trash2 />
                                    </Button>
                                </span>
                            </header>
                            <div
                                className="dash-cells"
                                data-n={r.cells.length}
                                style={gridOf(COLUMNS[r.columns])}
                            >
                                {r.cells.map((ids, cell) => (
                                    <div
                                        key={cell}
                                        className="dash-cell"
                                        data-cell={cell}
                                        data-test={`cell-${row + 1}-${cell + 1}`}
                                    >
                                        {show(ids).length === 0 ? (
                                            emptyCell(row, cell)
                                        ) : (
                                            <ul className="dash-zone__list">
                                                {show(ids).map(tile)}
                                            </ul>
                                        )}
                                    </div>
                                ))}
                            </div>
                        </section>
                    ))}
                    <div
                        className="dash-add"
                        data-tour="dashboard-add-row"
                        data-test="add-row"
                    >
                        <strong>{t('dashboard.layout.add_row')}</strong>
                        <Shapes
                            label={t('dashboard.layout.add_row')}
                            disabled={full}
                            onPick={(c) => setDraft(addRow(draft, c))}
                            test="add-row"
                        />
                        <span className="muted">
                            {t(
                                full
                                    ? 'dashboard.layout.rows_full'
                                    : 'dashboard.layout.add_row_help',
                                { max: MAX_ROWS },
                            )}
                        </span>
                    </div>
                    <section
                        className="dash-zone is-hidden"
                        data-hidden-zone
                        data-test="zone-hidden"
                        data-tour="dashboard-zone-hidden"
                    >
                        <h3 className="dash-zone__title">
                            {t('dashboard.layout.hidden')}
                        </h3>
                        {hiddenIds.length === 0 ? (
                            <p className="dash-zone__empty">
                                {t('dashboard.layout.none_hidden')}
                            </p>
                        ) : (
                            <ul className="dash-zone__list">
                                {hiddenIds.map(tile)}
                            </ul>
                        )}
                    </section>
                    {hint && (
                        <div
                            className="dash-hint"
                            style={hint.box}
                            data-kind={hint.target.kind}
                            data-test="drop-hint"
                            aria-hidden="true"
                        >
                            <span>
                                {t(`dashboard.layout.hint.${hint.target.kind}`)}
                            </span>
                        </div>
                    )}
                </div>
                {createPortal(
                    <DragOverlay
                        modifiers={[besidePointer]}
                        dropAnimation={null}
                    >
                        {dragged && (
                            <div className="dash-tile is-overlay">
                                <dragged.icon
                                    className="dash-tile__icon"
                                    aria-hidden="true"
                                />
                                <strong>{dragged.title}</strong>
                            </div>
                        )}
                    </DragOverlay>,
                    document.body,
                )}
            </DndContext>
            {!draft.hidden.includes('stats') && (
                <StatCards draft={draft} stats={stats} onChange={setDraft} />
            )}
            <div className="dash-bar" data-test="layout-bar">
                <Button
                    variant="ghost"
                    disabled={sameLayout(draft, DEFAULT_LAYOUT)}
                    onClick={() => setDraft(DEFAULT_LAYOUT)}
                    data-test="layout-reset"
                >
                    <RotateCcw />
                    {t('dashboard.layout.reset')}
                </Button>
                <span className="dash-bar__end">
                    <Button
                        variant="neutral"
                        onClick={onCancel}
                        data-test="layout-cancel"
                    >
                        {t('common.cancel')}
                    </Button>
                    <Button
                        onClick={() => onSave(trimRows(draft))}
                        data-test="layout-save"
                    >
                        {t('common.save')}
                    </Button>
                </span>
            </div>
        </div>
    );
}
