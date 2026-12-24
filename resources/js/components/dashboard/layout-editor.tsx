import {
    closestCenter,
    closestCorners,
    DndContext,
    DragOverlay,
    MeasuringStrategy,
    pointerWithin,
    useDroppable,
} from '@dnd-kit/core';
import type {
    CollisionDetection,
    DragEndEvent,
    DragOverEvent,
    Modifier,
    UniqueIdentifier,
} from '@dnd-kit/core';
import {
    arrayMove,
    rectSortingStrategy,
    SortableContext,
    useSortable,
    verticalListSortingStrategy,
} from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import {
    ArrowLeftRight,
    Eye,
    EyeOff,
    GripVertical,
    PanelLeft,
    PanelRight,
    Plus,
    RectangleHorizontal,
    RotateCcw,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useTicketDrag } from '@/hooks/use-ticket-drag';
import {
    DEFAULT_LAYOUT,
    LISTS,
    listOf,
    moveWidget,
    sameLayout,
    ZONES,
} from '@/lib/dashboard-layout';
import type {
    DashboardLayout,
    List,
    StatId,
    WidgetId,
    Zone,
} from '@/lib/dashboard-layout';
import { useT } from '@/lib/i18n';

export type WidgetInfo = {
    icon: LucideIcon;
    title: string;
    /** Đang bật mà trang chưa hiện (chưa có dữ liệu): nói rõ để khỏi tưởng lỗi */
    note?: string;
};
export type StatInfo = { icon: LucideIcon; tone: string; label: string };

/** Kéo gần mép thì trang tự cuộn: đủ nhanh để tới vùng khác, nhưng không trôi mất chỗ định thả như mức mặc định */
const SCROLL = { threshold: { x: 0, y: 0.2 }, acceleration: 4 };

/** Đo lại mọi vùng sau mỗi lần bố cục đổi: đo một lần lúc bắt đầu kéo thì vùng đã dời chỗ mà vẫn tính theo chỗ cũ */
const MEASURE = { droppable: { strategy: MeasuringStrategy.Always } };

const ZONE_ICON: Record<Zone, LucideIcon> = {
    top: RectangleHorizontal,
    left: PanelLeft,
    right: PanelRight,
};

/** Ô đang kéo rộng tối đa 480px (.is-overlay): cầm ô cả chiều ngang ở mép phải thì dời ô về dưới con trỏ */
const underPointer: Modifier = ({
    activatorEvent: e,
    draggingNodeRect: rect,
    transform,
}) => {
    const x =
        e instanceof MouseEvent
            ? e.clientX
            : typeof TouchEvent !== 'undefined' && e instanceof TouchEvent
              ? e.touches[0]?.clientX
              : undefined;

    return rect && x !== undefined
        ? {
              ...transform,
              x: transform.x + Math.max(0, x - rect.left - 240),
          }
        : transform;
};

const zoneId = (list: List) => `zone:${list}`;

/**
 * Kéo bằng chuột, chạm: con trỏ ở vùng nào thì lấy vùng đó, rồi tới ô gần nhất trong vùng; ngoài mọi vùng thì đứng yên ở
 * chỗ đang có. Bàn phím không có con trỏ: lấy góc gần nhất.
 */
const collide: CollisionDetection = (args) => {
    if (!args.pointerCoordinates) {
        return closestCorners(args);
    }

    const zone = pointerWithin(args).find((hit) =>
        String(hit.id).startsWith('zone:'),
    );

    if (!zone) {
        return [];
    }

    const inside = args.droppableContainers.filter(
        (c) =>
            !String(c.id).startsWith('zone:') &&
            zoneId(c.data.current?.list as List) === zone.id,
    );
    const nearest = closestCenter({ ...args, droppableContainers: inside });

    return nearest.length > 0 ? nearest : [zone];
};

function useTile(id: string, data?: { list: List }) {
    const s = useSortable({ id, data });

    return {
        node: {
            ref: s.setNodeRef,
            style: {
                transform: CSS.Translate.toString(s.transform),
                transition: s.transition,
            },
            'data-dragging': s.isDragging || undefined,
            // kéo được cả ô; bàn phím dùng nút sáu chấm
            onMouseDown: s.listeners?.onMouseDown as React.MouseEventHandler,
            onTouchStart: s.listeners?.onTouchStart as React.TouchEventHandler,
        },
        handle: {
            ref: s.setActivatorNodeRef,
            ...s.attributes,
            onKeyDown: s.listeners?.onKeyDown as React.KeyboardEventHandler,
        },
    };
}

function Handle({
    label,
    ...props
}: { label: string } & React.ComponentProps<'button'>) {
    return (
        <button
            type="button"
            className="drag-handle"
            {...props}
            aria-label={label}
        >
            <GripVertical className="size-4" aria-hidden="true" />
        </button>
    );
}

