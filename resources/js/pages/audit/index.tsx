import DateTime from '@/components/date-time';
import { Head, Link, router } from '@inertiajs/react';
import {
    ChevronDown,
    History,
    Monitor,
    Smartphone,
    Tablet,
    Terminal,
} from 'lucide-react';
import AuditEvent, {
    AuditGroup,
    eventName,
    isDangerous,
} from '@/components/audit-event';
import AuditClear from '@/components/audit-clear';
import type { Clearable } from '@/components/audit-clear';
import AuditLines from '@/components/audit-lines';
import ColumnMenu from '@/components/column-menu';
import DataTable from '@/components/data-table';
import DownloadButton from '@/components/download-button';
import FilterBar from '@/components/filter-bar';
import FilterSelect from '@/components/filter-select';
import Heading from '@/components/heading';
import Pager from '@/components/pager';
import type { Paginated } from '@/components/pager';
import { DatePicker } from '@/components/ui/date-picker';
import { Label } from '@/components/ui/label';
import { useColumns } from '@/hooks/use-columns';
import ProjectLayout from '@/layouts/project-layout';
import { changeLines, propertyLines } from '@/lib/audit';
import type { AuditChanges } from '@/lib/audit';
import { daysFromToday } from '@/lib/iso-date';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import { personOption } from '@/lib/people';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';
import { useSearchBox } from '@/hooks/use-search-box';
import { useSort } from '@/hooks/use-sort';

type LogRow = {
    id: number;
    log: string;
    event: string;
    subject_type: string | null;
    subject: string | null;
    /** trang của mục đó; null khi đã xoá hoặc không có trang riêng */
    url: string | null;
    causer: {
        name: string;
        email: string;
        is_admin: boolean;
        roles: string[];
    } | null;
    changes: AuditChanges;
    properties: Record<string, unknown>;
    /** "PATCH /projects/CRM"; dòng ghi trước 21-12-2026 không có */
    request: string | null;
    ip: string | null;
    device: {
        type: 'desktop' | 'mobile' | 'tablet' | 'tool';
        system: string | null;
        browser: string | null;
    } | null;
    user_agent: string | null;
    created_at: string | null;
};

type Filters = {
    log: string;
    event: string;
    causer: string;
    from: string;
    to: string;
    q: string;
};

type Causer = { id: number; name: string; email: string };

const NO_FILTERS: Filters = {
    log: '',
    event: '',
    causer: '',
    from: '',
    to: '',
    q: '',
};

/** Bỏ ô trống cho gọn địa chỉ; ngày tính theo múi giờ của máy người xem */
function toQuery(filters: Filters): Record<string, string> {
    const query = Object.fromEntries(
        Object.entries(filters).filter(([, v]) => v !== ''),
    );

    return { ...query, tz: Intl.DateTimeFormat().resolvedOptions().timeZone };
}

/** Thay đổi chính hiện ngay; phần còn lại và User-Agent đầy đủ nằm trong "Chi tiết" */
const INLINE_LINES = 3;

/** Thao tác đi thẳng với tên đối tượng: "Xoá ticket «CRM-12»" */
const PLAIN = [
    'created',
    'updated',
    'deleted',
    'restored',
    'purged',
    'exported',
    'label_created',
    'label_updated',
    'label_deleted',
    'status_created',
    'status_updated',
    'status_deleted',
    'type_created',
    'type_updated',
    'type_deleted',
];

/** "Ticket" → "ticket"; "AMB, RISK" giữ nguyên */
const lowerFirst = (text: string) =>
    /^\p{Lu}\p{Ll}/u.test(text)
        ? text.charAt(0).toLowerCase() + text.slice(1)
        : text;

