import { DndContext, closestCenter } from '@dnd-kit/core';
import type { DragEndEvent, Modifier } from '@dnd-kit/core';
import {
    arrayMove,
    SortableContext,
    useSortable,
    verticalListSortingStrategy,
} from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import { router, useForm } from '@inertiajs/react';
import { Columns3, GripVertical, Pencil, Trash2 } from 'lucide-react';
import { useState } from 'react';
import CodeText from '@/components/code-text';
import InputError from '@/components/input-error';
import { COLORS, ColorField } from '@/components/tickets/label-manager';
import { statusIcon, StatusPill, useStatus } from '@/components/tickets/pills';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTicketDrag } from '@/hooks/use-ticket-drag';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import { STATUS_CATEGORIES } from '@/types/ticket';
import type { StatusCategory, TicketStatusDef } from '@/types/ticket';

type Color = TicketStatusDef['color'];

/** Màu có sẵn của cột: thêm Xám (cột chưa làm) và Xanh lá vào bộ màu nhãn */
const STATUS_COLORS: [Color, string][] = [
    ['gray', 'var(--skip)'],
    ...COLORS.slice(0, 2),
    ['green', 'var(--pass)'],
    ...COLORS.slice(2),
];

const vertical: Modifier = ({ transform }) => ({ ...transform, x: 0 });

/** Thêm cột, hoặc sửa cột đang chọn */
export function StatusForm({
    project,
    status,
    onDone,
}: {
    project: string;
    status: TicketStatusDef | null;
    onDone: () => void;
}) {
    const t = useT();
    const view = useStatus();
    const form = useForm<{
        name: string;
        color: Color;
        category: StatusCategory;
    }>({
        name: status ? view(status.key).name : '',
        color: status?.color ?? 'blue',
        category: status?.category ?? 'doing',
    });
    const base = `/projects/${project}/ticket-statuses`;

    return (
        <form
            noValidate
            className="grid gap-4"
            data-test="status-form"
            onSubmit={(e) => {
                e.preventDefault();
                form[status ? 'patch' : 'post'](
                    status ? `${base}/${status.id}` : base,
                    {
                        preserveScroll: true,
                        onSuccess: () => {
                            form.reset();
                            onDone();
                        },
                    },
                );
            }}
        >
            <div className="field">
                <Label htmlFor="st-name">{t('tickets.status_name')}</Label>
                <Input
                    id="st-name"
                    required
                    maxLength={60}
                    value={form.data.name}
                    aria-invalid={form.errors.name ? true : undefined}
                    onChange={(e) => form.setData('name', e.target.value)}
                />
                <InputError message={form.errors.name} />
                {status && (
                    <p className="help">
                        <CodeText
                            text={t('tickets.status_key', { key: status.key })}
                        />
                    </p>
                )}
            </div>
            <div className="grid content-start gap-2">
                <span className="label" id="st-category">
                    {t('tickets.status_category')}
                </span>
                <div className="seg" role="group" aria-labelledby="st-category">
                    {STATUS_CATEGORIES.map((c) => (
                        <button
                            key={c}
                            type="button"
                            aria-pressed={form.data.category === c}
                            data-test={`category-${c}`}
                            onClick={() => form.setData('category', c)}
                        >
                            {t(`tickets.category.${c}`)}
                        </button>
                    ))}
                </div>
                <InputError message={form.errors.category} />
            </div>
            <div className="grid content-start gap-2">
                <span className="label" id="st-color">
                    {t('tickets.label_color')}
                </span>
                <ColorField<Color>
                    value={form.data.color}
                    colors={STATUS_COLORS}
                    labelledBy="st-color"
                    onChange={(color) => form.setData('color', color)}
                />
                <InputError message={form.errors.color} />
            </div>
            <div className="form-actions">
                {form.data.name && (
                    <span className="mr-auto">
                        <StatusPill
                            view={{
                                ...view(status?.key ?? '', {
                                    name: form.data.name,
                                    color: form.data.color,
                                    category: form.data.category,
                                }),
                                name: form.data.name,
                                color: form.data.color,
                                category: form.data.category,
                            }}
                        />
                    </span>
                )}
                {status && (
                    <Button type="button" variant="neutral" onClick={onDone}>
                        {t('common.cancel')}
                    </Button>
                )}
                <Button disabled={form.processing} data-test="save-status">
                    {t(status ? 'common.save' : 'tickets.status_add')}
                </Button>
            </div>
        </form>
    );
}

function StatusRow({
    status,
    onEdit,
    onRemove,
}: {
    status: TicketStatusDef;
    onEdit: () => void;
    onRemove: () => void;
}) {
    const t = useT();
    const locale = useLocale();
    const view = useStatus()(status.key);
    const sortable = useSortable({ id: status.id });

    return (
        <li
            ref={sortable.setNodeRef}
            className="colmenu__row"
            data-dragging={sortable.isDragging || undefined}
            data-test={`status-${status.key}`}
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
                aria-label={t('tickets.status_drag', { name: view.name })}
            >
                <GripVertical className="size-4" aria-hidden="true" />
            </button>
            <span className="flex min-w-0 flex-1 flex-wrap items-center gap-x-3 gap-y-1">
                <StatusPill view={view} />
                <span className="text-[var(--muted)]">
                    {t(`tickets.category.${status.category}`)} ·{' '}
                    {t('tickets.status_count', {
                        count: formatNumber(status.count ?? 0, locale),
                    })}
                </span>
            </span>
            <span className="flex flex-none gap-1">
                <Button
                    variant="ghost"
                    size="icon-sm"
                    aria-label={t('tickets.status_edit', { name: view.name })}
                    data-tip={t('tickets.status_edit', { name: view.name })}
                    onClick={onEdit}
                >
                    <Pencil />
                </Button>
                <Button
                    variant="ghost-danger"
                    size="icon-sm"
                    aria-label={t('tickets.status_delete', {
                        name: view.name,
                    })}
                    data-tip={t('tickets.status_delete', { name: view.name })}
                    onClick={onRemove}
                >
                    <Trash2 />
                </Button>
            </span>
        </li>
    );
}

