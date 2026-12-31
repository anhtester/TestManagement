import { Head, Link } from '@inertiajs/react';
import HScroll from '@/components/h-scroll';
import { listUrl } from '@/lib/list-url';
import NumberLink from '@/components/number-link';
import { tableWidth } from '@/lib/utils';
import { ChartColumn } from 'lucide-react';
import { useState } from 'react';
import { useGrowing } from '@/hooks/use-growing';
import type { ReactNode } from 'react';
import { PlatformLabel } from '@/components/asset-pills';
import Markdown from '@/components/markdown';
import { RunCells } from '@/components/automation/pills';
import { SeverityDot } from '@/components/runs/pills';
import MonthChart from '@/components/reports/month-chart';
import SubTabs from '@/components/sub-tabs';
import ProjectLayout from '@/layouts/project-layout';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import { reportPages } from '@/lib/project-tabs';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';
import type { TrendReport } from '@/types/report';
import { SEVERITIES } from '@/types/run';

const KINDS = ['new_fail', 'repeated', 'flip', 'fail_once', 'blocked'] as const;

function Section({
    title,
    help,
    children,
}: {
    title: string;
    help?: string;
    children: ReactNode;
}) {
    return (
        <section className="card grid min-w-0 gap-4">
            <header className="grid gap-1">
                <h3>{title}</h3>
                {help && <p className="muted">{help}</p>}
            </header>
            {children}
        </section>
    );
}

