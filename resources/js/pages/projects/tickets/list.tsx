import { Head, Link, router } from '@inertiajs/react';
import {
    CircleDot,
    Eye,
    EyeOff,
    Flag,
    SignalHigh,
    Tags,
    Trash2,
    UserRound,
} from 'lucide-react';
import { useState } from 'react';
import { LevelDot, levelIcon } from '@/components/asset-pills';
import BulkActions from '@/components/bulk-actions';
import type { BulkAction } from '@/components/bulk-actions';
import BulkBar from '@/components/bulk-bar';
import ColumnMenu from '@/components/column-menu';
import DataTable from '@/components/data-table';
import Pager from '@/components/pager';
import type { Paginated } from '@/components/pager';
import CardMenu, { RenameField } from '@/components/tickets/card-menu';
import {
    DueDate,
    LabelPill,
    PersonLabel,
    TicketStatusPill,
    TypePill,
    useStatus,
    statusIcon,
} from '@/components/tickets/pills';
import QuickCreate from '@/components/tickets/quick-create';
import { BugMeta, ticketUrl } from '@/components/tickets/ticket-card';
import TicketToolbar from '@/components/tickets/toolbar';
import { Checkbox } from '@/components/ui/checkbox';
import { useColumns } from '@/hooks/use-columns';
import ProjectLayout from '@/layouts/project-layout';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import { personOption } from '@/lib/people';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';
import { PRIORITIES } from '@/types/ticket';
import type { Card, TicketContext, TicketType } from '@/types/ticket';

/**
 * Sửa hàng loạt ticket đã tích (đợt 4): trạng thái, người phụ trách, priority, nhãn, xoá.
 * Máy chủ xét quyền từng ticket theo loại, ticket không đủ quyền thì bỏ qua và báo lại.
 */
function TicketBulk({
    project,
    keys,
    context,
    onDone,
}: {
    project: string;
    keys: number[];
    context: TicketContext;
    onDone: () => void;
}) {
    const t = useT();
    const status = useStatus();
    const count = formatNumber(keys.length, useLocale());
    const label = (a: string) => t(`tickets.bulk.action.${a}`);
    const labels = context.labels.map((l) => ({
        value: String(l.id),
        label: l.name,
    }));
    const actions: BulkAction[] = [
        {
            value: 'status',
            direct: true,
            icon: <CircleDot />,
            label: label('status'),
            input: 'select',
            placeholder: t('audit.field.status'),
            options: context.statuses.map((s) => ({
                value: s.key,
                label: status(s.key).name,
                icon: statusIcon(status(s.key)),
            })),
        },
        {
            value: 'assignee',
            icon: <UserRound />,
            label: label('assignee'),
            input: 'select',
            optional: true,
            placeholder: t('audit.field.assignee_id'),
            options: context.members.map((m) => personOption(m, t)),
        },
        {
            value: 'priority',
            icon: <SignalHigh />,
            label: label('priority'),
            input: 'select',
            optional: true,
            placeholder: t('audit.field.priority'),
            options: PRIORITIES.map((v) => ({
                value: v,
                label: t(`assets.level.${v}`),
                icon: levelIcon(v),
            })),
        },
        ...(context.milestones.length > 0
            ? [
                  {
                      value: 'milestone',
                      icon: <Flag />,
                      label: label('milestone'),
                      input: 'select' as const,
                      optional: true,
                      placeholder: t('audit.field.milestone_id'),
                      options: context.milestones
                          .filter((m) => !m.done)
                          .map((m) => ({
                              value: String(m.id),
                              label: m.name,
                          })),
                  },
              ]
            : []),
        ...(labels.length > 0
            ? [
                  {
                      value: 'add_label',
                      icon: <Tags />,
                      label: label('add_label'),
                      input: 'select' as const,
                      options: labels,
                  },
                  {
                      value: 'remove_label',
                      icon: <Tags />,
                      label: label('remove_label'),
                      input: 'select' as const,
                      options: labels,
                  },
              ]
            : []),
        { value: 'watch', label: label('watch'), icon: <Eye /> },
        { value: 'unwatch', label: label('unwatch'), icon: <EyeOff /> },
        {
            value: 'delete',
            direct: true,
            icon: <Trash2 />,
            label: label('delete'),
            danger: true,
            confirm: t('tickets.bulk.confirm.delete', { count }),
        },
    ];

    return (
        <BulkActions
            url={`/projects/${project}/tickets/bulk`}
            keys={keys}
            actions={actions}
            onDone={onDone}
        />
    );
}

