import { Head, Link, router } from '@inertiajs/react';
import {
    ChevronLeft,
    ChevronRight,
    Download,
    FilterX,
    History,
} from 'lucide-react';
import { useState } from 'react';
import AuditEvent, { isDangerous } from '@/components/audit-event';
import AuditLines from '@/components/audit-lines';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import { DatePicker } from '@/components/ui/date-picker';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import ProjectLayout from '@/layouts/project-layout';
import { changeLines, formatDateTime, propertyLines } from '@/lib/audit';
import type { AuditChanges } from '@/lib/audit';
import { useLocale, useT } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';

type LogRow = {
    id: number;
    log: string;
    event: string;
    subject_type: string | null;
    subject: string | null;
    causer: { name: string; email: string } | null;
    changes: AuditChanges;
    properties: Record<string, unknown>;
    user_agent: string | null;
    created_at: string | null;
};

type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    from: number | null;
    to: number | null;
    prev_page_url: string | null;
    next_page_url: string | null;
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

/** Thay đổi chính hiện ngay; phần còn lại, IP và trình duyệt nằm trong "Xem thêm" */
const INLINE_LINES = 3;

function Details({ row }: { row: LogRow }) {
    const t = useT();
    const locale = useLocale();
    const { ip, ...properties } = row.properties;
    const main = [
        ...changeLines(row.changes, t, locale),
        ...propertyLines(properties, t, locale),
    ];
    const more = [
        ...main.slice(INLINE_LINES),
        ...propertyLines(
            {
                ...(ip ? { ip } : {}),
                ...(row.user_agent ? { user_agent: row.user_agent } : {}),
            },
            t,
            locale,
        ),
    ];

    if (main.length + more.length === 0) {
        return <span className="text-[var(--muted)]">—</span>;
    }

    return (
        <div className="grid gap-1">
            <AuditLines lines={main.slice(0, INLINE_LINES)} />
            {more.length > 0 && (
                <details>
                    <summary className="cursor-pointer text-[var(--accent)]">
                        {t('audit.more', { count: more.length })}
                    </summary>
                    <div className="mt-1">
                        <AuditLines lines={more} />
                    </div>
                </details>
            )}
        </div>
    );
}

/** Ô chọn có dòng "Tất cả" */
function FilterSelect({
    id,
    label,
    value,
    options,
    onChange,
    searchable,
}: {
    id: string;
    label: string;
    value: string;
    options: { value: string; label: string }[];
    onChange: (value: string) => void;
    searchable?: boolean;
}) {
    const t = useT();

    return (
        <div className="field">
            <Label htmlFor={id}>{label}</Label>
            <Combobox
                id={id}
                searchable={searchable}
                value={value}
                onChange={onChange}
                options={[{ value: '', label: t('audit.all') }, ...options]}
            />
        </div>
    );
}