/** Một câu nói việc gì đã xảy ra với đối tượng nào */
function Sentence({ row }: { row: LogRow }) {
    const t = useT();
    const event = t(
        `audit.event.${eventName(row.event, row.log, row.changes)}`,
    );

    if (row.log === 'auth') {
        const email = row.properties.email ?? row.causer?.email ?? row.subject;

        return (
            <span>
                {event}
                {typeof email === 'string' && ` (${email})`}
            </span>
        );
    }

    // bản sao lưu không phải một bản ghi trong hệ thống: chỉ có tên file
    const { file } = row.properties;

    if (!row.subject_type || !row.subject) {
        return (
            <span>
                {event}
                {typeof file === 'string' && (
                    <strong className="font-semibold"> «{file}»</strong>
                )}
            </span>
        );
    }

    return (
        <span>
            {event}
            {PLAIN.includes(row.event) ? ' ' : ': '}
            {lowerFirst(t(`audit.type.${row.subject_type}`))}{' '}
            <strong className="font-semibold">
                «
                {row.url ? (
                    <Link className="text-link" href={row.url}>
                        {row.subject}
                    </Link>
                ) : (
                    row.subject
                )}
                »
            </strong>
        </span>
    );
}

function Description({ row }: { row: LogRow }) {
    const t = useT();
    const locale = useLocale();
    const { email, via, ...rest } = row.properties;

    if (row.log === 'backup') {
        delete rest.file; // đã nằm trong câu mô tả
    }

    const main = [
        ...changeLines(row.changes, t, locale, row.log),
        ...propertyLines(
            row.log === 'auth' || email === undefined
                ? rest
                : { ...rest, email },
            t,
            locale,
        ),
    ];
    const more = [
        ...main.slice(INLINE_LINES),
        ...propertyLines(
            {
                ...(via ? { via } : {}),
                ...(row.user_agent ? { user_agent: row.user_agent } : {}),
            },
            t,
            locale,
        ),
    ];

    return (
        <div className="grid gap-1 [overflow-wrap:anywhere]">
            <Sentence row={row} />
            {row.request && (
                <span className="text-[var(--muted)]">{row.request}</span>
            )}
            <AuditLines lines={main.slice(0, INLINE_LINES)} />
            {more.length > 0 && (
                <details className="more">
                    <summary>
                        {t('audit.detail')}
                        <ChevronDown aria-hidden="true" />
                    </summary>
                    <AuditLines lines={more} />
                </details>
            )}
        </div>
    );
}

function Actor({ causer }: { causer: LogRow['causer'] }) {
    const t = useT();

    if (!causer) {
        return <span className="text-[var(--muted)]">{t('audit.system')}</span>;
    }

    const roles = [
        ...(causer.is_admin ? [t('roles.admin')] : []),
        ...causer.roles,
    ];

    return (
        <span className="grid gap-0.5">
            <span className="font-semibold">{causer.name}</span>
            <span className="whitespace-nowrap text-[var(--muted)]">
                {causer.email}
            </span>
            {roles.length > 0 && (
                <span className="text-[var(--muted)]">{roles.join(', ')}</span>
            )}
        </span>
    );
}

/** Địa chỉ của máy này hoặc mạng trong nhà */
const LOCAL_IP =
    /^(127\.|10\.|192\.168\.|172\.(1[6-9]|2\d|3[01])\.|::1$|f[cd])/i;

const DEVICE_ICON = {
    desktop: Monitor,
    mobile: Smartphone,
    tablet: Tablet,
    tool: Terminal,
};

function Device({ device }: { device: LogRow['device'] }) {
    const t = useT();

    if (!device) {
        return <span className="text-[var(--muted)]">-</span>;
    }

    const Icon = DEVICE_ICON[device.type];

    return (
        <span className="whitespace-nowrap">
            <span className="pill pill-no-dot">
                <Icon className="size-4 shrink-0" aria-hidden="true" />
                {t(`audit.device.${device.type}`)}
            </span>
            {device.system && (
                <span className="mt-1 block text-[var(--muted)]">
                    {device.system}
                </span>
            )}
            {device.browser && (
                <span className="block text-[var(--muted)]">
                    {device.browser}
                </span>
            )}
        </span>
    );
}