export default function TrendsPage({
    project,
    can,
    report,
    limits,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    report: TrendReport;
    limits: { bugs: number; months: number; old: number };
}) {
    const t = useT();
    const locale = useLocale();
    const root = `/projects/${project.code}`;
    const n = (value: number) => formatNumber(value, locale);
    /** Danh sách bug đúng cách đếm của trang này: chỉ lỗi thật */
    const bugs = (filters: Record<string, string>) =>
        listUrl(`${root}/tickets/list`, {
            type: 'bug',
            defect: 'real',
            ...filters,
        });
    const [kind, setKind] = useState('');
    const count = (k: string) =>
        report.cases.filter((c) => c.kind === k).length;
    const cases = report.cases.filter((c) => kind === '' || c.kind === kind);
    const growing = useGrowing(cases.length, kind);

    return (
        <>
            <Head title={`${t('reports.trends')} · ${project.code}`} />
            <ProjectLayout project={project} can={can}>
                <SubTabs
                    pages={reportPages(project.code)}
                    label={t('reports.nav')}
                />
                {report.total === 0 && report.cases.length === 0 ? (
                    <section className="card">
                        <div className="empty">
                            <span
                                className="stat__icon tone-blue"
                                aria-hidden="true"
                            >
                                <ChartColumn />
                            </span>
                            <strong className="text-[var(--text)]">
                                {t('reports.trends_empty')}
                            </strong>
                        </div>
                    </section>
                ) : (
                    <>
                        <Section
                            title={t('reports.by_month')}
                            help={t('reports.by_month_help')}
                        >
                            <p className="flex flex-wrap gap-x-5 gap-y-1">
                                <NumberLink href={bugs({})} test="trend-total">
                                    {t('reports.trend_total', {
                                        count: n(report.total),
                                    })}
                                </NumberLink>
                                <NumberLink
                                    href={bugs({ state: 'open' })}
                                    test="trend-open"
                                >
                                    {t('reports.trend_open', {
                                        count: n(report.open),
                                    })}
                                </NumberLink>
                            </p>
                            {!report.enough && (
                                <div className="callout callout-blue">
                                    <span>
                                        {t('reports.small_sample', {
                                            total: n(report.total),
                                            months: n(report.months_with_bugs),
                                            bugs: limits.bugs,
                                            need: limits.months,
                                        })}
                                    </span>
                                </div>
                            )}
                            {report.months.length === 0 ? (
                                <div className="empty">
                                    {t('reports.no_recent')}
                                </div>
                            ) : (
                                <MonthChart
                                    months={report.months}
                                    number={(series, month, count) => (
                                        <NumberLink
                                            href={
                                                count > 0
                                                    ? bugs(
                                                          series === 'found'
                                                              ? { found: month }
                                                              : {
                                                                    resolved:
                                                                        month,
                                                                },
                                                      )
                                                    : null
                                            }
                                        >
                                            {n(count)}
                                        </NumberLink>
                                    )}
                                />
                            )}
                        </Section>

                        {report.modules.length > 0 && (
                            <Section
                                title={t('reports.hotspots')}
                                help={t('reports.hotspots_help')}
                            >
                                <HScroll className="table-wrap">
                                    <table
                                        className="table"
                                        style={{ minWidth: tableWidth(820) }}
                                    >
                                        <thead>
                                            <tr>
                                                <th scope="col">
                                                    {t('assets.module')}
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="text-right"
                                                >
                                                    {t('reports.points')}
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="text-right"
                                                >
                                                    {t('reports.open_total')}
                                                </th>
                                                <th scope="col">Severity</th>
                                                <th
                                                    scope="col"
                                                    className="text-right"
                                                >
                                                    {t('reports.old', {
                                                        days: limits.old,
                                                    })}
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="text-right"
                                                >
                                                    {t('reports.not_fixed')}
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {report.modules.map((m) => (
                                                <tr key={m.prefix ?? ''}>
                                                    <td>
                                                        <Link
                                                            className="text-link"
                                                            href={bugs({
                                                                module:
                                                                    m.prefix ??
                                                                    'none',
                                                            })}
                                                        >
                                                            {m.prefix
                                                                ? m.name
                                                                : t(
                                                                      'reports.no_module',
                                                                  )}
                                                        </Link>
                                                    </td>
                                                    <td className="text-right">
                                                        <strong>
                                                            {n(m.points)}
                                                        </strong>
                                                    </td>
                                                    <td className="text-right whitespace-nowrap">
                                                        <NumberLink
                                                            href={bugs({
                                                                module:
                                                                    m.prefix ??
                                                                    'none',
                                                                state: 'open',
                                                            })}
                                                        >
                                                            {n(m.open)}
                                                        </NumberLink>{' '}
                                                        /{' '}
                                                        <NumberLink
                                                            href={bugs({
                                                                module:
                                                                    m.prefix ??
                                                                    'none',
                                                            })}
                                                        >
                                                            {n(m.total)}
                                                        </NumberLink>
                                                    </td>
                                                    <td>
                                                        <span className="flex flex-wrap gap-x-4 gap-y-1">
                                                            {SEVERITIES.filter(
                                                                (s) =>
                                                                    m.severity[
                                                                        s
                                                                    ],
                                                            ).map((s) => (
                                                                <NumberLink
                                                                    key={s}
                                                                    href={bugs({
                                                                        module:
                                                                            m.prefix ??
                                                                            'none',
                                                                        state: 'open',
                                                                        severity:
                                                                            s,
                                                                    })}
                                                                    className="inline-flex gap-2"
                                                                >
                                                                    <SeverityDot
                                                                        severity={
                                                                            s
                                                                        }
                                                                    />
                                                                    {n(
                                                                        m
                                                                            .severity[
                                                                            s
                                                                        ] ?? 0,
                                                                    )}
                                                                </NumberLink>
                                                            ))}
                                                        </span>
                                                    </td>
                                                    <td className="text-right">
                                                        <NumberLink
                                                            href={bugs({
                                                                module:
                                                                    m.prefix ??
                                                                    'none',
                                                                defect: 'old',
                                                            })}
                                                        >
                                                            {n(m.old)}
                                                        </NumberLink>
                                                    </td>
                                                    <td className="text-right">
                                                        <NumberLink
                                                            href={bugs({
                                                                module:
                                                                    m.prefix ??
                                                                    'none',
                                                                defect: 'not_fixed',
                                                            })}
                                                        >
                                                            {n(m.not_fixed)}
                                                        </NumberLink>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </HScroll>
                            </Section>
                        )}

                        {report.clusters.length > 0 && (
                            <Section
                                title={t('reports.clusters')}
                                help={t('reports.clusters_help')}
                            >
                                <ul className="grid gap-0">
                                    {report.clusters.map((c) => (
                                        <li
                                            key={c.key}
                                            className="grid gap-2 border-t border-[var(--border)] py-4 first:border-t-0"
                                        >
                                            <span className="flex flex-wrap items-center gap-2">
                                                <Link
                                                    className="code-chip"
                                                    href={`${root}/requirements?open=${c.key}`}
                                                >
                                                    {c.key}
                                                </Link>
                                                {c.title && (
                                                    <Markdown
                                                        inline
                                                        text={c.title}
                                                    />
                                                )}
                                            </span>
                                            {c.bugs.map((b) => (
                                                <span
                                                    key={b.number}
                                                    className="flex flex-wrap items-baseline gap-2"
                                                >
                                                    <Link
                                                        className="text-link"
                                                        href={`${root}/ticket/${b.key}`}
                                                    >
                                                        {b.key} · {b.title}
                                                    </Link>
                                                    <span className="text-[var(--muted)]">
                                                        {t(
                                                            b.open
                                                                ? 'reports.bug_open'
                                                                : 'reports.bug_closed',
                                                        )}
                                                    </span>
                                                </span>
                                            ))}
                                        </li>
                                    ))}
                                </ul>
                            </Section>
                        )}

                        <Section
                            title={t('reports.cases')}
                            help={t('reports.cases_help')}
                        >
                            {report.cases.length === 0 ? (
                                <div className="empty">
                                    {t('reports.no_cases')}
                                </div>
                            ) : (
                                <>
                                    <div
                                        className="flex flex-wrap gap-2"
                                        role="group"
                                        aria-label={t('assets.filters')}
                                    >
                                        <button
                                            type="button"
                                            className="chip"
                                            aria-pressed={kind === ''}
                                            onClick={() => setKind('')}
                                        >
                                            {t('automation.show.all')}{' '}
                                            {n(report.cases.length)}
                                        </button>
                                        {KINDS.filter((k) => count(k) > 0).map(
                                            (k) => (
                                                <button
                                                    key={k}
                                                    type="button"
                                                    className="chip"
                                                    aria-pressed={kind === k}
                                                    onClick={() => setKind(k)}
                                                >
                                                    {t(`reports.kind.${k}`)}{' '}
                                                    {n(count(k))}
                                                </button>
                                            ),
                                        )}
                                    </div>
                                    <ul className="grid gap-0">
                                        {cases
                                            .slice(0, growing.limit)
                                            .map((c) => (
                                                <li
                                                    key={c.key}
                                                    className="grid gap-2 border-t border-[var(--border)] py-4 first:border-t-0"
                                                >
                                                    <span className="flex flex-wrap items-center gap-x-3 gap-y-2">
                                                        <Link
                                                            className="code-chip"
                                                            href={`${root}/test-cases?open=${c.key}`}
                                                        >
                                                            {c.key}
                                                        </Link>
                                                        <span
                                                            className={`pill pill-no-dot ${c.kind === 'blocked' || c.kind === 'flip' ? 'pill-amber' : 'pill-red'}`}
                                                        >
                                                            {t(
                                                                `reports.kind.${c.kind}`,
                                                            )}
                                                        </span>
                                                        <PlatformLabel
                                                            platform={
                                                                c.platform
                                                            }
                                                        />
                                                        <RunCells
                                                            cells={c.results.map(
                                                                (r) => ({
                                                                    key: `${project.code}-R${r.run}`,
                                                                    href: `${root}/run/${project.code}-R${r.run}?open=${c.key}`,
                                                                    result: r.result,
                                                                }),
                                                            )}
                                                        />
                                                        {c.bugs.map((b) => (
                                                            <Link
                                                                key={b.number}
                                                                className="text-link"
                                                                href={`${root}/ticket/${b.key}`}
                                                            >
                                                                {b.key}
                                                            </Link>
                                                        ))}
                                                        {c.bugs.length === 0 &&
                                                            c.kind !==
                                                                'blocked' && (
                                                                <span className="text-[var(--block)]">
                                                                    {t(
                                                                        'reports.no_bug',
                                                                    )}
                                                                </span>
                                                            )}
                                                    </span>
                                                    {c.title && (
                                                        <Markdown
                                                            inline
                                                            text={c.title}
                                                        />
                                                    )}
                                                </li>
                                            ))}
                                    </ul>
                                    {growing.more}
                                </>
                            )}
                        </Section>
                    </>
                )}
            </ProjectLayout>
        </>
    );
}

TrendsPage.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
