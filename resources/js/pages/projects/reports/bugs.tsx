import { Head, Link, router } from '@inertiajs/react';
import { Bug, CircleCheck, CircleDot } from 'lucide-react';
import { SeverityDot } from '@/components/runs/pills';
import { Stat } from '@/components/runs/progress';
import SubTabs from '@/components/sub-tabs';
import { Checkbox } from '@/components/ui/checkbox';
import ProjectLayout from '@/layouts/project-layout';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import { reportPages } from '@/lib/project-tabs';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';
import type { Severity } from '@/types/run';

const BY = [
    'module',
    'severity',
    'status',
    'assignee',
    'test_case',
    'requirement',
] as const;
type By = (typeof BY)[number];
const SEVERITIES: Severity[] = ['critical', 'major', 'minor', 'trivial'];

type Group = {
    key: string;
    label: string | null;
    /** bộ lọc của trang Danh sách ticket; null: trang đó không lọc được theo nhóm này */
    link: Record<string, string> | null;
    total: number;
    open: number;
    closed: number;
    severity: Record<Severity, number>;
    bugs: {
        number: number;
        key: string;
        title: string;
        open: boolean;
        severity: Severity | null;
    }[];
};

/** Mức độ của các bug đang mở trong một nhóm: "2 Critical · 1 Major" */
function Severities({ counts }: { counts: Record<Severity, number> }) {
    const t = useT();
    const parts = SEVERITIES.filter((s) => counts[s] > 0);

    return parts.length === 0 ? (
        <span className="text-[var(--muted)]">—</span>
    ) : (
        <span className="flex flex-wrap gap-x-3 gap-y-1">
            {parts.map((s) => (
                <span key={s} className="inline-flex items-center gap-1">
                    <strong className="font-semibold tabular-nums">
                        {counts[s]}
                    </strong>
                    <SeverityDot severity={s} />
                </span>
            ))}
            <span className="sr-only">{t('reports.bugs_open')}</span>
        </span>
    );
}

/** Tổng hợp bug (đợt 5, tham khảo TestRail "Defects Summary") */
export default function BugsPage({
    project,
    can,
    by,
    state,
    listed,
    totals,
    groups,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    by: By;
    state: '' | 'all';
    listed: number;
    totals: {
        total: number;
        open: number;
        closed: number;
        severity: Record<Severity, number>;
    };
    groups: Group[];
}) {
    const t = useT();
    const locale = useLocale();
    const n = (v: number) => formatNumber(v, locale);
    const root = `/projects/${project.code}`;
    const go = (next: Record<string, string>) =>
        router.get(
            `${root}/reports/bugs`,
            Object.fromEntries(
                Object.entries({ by, state, ...next }).filter(
                    ([k, v]) => v !== '' && !(k === 'by' && v === 'module'),
                ),
            ),
            { preserveScroll: true, preserveState: true, replace: true },
        );
    const listUrl = (filters: Record<string, string>) =>
        `${root}/tickets/list?${new URLSearchParams({ type: 'bug', ...filters })}`;

    return (
        <>
            <Head title={`${t('reports.bugs')} · ${project.code}`} />
            <ProjectLayout project={project} can={can}>
                <SubTabs
                    pages={reportPages(project.code)}
                    label={t('reports.nav')}
                />
                <div className="stats">
                    <Stat
                        icon={Bug}
                        tone="tone-red"
                        value={n(totals.open)}
                        label={t('reports.bugs_open')}
                    >
                        <Severities counts={totals.severity} />
                    </Stat>
                    <Stat
                        icon={CircleCheck}
                        tone="tone-green"
                        value={n(totals.closed)}
                        label={t('reports.bugs_closed')}
                    >
                        {t('reports.bugs_total', { count: n(totals.total) })}
                    </Stat>
                </div>
                <section className="card grid gap-4">
                    <header className="grid gap-1">
                        <h3>{t('reports.bugs')}</h3>
                        <p className="muted">{t('reports.bugs_help')}</p>
                    </header>
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <nav
                            className="seg"
                            aria-label={t('reports.bugs_by')}
                            data-test="bugs-by"
                        >
                            {BY.map((b) => (
                                <button
                                    key={b}
                                    type="button"
                                    aria-pressed={by === b}
                                    onClick={() => go({ by: b })}
                                >
                                    {t(`reports.bugs_by_${b}`)}
                                </button>
                            ))}
                        </nav>
                        <label className="check">
                            <Checkbox
                                checked={state === 'all'}
                                data-test="bugs-all"
                                onCheckedChange={(on) =>
                                    go({ state: on === true ? 'all' : '' })
                                }
                            />
                            {t('reports.bugs_include_closed')}
                        </label>
                    </div>
                    {groups.length === 0 ? (
                        <div className="empty">{t('reports.bugs_none')}</div>
                    ) : (
                        <div className="table-wrap">
                            <table className="table" data-test="bug-groups">
                                <thead>
                                    <tr>
                                        <th scope="col">
                                            {t(`reports.bugs_by_${by}`)}
                                        </th>
                                        <th scope="col">
                                            {t('reports.bugs_open')}
                                        </th>
                                        {state === 'all' && (
                                            <th scope="col">
                                                {t('reports.bugs_closed')}
                                            </th>
                                        )}
                                        <th scope="col">
                                            {t('reports.bugs_severity')}
                                        </th>
                                        <th scope="col" className="w-full">
                                            Bug
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {groups.map((g) => (
                                        <tr key={g.key || '-'}>
                                            <td className="min-w-[220px]">
                                                {g.label === null ? (
                                                    <span className="text-[var(--muted)]">
                                                        {t(
                                                            `reports.bugs_none_${by}`,
                                                        )}
                                                    </span>
                                                ) : g.link ? (
                                                    <Link
                                                        className="text-link"
                                                        href={listUrl(g.link)}
                                                    >
                                                        {by === 'severity' ? (
                                                            <SeverityDot
                                                                severity={
                                                                    g.key as Severity
                                                                }
                                                            />
                                                        ) : (
                                                            g.label
                                                        )}
                                                    </Link>
                                                ) : (
                                                    g.label
                                                )}
                                            </td>
                                            <td className="tabular-nums">
                                                {n(g.open)}
                                            </td>
                                            {state === 'all' && (
                                                <td className="tabular-nums">
                                                    {n(g.closed)}
                                                </td>
                                            )}
                                            <td className="whitespace-nowrap">
                                                <Severities
                                                    counts={g.severity}
                                                />
                                            </td>
                                            <td>
                                                <span className="flex flex-wrap gap-x-3 gap-y-1">
                                                    {g.bugs.map((b) => (
                                                        <Link
                                                            key={b.number}
                                                            className="text-link inline-flex items-center gap-1"
                                                            href={`${root}/ticket/${b.key}`}
                                                            data-tip={b.title}
                                                        >
                                                            {b.open ? (
                                                                <CircleDot className="size-4 text-[var(--fail)]" />
                                                            ) : (
                                                                <CircleCheck className="size-4 text-[var(--pass)]" />
                                                            )}
                                                            {b.key}
                                                        </Link>
                                                    ))}
                                                    {g.total > listed && (
                                                        <span className="text-[var(--muted)]">
                                                            {t(
                                                                'reports.bugs_more',
                                                                {
                                                                    count: n(
                                                                        g.total -
                                                                            listed,
                                                                    ),
                                                                },
                                                            )}
                                                        </span>
                                                    )}
                                                </span>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>
            </ProjectLayout>
        </>
    );
}

BugsPage.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
