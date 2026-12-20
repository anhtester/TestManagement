import { Head, Link, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, History } from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import ProjectLayout from '@/layouts/project-layout';
import { useLocale, useT } from '@/lib/i18n';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';

type LogRow = {
    id: number;
    log: string;
    event: string;
    subject: string;
    subject_id: number | null;
    causer: { name: string; email: string } | null;
    changes: {
        attributes?: Record<string, unknown>;
        old?: Record<string, unknown>;
    } | null;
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

const ALL = '__all';

function formatDateTime(iso: string | null, locale: string) {
    if (!iso) {
        return '—';
    }

    return new Date(iso).toLocaleString(locale === 'en' ? 'en-US' : 'vi-VN', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
    });
}

function Details({ row }: { row: LogRow }) {
    const t = useT();
    const lines: string[] = [];
    const attrs =
        row.changes?.attributes ??
        (row.properties.attributes as Record<string, unknown> | undefined);
    const old =
        row.changes?.old ??
        (row.properties.old as Record<string, unknown> | undefined);

    if (attrs && typeof attrs === 'object' && !Array.isArray(attrs)) {
        for (const [k, v] of Object.entries(attrs)) {
            lines.push(
                `${k}: ${old && k in old ? `${JSON.stringify(old[k])} → ` : ''}${JSON.stringify(v)}`,
            );
        }
    } else if (attrs !== undefined) {
        lines.push(`${JSON.stringify(old ?? null)} → ${JSON.stringify(attrs)}`);
    }

    for (const [k, v] of Object.entries(row.properties)) {
        if (!['attributes', 'old'].includes(k)) {
            lines.push(
                `${k}: ${typeof v === 'string' ? v : JSON.stringify(v)}`,
            );
        }
    }

    if (lines.length === 0) {
        return <span className="text-[var(--muted)]">—</span>;
    }

    return (
        <details>
            <summary className="cursor-pointer text-[var(--accent)]">
                {t('audit.details', { count: lines.length })}
            </summary>
            <ul className="mt-2 grid gap-1 font-mono break-all">
                {lines.map((l, i) => (
                    <li key={i}>{l}</li>
                ))}
                {row.user_agent && (
                    <li className="text-[var(--muted)]">{row.user_agent}</li>
                )}
            </ul>
        </details>
    );
}

export default function AuditIndex({
    project,
    can,
    filters,
    logNames,
    logs,
}: {
    project: ProjectSummary | null;
    can: ProjectAbilities | null;
    filters: { log: string; q: string };
    logNames: string[];
    logs: Paginated<LogRow>;
}) {
    const t = useT();
    const locale = useLocale();
    const [q, setQ] = useState(filters.q);
    const url = project ? `/projects/${project.code}/audit` : '/admin/audit';
    const apply = (next: Partial<typeof filters>) =>
        router.get(
            url,
            { ...filters, ...next },
            { preserveState: true, preserveScroll: true, replace: true },
        );

    const body = (
        <section className="card grid gap-4">
            <p className="muted">{t('audit.help')}</p>
            <div className="filters__search">
                <div className="field min-w-[200px]">
                    <Label htmlFor="audit-log">{t('audit.group')}</Label>
                    <Select
                        value={filters.log || ALL}
                        onValueChange={(v) =>
                            apply({ log: v === ALL ? '' : v })
                        }
                    >
                        <SelectTrigger id="audit-log" className="w-full">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL}>
                                {t('audit.all')}
                            </SelectItem>
                            {logNames.map((n) => (
                                <SelectItem key={n} value={n}>
                                    {t(`audit.log.${n}`)}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
                <div className="field flex-1">
                    <Label htmlFor="audit-q">{t('common.search')}</Label>
                    <Input
                        id="audit-q"
                        type="search"
                        value={q}
                        onChange={(e) => setQ(e.target.value)}
                        onKeyDown={(e) => e.key === 'Enter' && apply({ q })}
                        onBlur={() => q !== filters.q && apply({ q })}
                        placeholder={t('audit.search_placeholder')}
                    />
                </div>
            </div>

            {logs.data.length === 0 ? (
                <div className="empty">
                    <span className="stat__icon tone-slate" aria-hidden="true">
                        <History />
                    </span>
                    <strong className="text-[var(--text)]">
                        {t('audit.empty')}
                    </strong>
                </div>
            ) : (
                <div className="table-wrap">
                    <table className="table" style={{ minWidth: 860 }}>
                        <thead>
                            <tr>
                                <th scope="col">{t('audit.time')}</th>
                                <th scope="col">{t('audit.actor')}</th>
                                <th scope="col">{t('audit.action')}</th>
                                <th scope="col">{t('audit.subject')}</th>
                                <th scope="col">{t('audit.detail')}</th>
                            </tr>
                        </thead>
                        <tbody>
                            {logs.data.map((row) => (
                                <tr key={row.id}>
                                    <td className="whitespace-nowrap">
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
                                        <span className="tag">
                                            {t(`audit.log.${row.log}`)}
                                        </span>{' '}
                                        <span className="font-semibold">
                                            {t(`audit.event.${row.event}`)}
                                        </span>
                                    </td>
                                    <td>
                                        {row.subject
                                            ? `${row.subject} #${row.subject_id}`
                                            : '—'}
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
