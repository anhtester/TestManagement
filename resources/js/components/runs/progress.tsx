import { formatDateTime } from '@/lib/audit';
import { Link } from '@inertiajs/react';
import { Bug, FileText, ListChecks, Play } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import {
    OutcomeLegend,
    ResultBar,
    RunStatusPill,
    SeverityDot,
} from '@/components/runs/pills';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import { listUrl } from '@/lib/list-url';
import { percent } from '@/lib/percent';
import NumberLink from '@/components/number-link';
import SplitLink from '@/components/split-link';
import type { Part } from '@/components/split-link';
import { cn } from '@/lib/utils';
import { SEVERITIES } from '@/types/run';
import type { RunStats, Severity } from '@/types/run';

export type ProjectProgress = {
    total: RunStats;
    automated: number;
    modules: { prefix: string; name: string; counts: RunStats }[];
    runs: {
        number: number;
        key: string;
        name: string | null;
        status: 'open' | 'done';
        module: string | null;
        date: string | null;
        stats: RunStats;
    }[];
};

export type OpenBugs = {
    total: number;
    severity: Partial<Record<Severity, number>>;
};

/** Thẻ số liệu; href: bấm vào thì mở danh sách tương ứng; parts: số gộp nhiều dự án */
export function Stat({
    icon: Icon,
    tone,
    value,
    label,
    href,
    parts,
    children,
}: {
    icon: LucideIcon;
    tone: string;
    value: string;
    label: string;
    href?: string;
    parts?: Part[];
    children?: ReactNode;
}) {
    const linked = href || parts?.some((p) => p.count > 0);

    return (
        <div className={cn('stat', linked && 'stat--link')}>
            <div className="stat__top">
                <span className={`stat__icon ${tone}`} aria-hidden="true">
                    <Icon />
                </span>
                <div>
                    <div className="stat__value">{value}</div>
                    <div className="stat__label">
                        {parts ? (
                            <SplitLink parts={parts}>{label}</SplitLink>
                        ) : href ? (
                            <Link href={href}>{label}</Link>
                        ) : (
                            label
                        )}
                    </div>
                </div>
            </div>
            {children && <div className="stat__note">{children}</div>}
        </div>
    );
}

