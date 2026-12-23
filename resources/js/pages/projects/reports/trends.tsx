import { Head, Link } from '@inertiajs/react';
import { listUrl } from '@/lib/list-url';
import NumberLink from '@/components/number-link';
import { tableWidth } from '@/lib/utils';
import { ChartColumn } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { PlatformLabel } from '@/components/asset-pills';
import Markdown from '@/components/markdown';
import { OutcomeIcon, SeverityDot } from '@/components/runs/pills';
import SubTabs from '@/components/sub-tabs';
import ProjectLayout from '@/layouts/project-layout';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import { reportPages } from '@/lib/project-tabs';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';
import type { TrendReport } from '@/types/report';
import { SEVERITIES } from '@/types/run';

const SERIES = ['found', 'closed'] as const;
const KINDS = ['new_fail', 'repeated', 'flip', 'fail_once', 'blocked'] as const;

/**
 * Cột cặp theo tháng: bug phát hiện và bug đóng. Mỗi cột ghi số ngay trên đầu nên đọc được không cần rê chuột;
 * trình đọc màn hình đọc theo từng tháng.
 */
function MonthChart({
    months,
    href,
}: {
    months: TrendReport['months'];
    href: (series: (typeof SERIES)[number], month: string) => string;
}) {
    const t = useT();
    const locale = useLocale();
    const top = Math.max(1, ...months.flatMap((m) => [m.found, m.closed]));
    /** 2026-08 → 08/2026, giống nhau ở hai ngôn ngữ */
    const name = (month: string) => month.split('-').reverse().join('/');

    return (
        <figure className="m-0 grid min-w-0 gap-4">
            <figcaption className="flex flex-wrap gap-x-5 gap-y-1">
                {SERIES.map((s) => (
                    <span key={s} className="inline-flex items-center gap-2">
                        <span className={`month-key is-${s}`} aria-hidden />
                        {t(`reports.${s}`)}
                    </span>
                ))}
            </figcaption>
            <div className="overflow-x-auto">
                <ol className="month-chart" data-test="month-chart">
                    {months.map((m) => (
                        <li key={m.month}>
                            <span className="month-chart__bars">
                                {SERIES.map((s) => (
                                    <span
                                        key={s}
                                        className="month-chart__slot"
                                        data-tip={`${t(`reports.${s}`)}: ${formatNumber(m[s], locale)}`}
                                    >
                                        <NumberLink
                                            href={
                                                m[s] > 0
                                                    ? href(s, m.month)
                                                    : null
                                            }
                                        >
                                            <span className="sr-only">
                                                {t(`reports.${s}`)}:{' '}
                                            </span>
                                            {formatNumber(m[s], locale)}
                                        </NumberLink>
                                        <span
                                            className={`month-chart__bar is-${s}`}
                                            style={{
                                                height: `${Math.round((m[s] / top) * 150)}px`,
                                            }}
                                        />
                                    </span>
                                ))}
                            </span>
                            <span className="month-chart__name">
                                {name(m.month)}
                            </span>
                        </li>
                    ))}
                </ol>
            </div>
        </figure>
    );
}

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
                                    href={(series, month) =>
                                        bugs(
                                            series === 'found'
                                                ? { found: month }
                                                : { resolved: month },
                                        )
                                    }
                                />
                            )}
                        </Section>

                        {report.modules.length > 0 && (
                            <Section
                                title={t('reports.hotspots')}
                                help={t('reports.hotspots_help')}
                            >
                                <div className="table-wrap">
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
                                </div>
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
                                        {cases.map((c) => (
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
                                                        platform={c.platform}
                                                    />
                                                    <span className="flex items-center gap-0.5">
                                                        {c.results.map(
                                                            (r, i) => (
                                                                <OutcomeIcon
                                                                    key={i}
                                                                    result={
                                                                        r.result
                                                                    }
                                                                />
                                                            ),
                                                        )}
                                                    </span>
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