/** Xoá cột: còn ticket thì chọn cột nhận trước */
export function RemoveDialog({
    project,
    status,
    statuses,
    onClose,
}: {
    project: string;
    status: TicketStatusDef;
    statuses: TicketStatusDef[];
    onClose: () => void;
}) {
    const t = useT();
    const locale = useLocale();
    const view = useStatus();
    const count = status.count ?? 0;
    const [moveTo, setMoveTo] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    const name = view(status.key).name;

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogTitle>
                    {t('tickets.status_delete', { name })}
                </DialogTitle>
                <DialogDescription>
                    {count > 0
                        ? t('tickets.status_delete_move', {
                              count: formatNumber(count, locale),
                          })
                        : t('tickets.status_delete_help')}
                </DialogDescription>
                {count > 0 && (
                    <div className="field">
                        <Label htmlFor="st-move">
                            {t('tickets.status_move_to')}
                        </Label>
                        <Combobox
                            id="st-move"
                            value={moveTo}
                            placeholder={t('common.choose')}
                            options={statuses
                                .filter((s) => s.id !== status.id)
                                .map((s) => ({
                                    value: s.key,
                                    label: view(s.key).name,
                                    icon: statusIcon(view(s.key)),
                                }))}
                            onChange={setMoveTo}
                        />
                        <InputError message={errors.move_to} />
                    </div>
                )}
                <InputError message={errors.status} />
                <DialogFooter className="gap-2">
                    <Button variant="neutral" onClick={onClose}>
                        {t('common.cancel')}
                    </Button>
                    <Button
                        variant="destructive"
                        data-test="confirm"
                        disabled={busy || (count > 0 && moveTo === '')}
                        onClick={() =>
                            router.delete(
                                `/projects/${project}/ticket-statuses/${status.id}`,
                                {
                                    data: count > 0 ? { move_to: moveTo } : {},
                                    preserveScroll: true,
                                    onStart: () => {
                                        setBusy(true);
                                        setErrors({});
                                    },
                                    onError: setErrors,
                                    onSuccess: onClose,
                                    onFinish: () => setBusy(false),
                                },
                            )
                        }
                    >
                        <Trash2 />
                        {t('common.delete')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

/** Cột Kanban của dự án: thêm, đổi tên, màu, nhóm, kéo đổi thứ tự, xoá. Người có quyền quản lý module. */
export default function StatusManager({
    project,
    statuses,
}: {
    project: string;
    statuses: TicketStatusDef[];
}) {
    const t = useT();
    const view = useStatus();
    const [editing, setEditing] = useState<TicketStatusDef | null>(null);
    const [removing, setRemoving] = useState<TicketStatusDef | null>(null);
    // thứ tự vừa kéo, hiện ngay trong lúc chờ server
    const [order, setOrder] = useState<number[] | null>(null);
    const items = order
        ? order.flatMap((id) => statuses.find((s) => s.id === id) ?? [])
        : statuses;
    const byId = (id: unknown) => statuses.find((s) => s.id === Number(id));
    const { sensors, accessibility } = useTicketDrag((id) => {
        const s = byId(id);

        return s ? view(s.key).name : '';
    });

    const drop = ({ active, over }: DragEndEvent) => {
        const ids = items.map((s) => s.id);
        const from = ids.indexOf(Number(active.id));
        const to = over ? ids.indexOf(Number(over.id)) : -1;

        if (from < 0 || to < 0 || from === to) {
            return;
        }

        const next = arrayMove(ids, from, to);
        setOrder(next);
        router.put(
            `/projects/${project}/ticket-statuses/order`,
            { ids: next },
            {
                preserveScroll: true,
                onFinish: () => setOrder(null),
            },
        );
    };

    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button variant="ghost" data-test="statuses">
                    <Columns3 />
                    {t('tickets.statuses')}
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[92svh] overflow-y-auto sm:max-w-2xl">
                <DialogTitle>{t('tickets.statuses')}</DialogTitle>
                <DialogDescription>
                    {t('tickets.statuses_help')}
                </DialogDescription>
                <DndContext
                    sensors={sensors}
                    accessibility={accessibility}
                    collisionDetection={closestCenter}
                    modifiers={[vertical]}
                    onDragEnd={drop}
                >
                    <SortableContext
                        items={items.map((s) => s.id)}
                        strategy={verticalListSortingStrategy}
                    >
                        <ul className="colmenu__list" data-test="status-list">
                            {items.map((s) => (
                                <StatusRow
                                    key={s.id}
                                    status={s}
                                    onEdit={() => setEditing(s)}
                                    onRemove={() => setRemoving(s)}
                                />
                            ))}
                        </ul>
                    </SortableContext>
                </DndContext>
                <StatusForm
                    key={editing?.id ?? 'new'}
                    project={project}
                    status={editing}
                    onDone={() => setEditing(null)}
                />
                {removing && (
                    <RemoveDialog
                        project={project}
                        status={removing}
                        statuses={statuses}
                        onClose={() => {
                            setRemoving(null);
                            setEditing(null);
                        }}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}