export default function TicketList({
    project,
    can,
    items,
    usesDue,
    ...context
}: TicketContext & {
    project: ProjectSummary;
    can: ProjectAbilities;
    items: Paginated<Card>;
    /** Có ticket nào đặt hạn chưa */
    usesDue: boolean;
}) {
    const t = useT();
    const locale = useLocale();
    // ticket đã tích để sửa hàng loạt; giữ khi sang trang khác, tới khi Bỏ chọn hoặc áp dụng xong
    const [picked, setPicked] = useState<Set<number>>(() => new Set());
    const pick = (numbers: number[], on: boolean) =>
        setPicked((old) => {
            const next = new Set(old);
            numbers.forEach((n) => (on ? next.add(n) : next.delete(n)));

            return next;
        });
    /** Số của ticket đang đổi tên ngay trong bảng */
    const [renaming, setRenaming] = useState<number | null>(null);
    const pageNumbers = items.data.map((card) => card.number);
    const pagePicked = pageNumbers.filter((n) => picked.has(n)).length;

    const quickTypes = context.creatable.filter((type) => type !== 'subtask');

    // điện thoại: chỉ còn cột Ticket, trạng thái nằm cạnh mã
    const side = 'hidden md:table-cell';
    const columns = useColumns<Card>('tickets', [
        {
            id: 'ticket',
            sort: true,
            sortFirst: 'desc',
            label: 'Ticket',
            className: 'w-full',
            cell: (card) => (
                <span className="flex items-start gap-3">
                    {can.participate && (
                        <Checkbox
                            className="mt-1 flex-none"
                            checked={picked.has(card.number)}
                            aria-label={t('tickets.bulk.select', {
                                key: card.key,
                            })}
                            data-test="pick-row"
                            onCheckedChange={(on) =>
                                pick([card.number], on === true)
                            }
                        />
                    )}
                    {renaming === card.number ? (
                        <RenameField
                            project={project.code}
                            card={card}
                            onDone={() => setRenaming(null)}
                        />
                    ) : (
                        <Link
                            href={ticketUrl(project.code, card.number)}
                            className="grid min-w-0 flex-1 gap-1 text-[var(--text)] no-underline"
                        >
                            <span className="flex flex-wrap items-center gap-2">
                                <TypePill type={card.type} />
                                <span className="code-chip">{card.key}</span>
                                <BugMeta card={card} />
                                {card.labels.map((l) => (
                                    <LabelPill
                                        key={l.id}
                                        name={l.name}
                                        color={l.color}
                                    />
                                ))}
                                <span className="md:hidden">
                                    <TicketStatusPill status={card.status} />
                                </span>
                            </span>
                            <span className="break-words">{card.title}</span>
                            {card.parent && (
                                <span className="text-[var(--muted)]">
                                    {card.parent.key} · {card.parent.title}
                                </span>
                            )}
                        </Link>
                    )}
                    <CardMenu
                        project={project.code}
                        card={card}
                        onRename={() => setRenaming(card.number)}
                    />
                </span>
            ),
        },
        {
            id: 'status',
            sort: true,
            label: t('audit.field.status'),
            className: side,
            cell: (card) => <TicketStatusPill status={card.status} />,
        },
        {
            id: 'assignee',
            sort: true,
            label: t('audit.field.assignee_id'),
            className: `${side} min-w-[180px]`,
            cell: (card) => <PersonLabel person={card.assignee} />,
        },
        {
            id: 'priority',
            sort: true,
            sortFirst: 'desc',
            label: t('audit.field.priority'),
            className: side,
            cell: (card) => <LevelDot level={card.priority} />,
        },
        {
            id: 'due',
            empty: !usesDue,
            sort: true,
            label: t('audit.field.due_date'),
            className: `${side} whitespace-nowrap`,
            cell: (card) =>
                card.due_date ? (
                    <DueDate card={card} />
                ) : (
                    <span className="text-[var(--muted)]">-</span>
                ),
        },
    ]);

    return (
        <>
            <Head title={`${t('tickets.list')} · ${project.code}`} />
            <ProjectLayout project={project} can={can}>
                <TicketToolbar
                    project={project.code}
                    can={can}
                    context={context}
                    showStatus
                    end={<ColumnMenu columns={columns} />}
                />
                <section className="card grid gap-4">
                    <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
                        {can.participate && items.data.length > 0 && (
                            <label className="check" data-tour="ticket-pick">
                                <Checkbox
                                    checked={
                                        pagePicked === 0
                                            ? false
                                            : pagePicked === pageNumbers.length
                                              ? true
                                              : 'indeterminate'
                                    }
                                    data-test="pick-page"
                                    onCheckedChange={() =>
                                        pick(
                                            pageNumbers,
                                            pagePicked !== pageNumbers.length,
                                        )
                                    }
                                />
                                {t('assets.bulk.select_page')}
                            </label>
                        )}
                        <p
                            className="muted"
                            aria-live="polite"
                            data-test="summary"
                        >
                            {t('tickets.total', {
                                count: formatNumber(items.total, locale),
                            })}
                        </p>
                    </div>
                    {items.data.length === 0 ? (
                        <div className="empty">{t('assets.no_match')}</div>
                    ) : (
                        <DataTable
                            columns={columns}
                            rows={items.data}
                            minWidth={960}
                            compact
                            rowProps={(card) => ({
                                className: 'cursor-pointer',
                                'data-checked':
                                    picked.has(card.number) || undefined,
                                onClick: (e) => {
                                    // link tự xử lý, kể cả mở tab mới
                                    if (
                                        !(e.target as HTMLElement).closest(
                                            'a, button, label',
                                        )
                                    ) {
                                        router.visit(
                                            ticketUrl(
                                                project.code,
                                                card.number,
                                            ),
                                        );
                                    }
                                },
                            })}
                        />
                    )}
                    <BulkBar<number>
                        label={t('tickets.bulk.selected', {
                            count: formatNumber(picked.size, locale),
                        })}
                        count={picked.size}
                        total={items.total}
                        onSelectAll={(numbers) => pick(numbers, true)}
                        onClear={() => setPicked(new Set())}
                    >
                        <TicketBulk
                            project={project.code}
                            keys={[...picked]}
                            context={context}
                            onDone={() => setPicked(new Set())}
                        />
                    </BulkBar>
                    {quickTypes.length > 0 && (
                        <QuickCreate
                            // đổi bộ lọc loại thì chọn sẵn loại đó
                            key={context.filters.type}
                            project={project.code}
                            id="quick-list"
                            types={quickTypes}
                            type={context.filters.type as TicketType}
                        />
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
