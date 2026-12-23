import { closestCenter, DndContext } from '@dnd-kit/core';
import type { DragEndEvent } from '@dnd-kit/core';
import {
    arrayMove,
    SortableContext,
    verticalListSortingStrategy,
} from '@dnd-kit/sortable';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import SecretWarning from '@/components/tickets/secret-warning';
import {
    LabelPill,
    PersonLabel,
    TicketStatusPill,
    TypeIcon,
    TypePill,
} from '@/components/tickets/pills';
import {
    CardMeta,
    DragHandle,
    ticketUrl,
    useDragItem,
} from '@/components/tickets/ticket-card';
import TicketToolbar from '@/components/tickets/toolbar';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import { Input } from '@/components/ui/input';
import { useTicketDrag } from '@/hooks/use-ticket-drag';
import ProjectLayout from '@/layouts/project-layout';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';
import type { Card, EpicRef, TicketContext, TicketType } from '@/types/ticket';

function Row({ project, card }: { project: string; card: Card }) {
    const t = useT();
    const { node, handle } = useDragItem(card);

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
                <span className="font-mono text-[var(--muted)]">
                    {card.key}
                </span>
                <Link
                    href={ticketUrl(project, card.number)}
                    className="kcard__title min-w-0 flex-1 basis-[240px]"
                    draggable={false}
                >
                    {card.title}
                </Link>
                {card.labels.map((l) => (
                    <LabelPill key={l.id} name={l.name} color={l.color} />
                ))}
                <CardMeta card={card} />
                <TicketStatusPill status={card.status} />
                <PersonLabel person={card.assignee} />
            </span>
        </li>
    );
}

/** Tạo nhanh một dòng: gõ tiêu đề, Enter. Ở lại ô để gõ tiếp ticket sau. */
function QuickCreate({
    project,
    epic,
    types,
}: {
    project: string;
    epic: EpicRef | null;
    types: TicketType[];
}) {
    const t = useT();
    const form = useForm<{ type: TicketType; title: string }>({
        type: types.includes('task') ? 'task' : types[0],
        title: '',
    });
    const errors = form.errors as Record<string, string | undefined>;
    const id = `quick-${epic?.number ?? 'none'}`;

    const create = (accept = false) => {
        form.transform((data) => ({
            ...data,
            parent_id: epic?.id ?? null,
            stay: true,
            ...(accept ? { accept_secret: true } : {}),
        }));
        form.post(`/projects/${project}/tickets`, {
            preserveScroll: true,
            onSuccess: () => form.reset('title'),
        });
    };

    return (
        <form
            noValidate
            className="grid gap-2 p-3"
            onSubmit={(e) => {
                e.preventDefault();
                create();
            }}
        >
            <div className="flex flex-wrap gap-2">
                <div className="w-full sm:w-44">
                    <label htmlFor={`${id}-type`} className="sr-only">
                        {t('audit.field.type')}
                    </label>
                    <Combobox
                        id={`${id}-type`}
                        value={form.data.type}
                        options={types.map((value) => ({
                            value,
                            label: t(`tickets.type.${value}`),
                        }))}
                        onChange={(type) =>
                            form.setData('type', type as TicketType)
                        }
                    />
                </div>
                <Input
                    className="flex-1 basis-[200px]"
                    aria-label={t('tickets.quick_title')}
                    placeholder={t('tickets.quick_title')}
                    maxLength={500}
                    required
                    value={form.data.title}
                    aria-invalid={errors.title ? true : undefined}
                    data-test={id}
                    onChange={(e) => form.setData('title', e.target.value)}
                />
                <Button variant="soft" disabled={form.processing}>
                    <Plus />
                    {t('tickets.add')}
                </Button>
            </div>
            <InputError message={errors.title} />
            <SecretWarning
                message={errors.secret}
                disabled={form.processing}
                onAccept={() => create(true)}
            />
        </form>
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
                    status: rows[from].status,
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
                                        />
                                    ))}
                                </ul>
                            </SortableContext>
                        </DndContext>
                        {types.length > 0 && (
                            <QuickCreate
                                project={project.code}
                                epic={epic}
                                types={types}
                            />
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