function TileBody({
    id,
    info,
    children,
}: {
    id: WidgetId;
    info: WidgetInfo;
    children?: ReactNode;
}) {
    const t = useT();

    return (
        <>
            <info.icon className="dash-tile__icon" aria-hidden="true" />
            <span className="dash-tile__text">
                <strong>{info.title}</strong>
                <span className="muted">{t(`dashboard.about.${id}`)}</span>
                {info.note && (
                    <span className="dash-tile__note">{info.note}</span>
                )}
            </span>
            {children}
        </>
    );
}

function Tile({
    id,
    list,
    info,
    onMove,
}: {
    id: WidgetId;
    list: List;
    info: WidgetInfo;
    onMove: (to: List) => void;
}) {
    const t = useT();
    const { node, handle } = useTile(id, { list });
    const hidden = list === 'hidden';

    return (
        <li {...node} className="dash-tile" data-test={`widget-${id}`}>
            <Handle
                label={t('tickets.drag', { key: info.title })}
                {...handle}
            />
            <TileBody id={id} info={hidden ? { ...info, note: '' } : info}>
                <span className="dash-tile__tools">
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
                        <DropdownMenuContent align="end">
                            {ZONES.filter((z) => z !== list).map((z) => {
                                const Icon = ZONE_ICON[z];

                                return (
                                    <DropdownMenuItem
                                        key={z}
                                        onSelect={() => onMove(z)}
                                        data-test={`to-${z}`}
                                    >
                                        <Icon aria-hidden="true" />
                                        {t(`dashboard.layout.zone.${z}`)}
                                    </DropdownMenuItem>
                                );
                            })}
                        </DropdownMenuContent>
                    </DropdownMenu>
                    {!hidden && (
                        <Button
                            variant="neutral"
                            size="sm"
                            aria-label={t('dashboard.layout.hide_one', {
                                name: info.title,
                            })}
                            onClick={() => onMove('hidden')}
                            data-test={`hide-${id}`}
                        >
                            <EyeOff />
                            {t('dashboard.layout.hide')}
                        </Button>
                    )}
                </span>
            </TileBody>
        </li>
    );
}