export default function AuditIndex({
    project,
    can,
    filters,
    events,
    causers,
    logs,
}: {
    project: ProjectSummary | null;
    can: ProjectAbilities | null;
    filters: Filters;
    events: Record<string, string[]>;
    causers: Causer[];
    logs: Paginated<LogRow>;
}) {
    const t = useT();
    const locale = useLocale();
    const [q, setQ] = useState(filters.q);
    const url = project ? `/projects/${project.code}/audit` : '/admin/audit';
    const apply = (next: Partial<Filters>) =>
        router.get(url, toQuery({ ...filters, q, ...next }), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });

    const filtered = Object.values(filters).some((v) => v !== '');
    // chọn nhóm thì chỉ còn thao tác của nhóm đó
    const eventOptions = filters.log
        ? (events[filters.log] ?? [])
        : [...new Set(Object.values(events).flat())];

    const body = (
        <section className="card grid gap-4">
            <p className="muted">{t('audit.help')}</p>
            <div className="flex flex-wrap items-end gap-3">
                <div className="field min-w-0 flex-1 basis-[280px]">
                    <Label htmlFor="audit-q">{t('common.search')}</Label>
                    <Input
                        id="audit-q"
                        type="search"
                        value={q}
                        maxLength={100}
                        onChange={(e) => setQ(e.target.value)}
                        onKeyDown={(e) => e.key === 'Enter' && apply({ q })}
                        onBlur={() => q !== filters.q && apply({ q })}
                        placeholder={t('audit.search_placeholder')}
                    />
                </div>
                <div className="form-actions ml-auto">
                    {filtered && (
                        <Button
                            variant="ghost"
                            onClick={() => {
                                setQ('');
                                apply(NO_FILTERS);
                            }}
                        >
                            <FilterX />
                            {t('audit.clear')}
                        </Button>
                    )}
                    <Button variant="slate" asChild>
                        {/* tải file: đi thẳng tới server, không qua Inertia */}
                        <a
                            href={`${url}/export?${new URLSearchParams(toQuery(filters))}`}
                            data-test="audit-export"
                        >
                            <Download />
                            {t('audit.export')}
                        </a>
                    </Button>
                </div>
            </div>
            <div className="filters__grid items-start">
                <FilterSelect
                    id="audit-causer"
                    searchable
                    label={t('audit.actor')}
                    value={filters.causer}
                    options={[
                        { value: 'system', label: t('audit.system') },
                        ...causers.map((c) => ({
                            value: String(c.id),
                            label: `${c.name} (${c.email})`,
                        })),
                    ]}
                    onChange={(causer) => apply({ causer })}
                />
                <FilterSelect
                    id="audit-log"
                    label={t('audit.group')}
                    value={filters.log}
                    options={Object.keys(events).map((n) => ({
                        value: n,
                        label: t(`audit.log.${n}`),
                    }))}
                    onChange={(log) =>
                        apply({
                            log,
                            event:
                                log && !events[log]?.includes(filters.event)
                                    ? ''
                                    : filters.event,
                        })
                    }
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
                <div className="table-wrap">
                    <table className="table" style={{ minWidth: 1080 }}>
                        <thead>
                            <tr>
                                <th scope="col">{t('audit.time')}</th>
                                <th scope="col" className="w-[19%]">
                                    {t('audit.actor')}
                                </th>
                                <th scope="col" className="w-[19%]">
                                    {t('audit.action')}
                                </th>
                                <th scope="col" className="w-[15%]">
                                    {t('audit.subject')}
                                </th>
                                <th scope="col">{t('audit.detail')}</th>
                            </tr>
                        </thead>
                        <tbody>
                            {logs.data.map((row) => (
                                <tr key={row.id}>
                                    <td
                                        className={cn(
                                            'whitespace-nowrap',
                                            isDangerous(row) &&
                                                'shadow-[inset_3px_0_0_var(--fail)]',
                                        )}
                                    >
                                        {formatDateTime(row.created_at, locale)}
                                    </td>
                                    <td>
                                        {row.causer ? (
                                            <>
                                                <span className="font-semibold">
                                                    {row.causer.name}
                                                </span>
                                                <span className="block break-all text-[var(--muted)]">
                                                    {row.causer.email}
                                                </span>
                                            </>
                                        ) : (
                                            <span className="text-[var(--muted)]">
                                                {t('audit.system')}
                                            </span>
                                        )}
                                    </td>
                                    <td>
                                        <AuditEvent {...row} />
                                        <span className="mt-1 block text-[var(--muted)]">
                                            {t(`audit.log.${row.log}`)}
                                        </span>
                                    </td>
                                    <td>
                                        {row.subject_type && row.subject ? (
                                            <>
                                                <span className="font-semibold break-words">
                                                    {row.subject}
                                                </span>
                                                <span className="block text-[var(--muted)]">
                                                    {t(
                                                        `audit.type.${row.subject_type}`,
                                                    )}
                                                </span>
                                            </>
                                        ) : (
                                            '—'
                                        )}
                                    </td>
                                    <td>
                                        <Details row={row} />
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}

            {logs.last_page > 1 && (
                <div className="pager">
                    <span className="pager__info">
                        {t('audit.pager', {
                            from: logs.from ?? 0,
                            to: logs.to ?? 0,
                            total: logs.total,
                        })}
                    </span>
                    <div className="pager__pages">
                        <Link
                            className="pager__page"
                            href={logs.prev_page_url ?? '#'}
                            aria-disabled={!logs.prev_page_url}
                            aria-label={t('common.prev')}
                            preserveScroll
                        >
                            <ChevronLeft className="size-4" />
                        </Link>
                        <span className="pager__page" aria-current="page">
                            {logs.current_page}
                        </span>
                        <Link
                            className="pager__page"
                            href={logs.next_page_url ?? '#'}
                            aria-disabled={!logs.next_page_url}
                            aria-label={t('common.next')}
                            preserveScroll
                        >
                            <ChevronRight className="size-4" />
                        </Link>
                    </div>
                </div>
            )}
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