/** Tiến độ của một dự án: số liệu chính, kết quả gần nhất theo module, các lần chạy gần đây */
export default function Progress({
    project,
    progress,
    coverage,
    bugs,
}: {
    project: string;
    progress: ProjectProgress | null;
    coverage: { total: number; covered: number } | null;
    bugs: OpenBugs;
}) {
    const t = useT();
    const locale = useLocale();
    const base = `/projects/${project}`;
    const n = (value: number) => formatNumber(value, locale);
    const ran = progress ? progress.total.total - progress.total.untested : 0;
    const cases = (filters: Record<string, string>) =>
        listUrl(`${base}/test-cases`, filters);

    return (
        <>
            <div className="stats">
                {progress && (
                    <Stat
                        icon={ListChecks}
                        tone="tone-blue"
                        value={n(progress.total.total)}
                        label={t('dashboard.stat.test_cases')}
                        href={`${base}/test-cases?state=active`}
                    >
                        {/* cả thẻ mở danh sách test case; riêng dòng này mở đúng các test case đã automate */}
                        <Link
                            href={`${base}/automation/cases?kind=automated`}
                            data-test="stat-automated"
                        >
                            {t('dashboard.automated', {
                                percent: percent(
                                    progress.automated,
                                    progress.total.total,
                                ),
                            })}
                        </Link>
                    </Stat>
                )}
                {coverage && (
                    <Stat
                        icon={FileText}
                        tone="tone-teal"
                        value={`${n(coverage.covered)} / ${n(coverage.total)}`}
                        label={t('dashboard.stat.covered')}
                        href={`${base}/requirements?covered=yes`}
                    >
                        {t('dashboard.percent', {
                            percent: percent(coverage.covered, coverage.total),
                        })}
                    </Stat>
                )}
                {progress && (
                    <Stat
                        icon={Play}
                        tone="tone-green"
                        value={`${percent(progress.total.pass, ran - progress.total.skipped)}%`}
                        label={t('dashboard.stat.pass_rate')}
                        href={cases({ result: 'pass' })}
                    >
                        <Link href={cases({ result: 'ran' })}>
                            {t('dashboard.ran', {
                                ran: n(ran),
                                total: n(progress.total.total),
                            })}
                        </Link>
                    </Stat>
                )}
                <Stat
                    icon={Bug}
                    tone="tone-red"
                    value={n(bugs.total)}
                    label={t('dashboard.stat.open_bugs')}
                    href={`${base}/tickets/list?type=bug&state=open`}
                >
                    <span className="flex flex-wrap gap-x-4 gap-y-1">
                        {SEVERITIES.filter((s) => bugs.severity[s]).map((s) => (
                            <NumberLink
                                key={s}
                                href={listUrl(`${base}/tickets/list`, {
                                    type: 'bug',
                                    state: 'open',
                                    severity: s,
                                })}
                                className="inline-flex gap-2"
                            >
                                <SeverityDot severity={s} />
                                {n(bugs.severity[s] ?? 0)}
                            </NumberLink>
                        ))}
                    </span>
                </Stat>
            </div>
            {progress && progress.total.total > 0 && (
                <div className="grid items-start gap-6 xl:grid-cols-2">
                    <section className="card grid gap-5">
                        <header className="grid gap-1">
                            <h3>{t('dashboard.by_module')}</h3>
                            <p className="muted">
                                {t('dashboard.by_module_help')}
                            </p>
                        </header>
                        <ul className="grid gap-5">
                            {progress.modules.map((m) => (
                                <li key={m.prefix} className="grid gap-2">
                                    <span className="flex flex-wrap items-center justify-between gap-x-3">
                                        <Link
                                            className="text-link"
                                            href={cases({
                                                module: m.prefix,
                                                state: 'active',
                                            })}
                                        >
                                            {m.name}
                                        </Link>
                                        <NumberLink
                                            href={cases({
                                                module: m.prefix,
                                                result: 'ran',
                                            })}
                                            className="text-[var(--muted)]"
                                        >
                                            {t('dashboard.ran', {
                                                ran: n(
                                                    m.counts.total -
                                                        m.counts.untested,
                                                ),
                                                total: n(m.counts.total),
                                            })}
                                        </NumberLink>
                                    </span>
                                    <ResultBar stats={m.counts} />
                                    <OutcomeLegend
                                        stats={m.counts}
                                        href={(result) =>
                                            cases({ module: m.prefix, result })
                                        }
                                    />
                                </li>
                            ))}
                        </ul>
                    </section>
                    <section className="card grid gap-5">
                        <h3>{t('dashboard.recent_runs')}</h3>
                        {progress.runs.length === 0 ? (
                            <div className="empty">{t('runs.empty')}</div>
                        ) : (
                            <ul className="grid gap-5">
                                {progress.runs.map((r) => (
                                    <li key={r.number} className="grid gap-2">
                                        <span className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                            <span className="code-chip">
                                                {r.key}
                                            </span>
                                            <RunStatusPill status={r.status} />
                                            {r.date && (
                                                <span className="text-[var(--muted)]">
                                                    {formatDateTime(
                                                        r.date,
                                                        locale,
                                                    )}
                                                </span>
                                            )}
                                        </span>
                                        <Link
                                            className="text-link min-h-6"
                                            href={`${base}/run/${r.key}`}
                                        >
                                            {r.name}
                                        </Link>
                                        <ResultBar stats={r.stats} />
                                        <OutcomeLegend
                                            stats={r.stats}
                                            href={(show) =>
                                                `${base}/run/${r.key}?show=${show}`
                                            }
                                        />
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                </div>
            )}
        </>
    );
}