function ZoneBox({
    list,
    ids,
    children,
}: {
    list: List;
    ids: WidgetId[];
    children: ReactNode;
}) {
    const t = useT();
    const { setNodeRef } = useDroppable({ id: zoneId(list) });

    return (
        <section
            ref={setNodeRef}
            className={`dash-zone is-${list}`}
            data-test={`zone-${list}`}
            data-tour={`dashboard-zone-${list}`}
        >
            <h3 className="dash-zone__title">
                {t(`dashboard.layout.zone.${list}`)}
            </h3>
            <SortableContext items={ids} strategy={verticalListSortingStrategy}>
                <ul className="dash-zone__list">{children}</ul>
            </SortableContext>
            {ids.length === 0 && (
                <p className="dash-zone__empty">
                    {t(
                        list === 'hidden'
                            ? 'dashboard.layout.none_hidden'
                            : 'dashboard.layout.drop_here',
                    )}
                </p>
            )}
        </section>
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
    const { node, handle } = useTile(id);

    return (
        <li
            {...node}
            className="dash-tile"
            data-hidden={hidden || undefined}
            data-test={`stat-${id}`}
        >
            <Handle
                label={t('tickets.drag', { key: info.label })}
                {...handle}
            />
            <info.icon className="dash-tile__icon" aria-hidden="true" />
            <span className="dash-tile__text">{info.label}</span>
            <button
                type="button"
                className="dash-tile__eye"
                aria-pressed={!hidden}
                aria-label={t(
                    hidden
                        ? 'dashboard.layout.show_card'
                        : 'dashboard.layout.hide_card',
                    { name: info.label },
                )}
                data-tip={t(
                    hidden
                        ? 'dashboard.layout.show_card'
                        : 'dashboard.layout.hide_card',
                    { name: info.label },
                )}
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

/**
 * Sắp xếp trang Tổng quan: mỗi widget là một ô gọn nằm đúng vùng của nó, kéo sang vùng khác hoặc vào "Đang ẩn".
 * Làm trên ô gọn thay vì trên widget thật: widget cao cả màn hình thì không kéo nổi, trên điện thoại lại càng không.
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
    widgets: Partial<Record<WidgetId, WidgetInfo>>;
    stats: Partial<Record<StatId, StatInfo>>;
    onSave: (layout: DashboardLayout) => void;
    onCancel: () => void;
}) {
    const t = useT();
    const [draft, setDraft] = useState(layout);
    /** Bố cục lúc bắt đầu kéo, để Esc trả về chỗ cũ */
    const [before, setBefore] = useState<DashboardLayout | null>(null);
    const [active, setActive] = useState<WidgetId | null>(null);
    const name = (id: UniqueIdentifier) =>
        widgets[id as WidgetId]?.title ??
        stats[id as StatId]?.label ??
        (String(id).startsWith('zone:')
            ? t(`dashboard.layout.zone.${String(id).slice(5)}`)
            : '');
    const { sensors, accessibility } = useTicketDrag(name);
    const a11y = {
        ...accessibility,
        screenReaderInstructions: {
            draggable: t('dashboard.layout.drag_help'),
        },
    };
    const shown = (list: List) => draft[list].filter((id) => widgets[id]);
    const cards = draft.stats.filter((id) => stats[id]);
    const listAt = (id: UniqueIdentifier): List =>
        LISTS.find((l) => zoneId(l) === id) ?? listOf(draft, id as WidgetId);

    /** Sang vùng khác thì chuyển ngay để thấy chỗ sẽ thả */
    const over = ({ active: a, over: o }: DragOverEvent) => {
        const id = a.id as WidgetId;

        if (!o || listAt(o.id) === listOf(draft, id)) {
            return;
        }

        const to = listAt(o.id);
        const at = draft[to].indexOf(o.id as WidgetId);
        setDraft(moveWidget(draft, id, to, at < 0 ? undefined : at));
    };

    const end = ({ active: a, over: o }: DragEndEvent) => {
        const id = a.id as WidgetId;
        const list = listOf(draft, id);
        const to = o ? draft[list].indexOf(o.id as WidgetId) : -1;
        setActive(null);

        if (to >= 0) {
            setDraft(moveWidget(draft, id, list, to));
        }
    };

    const endStat = ({ active: a, over: o }: DragEndEvent) => {
        if (o && o.id !== a.id) {
            setDraft({
                ...draft,
                stats: arrayMove(
                    draft.stats,
                    draft.stats.indexOf(a.id as StatId),
                    draft.stats.indexOf(o.id as StatId),
                ),
            });
        }
    };

    const zone = (list: List) => {
        const ids = shown(list);

        return (
            <ZoneBox key={list} list={list} ids={ids}>
                {ids.map((id) => (
                    <Tile
                        key={id}
                        id={id}
                        list={list}
                        info={widgets[id] as WidgetInfo}
                        onMove={(to) => setDraft(moveWidget(draft, id, to))}
                    />
                ))}
            </ZoneBox>
        );
    };
    const dragged = active && widgets[active];

    return (
        <div className="dash-edit" data-test="layout-editor">
            <p className="muted">{t('dashboard.layout.intro')}</p>
            <DndContext
                sensors={sensors}
                accessibility={a11y}
                collisionDetection={collide}
                autoScroll={SCROLL}
                measuring={MEASURE}
                onDragStart={({ active: a }) => {
                    setActive(a.id as WidgetId);
                    setBefore(draft);
                }}
                onDragOver={over}
                onDragEnd={end}
                onDragCancel={() => {
                    setActive(null);
                    setDraft(before ?? layout);
                }}
            >
                <div className="dash-zones">{LISTS.map(zone)}</div>
                <DragOverlay modifiers={[underPointer]}>
                    {active && dragged && (
                        <div className="dash-tile is-overlay">
                            <span className="drag-handle" aria-hidden="true">
                                <GripVertical className="size-4" />
                            </span>
                            <TileBody id={active} info={dragged} />
                        </div>
                    )}
                </DragOverlay>
            </DndContext>
            {!shown('hidden').includes('stats') && (
                <section
                    className="dash-zone"
                    data-test="zone-stats"
                    data-tour="dashboard-zone-stats"
                >
                    <h3 className="dash-zone__title">
                        {t('dashboard.layout.cards')}
                    </h3>
                    <DndContext
                        sensors={sensors}
                        accessibility={a11y}
                        collisionDetection={closestCenter}
                        onDragEnd={endStat}
                    >
                        <SortableContext
                            items={cards}
                            strategy={rectSortingStrategy}
                        >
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
                                                setDraft({
                                                    ...draft,
                                                    stats_hidden: off
                                                        ? draft.stats_hidden.filter(
                                                              (s) => s !== id,
                                                          )
                                                        : [
                                                              ...draft.stats_hidden,
                                                              id,
                                                          ],
                                                })
                                            }
                                        />
                                    );
                                })}
                            </ul>
                        </SortableContext>
                    </DndContext>
                </section>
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
                        onClick={() => onSave(draft)}
                        data-test="layout-save"
                    >
                        {t('common.save')}
                    </Button>
                </span>
            </div>
        </div>
    );
}