export default function AuditIndex({
    project,
    can,
    filters,
    events,
    causers,
    counts,
    logs,
    clearable,
}: {
    project: ProjectSummary | null;
    can: ProjectAbilities | null;
    filters: Filters;
    events: Record<string, string[]>;
    causers: Causer[];
    /** Số dòng của từng phân hệ theo các bộ lọc còn lại */
    counts: Record<string, number>;
    logs: Paginated<LogRow>;
    clearable?: Clearable;
}) {
    const t = useT();
    const locale = useLocale();
    const url = project ? `/projects/${project.code}/audit` : '/admin/audit';
    const sort = useSort();
    const visit = (next: Partial<Filters>) =>
        router.get(
            url,
            { ...toQuery({ ...filters, ...next }), ...sort.params },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    const search = useSearchBox(filters.q, (q) => visit({ q }));
    const q = search.q;
    const apply = (next: Partial<Filters>) => {
        search.send(next.q ?? q);
        visit({ q, ...next });
    };

    const filtered = Object.values(filters).some((v) => v !== '');
    // chọn nhóm thì chỉ còn thao tác của nhóm đó
    const eventOptions = filters.log
        ? (events[filters.log] ?? [])
        : [...new Set(Object.values(events).flat())];

    const total = Object.values(counts).reduce((sum, n) => sum + n, 0);
    // nhóm nhiều dòng đứng trước; nhóm đang chọn luôn còn, kể cả khi không có dòng nào
    const groups = Object.keys(events)
        .filter((log) => (counts[log] ?? 0) > 0 || filters.log === log)
        .sort((a, b) => (counts[b] ?? 0) - (counts[a] ?? 0));
    // ô chọn liệt kê đủ phân hệ, kể cả phân hệ chưa có dòng nào; dãy nút bên dưới chỉ có phân hệ có dữ liệu
    const logOptions = Object.keys(events)
        .map((log) => ({ value: log, label: t(`audit.log.${log}`) }))
        .sort((a, b) => a.label.localeCompare(b.label, locale));
    const pickGroup = (log: string) =>
        apply({
            log,
            event:
                log && !events[log]?.includes(filters.event)
                    ? ''
                    : filters.event,
        });

    const columns = useColumns<LogRow>('audit', [
        {
            id: 'time',
            sort: true,
            sortFirst: 'desc',
            label: t('audit.time'),
            className: 'whitespace-nowrap',
            cellClass: (row) =>
                isDangerous(row)
                    ? 'shadow-[inset_3px_0_0_var(--fail)]'
                    : undefined,
            cell: (row) => <DateTime iso={row.created_at} />,
        },
        {
            id: 'actor',
            sort: true,
            label: t('audit.actor'),
            className: 'min-w-44',
            cell: (row) => <Actor causer={row.causer} />,
        },
        {
            id: 'group',
            sort: true,
            label: t('audit.group'),
            className: 'whitespace-nowrap',
            cell: (row) => <AuditGroup log={row.log} />,
        },
        {
            id: 'action',
            sort: true,
            label: t('audit.action'),
            className: 'whitespace-nowrap',
            cell: (row) => <AuditEvent {...row} />,
        },
        {
            id: 'description',
            label: t('audit.description'),
            headClass: 'w-full min-w-[260px]',
            cell: (row) => <Description row={row} />,
        },
        {
            id: 'ip',
            label: t('audit.ip'),
            cell: (row) =>
                row.ip ? (
                    <span className="flex flex-col gap-0.5">
                        <span className="font-semibold whitespace-nowrap">
                            {row.ip}
                        </span>
                        {LOCAL_IP.test(row.ip) && (
                            <span className="whitespace-nowrap text-[var(--muted)]">
                                {t('audit.ip_local')}
                            </span>
                        )}
                    </span>
                ) : (
                    <span className="text-[var(--muted)]">-</span>
                ),
        },
        {
            id: 'device',
            label: t('audit.device'),
            cell: (row) => <Device device={row.device} />,
        },
    ]);

    const body = (
        <section className="card grid gap-4">
            <p className="muted">{t('audit.help')}</p>
            <FilterBar
                id="audit"
                search={{
                    id: 'audit-q',
                    value: q,
                    placeholder: t('audit.search_placeholder'),
                    onChange: search.type,
                    onSubmit: () => apply({ q }),
                }}
                active={
                    [
                        filters.causer,
                        filters.log,
                        filters.event,
                        filters.from,
                        filters.to,
                    ].filter(Boolean).length
                }
                onClear={
                    filtered
                        ? () => {
                              apply(NO_FILTERS);
                          }
                        : undefined
                }
                end={
                    <>
                        <ColumnMenu columns={columns} />
                        {!project && (
                            <AuditClear
                                clearable={clearable}
                                query={{ ...toQuery(filters), ...sort.params }}
                                filtered={filtered}
                            />
                        )}
                        <DownloadButton
                            href={`${url}/export?${new URLSearchParams(toQuery({ ...filters, q }))}`}
                            data-test="audit-export"
                        >
                            {t('audit.export')}
                        </DownloadButton>
                    </>
                }
            >
                <FilterSelect
                    id="audit-causer"
                    searchable
                    label={t('audit.actor')}
                    value={filters.causer}
                    options={[
                        { value: 'system', label: t('audit.system') },
                        ...causers.map((c) => personOption(c, t)),
                    ]}
                    onChange={(causer) => apply({ causer })}
                />
                <FilterSelect
                    id="audit-log"
                    label={t('audit.group')}
                    value={filters.log}
                    options={logOptions}
                    onChange={pickGroup}
                />
                <FilterSelect
                    id="audit-event"
                    label={t('audit.action')}
                    value={filters.event}
                    options={eventOptions.map((n) => ({
                        value: n,
                        label: t(`audit.event.${n}`),
                    }))}
                    onChange={(event) => apply({ event })}
                />
                <div className="field">
                    <Label htmlFor="audit-from">{t('audit.from')}</Label>
                    <DatePicker
                        id="audit-from"
                        max={daysFromToday(0)}
                        value={filters.from}
                        onChange={(from) =>
                            // khoảng ngày ngược thì kéo đầu kia theo
                            apply({
                                from,
                                ...(from && filters.to && from > filters.to
                                    ? { to: from }
                                    : {}),
                            })
                        }
                    />
                </div>
                <div className="field">
                    <Label htmlFor="audit-to">{t('audit.to')}</Label>
                    <DatePicker
                        id="audit-to"
                        max={daysFromToday(0)}
                        value={filters.to}
                        onChange={(to) =>
                            apply({
                                to,
                                ...(to && filters.from && to < filters.from
                                    ? { from: to }
                                    : {}),
                            })
                        }
                    />
                </div>
            </FilterBar>

            <div
                className="seg seg-accent justify-self-start"
                role="group"
                aria-label={t('audit.group')}
            >
                {['', ...groups].map((log) => (
                    <button
                        key={log}
                        type="button"
                        aria-pressed={filters.log === log}
                        data-test={`log-${log || 'all'}`}
                        onClick={() => pickGroup(log)}
                    >
                        {log ? t(`audit.log.${log}`) : t('audit.all')}
                        <span className="seg__count">
                            {formatNumber(
                                log ? (counts[log] ?? 0) : total,
                                locale,
                            )}
                        </span>
                    </button>
                ))}
            </div>

            {logs.data.length === 0 ? (
                <div className="empty">
                    <span className="stat__icon tone-slate" aria-hidden="true">
                        <History />
                    </span>
                    <strong className="text-[var(--text)]">
                        {t(filtered ? 'audit.no_match' : 'audit.empty')}
                    </strong>
                </div>
            ) : (
                <DataTable columns={columns} rows={logs.data} minWidth={1140} />
            )}

            <Pager page={logs} />
        </section>
    );

    return (
        <>
            <Head title={t('nav.audit')} />
            {project && can ? (
                <ProjectLayout project={project} can={can}>
                    {body}
                </ProjectLayout>
            ) : (
                <div className="p-4 md:p-6">
                    <Heading
                        title={t('nav.audit')}
                        description={t('audit.description_system')}
                    />
                    {body}
                </div>
            )}
        </>
    );
}

AuditIndex.layout = {
    breadcrumbs: [{ title: 'nav.audit', href: '/admin/audit' }],
};
