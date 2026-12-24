import { Head, Link, usePage } from '@inertiajs/react';
import {
    Bot,
    Bug,
    CalendarClock,
    CircleDashed,
    CircleHelp,
    CircleX,
    FileText,
    FileWarning,
    FolderKanban,
    Hourglass,
    Info,
    ListChecks,
    Percent,
    Play,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import Heading from '@/components/heading';
import NumberLink from '@/components/number-link';
import { RecommendationPill } from '@/components/plans/pills';
import MonthChart from '@/components/reports/month-chart';
import {
    OutcomeLegend,
    ResultBar,
    RunStatusPill,
    SeverityDot,
} from '@/components/runs/pills';
import { Stat } from '@/components/runs/progress';
import type { OpenBugs, ProjectProgress } from '@/components/runs/progress';
import SplitLink from '@/components/split-link';
import type { Part } from '@/components/split-link';
import TextLink from '@/components/text-link';
import {
    DueDate,
    TicketStatusPill,
    TypePill,
} from '@/components/tickets/pills';
import { ticketUrl } from '@/components/tickets/ticket-card';
import { Button } from '@/components/ui/button';
import { useStored } from '@/hooks/use-stored';
import { formatDate, formatNumber, useLocale, useT } from '@/lib/i18n';
import { listUrl } from '@/lib/list-url';
import { percent } from '@/lib/percent';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import type { Milestone, MilestoneSummary } from '@/types/plan';
import type { TrendReport } from '@/types/report';
import { SEVERITIES } from '@/types/run';
import type { RunStats } from '@/types/run';
import type {
    StatusInfo,
    TicketStatus,
    TicketType,
    TypeInfo,
} from '@/types/ticket';

/** null: vai trò không được xem phần đó của dự án */
type ProjectRow = {
    code: string;
    name: string;
    cases: RunStats | null;
    automated: number | null;
    coverage: { total: number; covered: number } | null;
    open_runs: number | null;
    done_runs: number | null;
    bugs: OpenBugs;
    months: TrendReport['months'];
    attention: {
        overdue: number;
        unconfirmed: number;
        batches: number;
        ambiguities: number | null;
    };
};

type Work = {
    runs: {
        project: string;
        number: number;
        key: string;
        name: string | null;
        count: number;
    }[];
    /** Số ticket đang chờ tôi, theo mã dự án */
    tickets_by: Record<string, number>;
    tickets: {
        project: string;
        number: number;
        key: string;
        type: TicketType;
        type_info: TypeInfo | null;
        title: string | null;
        status: TicketStatus;
        status_info: StatusInfo | null;
        due_date: string | null;
    }[];
};

type Run = ProjectProgress['runs'][number] & { project: string };
type Release = Milestone & {
    project: string;
    /** Mốc chỉ gồm một phần dự án: danh sách test case không lọc được theo phạm vi mốc */
    scoped: boolean;
    report: MilestoneSummary;
};

/** Tỉ lệ Pass như mọi trang: Pass / (Pass + Fail + Blocked); chưa có kết quả thì null */
const passRate = (s: RunStats): number | null => {
    const counted = s.pass + s.fail + s.blocked;

    return counted === 0 ? null : percent(s.pass, counted);
};

function Section({
    title,
    help,
    end,
    test,
    tour,
    order,
    children,
}: {
    title: string;
    help?: string;
    end?: ReactNode;
    test: string;
    tour?: string;
    /** Thứ tự khi màn hẹp gộp hai cột làm một */
    order: string;
    children: ReactNode;
}) {
    return (
        <section
            className={cn('card grid min-w-0 content-start gap-5', order)}
            data-test={test}
            data-tour={tour}
        >
            <header className="grid gap-1">
                <span className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                    <h3>{title}</h3>
                    {end}
                </span>
                {help && <p className="muted">{help}</p>}
            </header>
            {children}
        </section>
    );
}

function MyWork({ work, mine }: { work: Work; mine: Part[] }) {
    const t = useT();
    const locale = useLocale();
    const total = mine.reduce((sum, p) => sum + p.count, 0);

    return (
        <Section
            title={t('dashboard.my_work')}
            test="my-work"
            order="order-1"
            tour="dashboard-work"
            end={
                total > 0 && (
                    <SplitLink
                        parts={mine}
                        className="text-[var(--muted)]"
                        test="my-tickets"
                    >
                        {t('dashboard.my_tickets', {
                            count: formatNumber(total, locale),
                        })}
                    </SplitLink>
                )
            }
        >
            {work.runs.length === 0 && work.tickets.length === 0 ? (
                <div className="empty">{t('dashboard.no_work')}</div>
            ) : (
                <>
                    {work.runs.length > 0 && (
                        <ul className="grid gap-3">
                            {work.runs.map((r) => (
                                <li
                                    key={r.key}
                                    className="flex flex-wrap items-center gap-x-3 gap-y-1"
                                >
                                    <Play
                                        className="size-4 shrink-0 text-[var(--pass)]"
                                        aria-hidden="true"
                                    />
                                    <Link
                                        className="text-link font-mono"
                                        href={`/projects/${r.project}/run/${r.key}`}
                                    >
                                        {r.key}
                                    </Link>
                                    <span className="min-w-0 flex-1 basis-[200px] break-words">
                                        {r.name}
                                    </span>
                                    <span className="text-[var(--muted)]">
                                        {t('dashboard.to_run', {
                                            count: r.count,
                                        })}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                    {work.tickets.length > 0 && (
                        <ul className="grid gap-3">
                            {work.tickets.map((w) => (
                                <li
                                    key={w.key}
                                    className="flex flex-wrap items-center gap-x-3 gap-y-1"
                                >
                                    <TypePill
                                        type={w.type}
                                        info={w.type_info}
                                    />
                                    <Link
                                        className="text-link font-mono"
                                        href={ticketUrl(w.project, w.number)}
                                    >
                                        {w.key}
                                    </Link>
                                    <span className="min-w-0 flex-1 basis-[200px] break-words">
                                        {w.title}
                                    </span>
                                    <DueDate card={w} />
                                    <TicketStatusPill
                                        status={w.status}
                                        info={w.status_info}
                                    />
                                </li>
                            ))}
                        </ul>
                    )}
                </>
            )}
        </Section>
    );
}

/** Kết quả gần nhất của từng dự án: thanh tỉ lệ, số từng loại, tỉ lệ Pass, độ phủ, automation */
function Results({ projects }: { projects: ProjectRow[] }) {
    const t = useT();
    const locale = useLocale();

    return (
        <Section
            title={t('dashboard.by_project')}
            help={t('dashboard.by_module_help')}
            test="by-project"
            order="order-3"
        >
            <ul className="grid gap-6">
                {projects.map((p) => {
                    const base = `/projects/${p.code}`;
                    const rate = p.cases && passRate(p.cases);

                    return (
                        <li key={p.code} className="grid gap-2">
                            <span className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                <span className="code-chip">{p.code}</span>
                                <Link className="text-link" href={base}>
                                    {p.name}
                                </Link>
                                {rate !== null && (
                                    <NumberLink
                                        href={`${base}/test-cases?result=pass`}
                                        className="ml-auto font-semibold"
                                    >
                                        {t('dashboard.pass_percent', {
                                            percent: rate,
                                        })}
                                    </NumberLink>
                                )}
                            </span>
                            {p.cases &&
                                (p.cases.total > 0 ? (
                                    <>
                                        <ResultBar stats={p.cases} />
                                        <OutcomeLegend
                                            stats={p.cases}
                                            href={(result) =>
                                                `${base}/test-cases?result=${result}`
                                            }
                                        />
                                    </>
                                ) : (
                                    <span className="text-[var(--muted)]">
                                        {t('assets.empty_test_cases')}
                                    </span>
                                ))}
                            <span className="flex flex-wrap gap-x-5 gap-y-1 text-[var(--muted)]">
                                {p.coverage && p.coverage.total > 0 && (
                                    <NumberLink
                                        href={`${base}/requirements?covered=yes`}
                                    >
                                        {t('dashboard.covered_percent', {
                                            percent: percent(
                                                p.coverage.covered,
                                                p.coverage.total,
                                            ),
                                        })}
                                    </NumberLink>
                                )}
                                {p.cases && p.cases.total > 0 && (
                                    <NumberLink
                                        href={`${base}/automation/cases?kind=automated`}
                                    >
                                        {t('dashboard.automated', {
                                            percent: percent(
                                                p.automated ?? 0,
                                                p.cases.total,
                                            ),
                                        })}
                                    </NumberLink>
                                )}
                                <NumberLink
                                    href={`${base}/tickets/list?type=bug&state=open`}
                                >
                                    {t('dashboard.bugs', {
                                        count: formatNumber(
                                            p.bugs.total,
                                            locale,
                                        ),
                                    })}
                                </NumberLink>
                            </span>
                        </li>
                    );
                })}
            </ul>
        </Section>
    );
}

function RecentRuns({ runs }: { runs: Run[] }) {
    const t = useT();
    const locale = useLocale();

    return (
        <Section
            title={t('dashboard.recent_runs')}
            test="recent-runs"
            order="order-7"
        >
            {runs.length === 0 ? (
                <div className="empty">{t('runs.empty')}</div>
            ) : (
                <ul className="grid gap-5">
                    {runs.map((r) => {
                        const url = `/projects/${r.project}/run/${r.key}`;

                        return (
                            <li key={r.key} className="grid gap-2">
                                <span className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                    <span className="code-chip">{r.key}</span>
                                    <RunStatusPill status={r.status} />
                                    {r.date && (
                                        <span className="text-[var(--muted)]">
                                            {formatDate(r.date, locale)}
                                        </span>
                                    )}
                                </span>
                                <Link className="text-link" href={url}>
                                    {r.name}
                                </Link>
                                <ResultBar stats={r.stats} />
                                <OutcomeLegend
                                    stats={r.stats}
                                    href={(show) => `${url}?show=${show}`}
                                />
                            </li>
                        );
                    })}
                </ul>
            )}
        </Section>
    );
}

function Milestones({ milestones }: { milestones: Release[] }) {
    const t = useT();
    const locale = useLocale();

    return (
        <Section
            title={t('dashboard.milestones')}
            test="milestones"
            order="order-6"
        >
            <ul className="grid gap-5">
                {milestones.map((m) => {
                    const root = `/projects/${m.project}`;

                    return (
                        <li key={m.id} className="grid gap-2">
                            <span className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                <span className="code-chip">{m.project}</span>
                                <Link
                                    className="text-link"
                                    href={`${root}/plans/${m.slug}`}
                                >
                                    {m.name}
                                </Link>
                                <RecommendationPill
                                    value={
                                        m.decision ?? m.report.recommendation
                                    }
                                />
                            </span>
                            <ResultBar stats={m.report.total} />
                            <OutcomeLegend
                                stats={m.report.total}
                                href={(result) =>
                                    m.scoped
                                        ? null
                                        : listUrl(`${root}/test-cases`, {
                                              milestone: m.slug,
                                              result,
                                          })
                                }
                            />
                            <span className="flex flex-wrap gap-x-5 gap-y-1 text-[var(--muted)]">
                                <span>
                                    {m.due_on
                                        ? t('dashboard.release_on', {
                                              date: formatDate(
                                                  m.due_on,
                                                  locale,
                                              ),
                                          })
                                        : t('plans.no_dates')}
                                </span>
                                <NumberLink href={`${root}/plans/${m.slug}`}>
                                    {t('plans.criteria_met', {
                                        met: m.report.met,
                                        total: m.report.criteria,
                                    })}
                                </NumberLink>
                                <NumberLink
                                    href={listUrl(`${root}/tickets/list`, {
                                        type: 'bug',
                                        state: 'open',
                                        release: m.slug,
                                    })}
                                >
                                    {t('plans.open_bugs', {
                                        count: formatNumber(
                                            m.report.bugs,
                                            locale,
                                        ),
                                    })}
                                </NumberLink>
                            </span>
                        </li>
                    );
                })}
            </ul>
        </Section>
    );
}

/** Tổng quan: số liệu các dự án tôi vào được, và việc đang chờ tôi. Số nào cũng bấm được, mở đúng danh sách tạo ra nó. */
export default function Dashboard({
    projects,
    runs,
    milestones,
    work,
    cron,
}: {
    projects: ProjectRow[];
    runs: Run[];
    milestones: Release[];
    work: Work;
    /** Chỉ Admin, khi máy chủ chưa có cron: việc nền chỉ chạy lúc có người mở hệ thống */
    cron: boolean;
}) {
    const t = useT();
    const [hidden, setHidden] = useStored('cron-reminder-hidden');
    const locale = useLocale();
    const { auth } = usePage().props;
    const n = (value: number) => formatNumber(value, locale);
    /** Một con số của mọi dự án, kèm danh sách của từng dự án ra đúng phần của nó */
    const split = (
        pick: (p: ProjectRow) => number | null | undefined,
        path: string,
        filters: Record<string, string> = {},
    ): Part[] =>
        projects.map((p) => ({
            code: p.code,
            name: p.name,
            count: pick(p) ?? 0,
            href: listUrl(`/projects/${p.code}/${path}`, filters),
        }));
    const sum = (parts: Part[]) => parts.reduce((s, p) => s + p.count, 0);
    const bugs = (filters: Record<string, string>) => ({
        type: 'bug',
        state: 'open',
        ...filters,
    });

    const sees = {
        cases: projects.some((p) => p.cases !== null),
        requirements: projects.some((p) => p.coverage !== null),
    };
    const cases = split((p) => p.cases?.total, 'test-cases', {
        state: 'active',
    });
    const automated = split((p) => p.automated, 'automation/cases', {
        kind: 'automated',
    });
    const covered = split((p) => p.coverage?.covered, 'requirements', {
        covered: 'yes',
    });
    const requirements = projects.reduce(
        (s, p) => s + (p.coverage?.total ?? 0),
        0,
    );
    const result = (kind: keyof RunStats) =>
        split((p) => p.cases?.[kind], 'test-cases', { result: kind });
    const passed = result('pass');
    const untested = result('untested');
    const counted = sum(passed) + sum(result('fail')) + sum(result('blocked'));
    const ran = split(
        (p) => p.cases && p.cases.total - p.cases.untested,
        'test-cases',
        { result: 'ran' },
    );
    const openRuns = split((p) => p.open_runs, 'runs', { status: 'open' });
    const doneRuns = split((p) => p.done_runs, 'runs', { status: 'done' });
    const openBugs = split((p) => p.bugs.total, 'tickets/list', bugs({}));
    const critical = split(
        (p) => p.bugs.severity.critical,
        'tickets/list',
        bugs({ severity: 'critical' }),
    );

    const attention: [string, LucideIcon, Part[]][] = [
        ['fail', CircleX, result('fail')],
        [
            'overdue',
            CalendarClock,
            split((p) => p.attention.overdue, 'tickets/list', {
                due: 'overdue',
            }),
        ],
        [
            'unconfirmed',
            Bot,
            split((p) => p.attention.unconfirmed, 'tickets/list', {
                confirm: 'waiting',
            }),
        ],
        [
            'batches',
            Hourglass,
            split((p) => p.attention.batches, 'imports', {
                status: 'pending_review',
            }),
        ],
        [
            'ambiguities',
            CircleHelp,
            split((p) => p.attention.ambiguities, 'requirements/ambiguities', {
                status: 'open',
            }),
        ],
        [
            'uncovered',
            FileWarning,
            split(
                (p) => p.coverage && p.coverage.total - p.coverage.covered,
                'requirements',
                { covered: 'no' },
            ),
        ],
    ];
    const waiting = attention.filter(([, , parts]) => sum(parts) > 0);

    const severities = [...SEVERITIES, 'none' as const].map((s) => ({
        severity: s,
        parts: split(
            (p) =>
                s === 'none'
                    ? p.bugs.total -
                      Object.values(p.bugs.severity).reduce((a, b) => a + b, 0)
                    : p.bugs.severity[s],
            'tickets/list',
            bugs({ severity: s }),
        ),
    }));
    const widest = Math.max(1, ...severities.map((s) => sum(s.parts)));

    // mọi dự án cùng một dãy tháng, nên cộng theo vị trí
    const months = (projects[0]?.months ?? []).map(({ month }, i) => ({
        month,
        found: projects.reduce((s, p) => s + p.months[i].found, 0),
        closed: projects.reduce((s, p) => s + p.months[i].closed, 0),
    }));

    return (
        <>
            <Head title={t('nav.dashboard')} />
            <div className="p-4 md:p-6">
                <Heading
                    title={t('dashboard.greeting', { name: auth.user.name })}
                    description={t('dashboard.description')}
                />
                <div className="grid gap-6">
                    {cron && hidden !== true && (
                        <div
                            className="callout callout-blue"
                            role="status"
                            data-test="cron-reminder"
                        >
                            <Info className="i" aria-hidden="true" />
                            <div className="grid min-w-0 flex-1 gap-1">
                                <strong>{t('dashboard.cron_title')}</strong>
                                <span>
                                    {t('dashboard.cron_description')}{' '}
                                    <TextLink href="/admin/background">
                                        {t('nav.background')}
                                    </TextLink>
                                </span>
                            </div>
                            <Button
                                variant="neutral"
                                size="sm"
                                data-test="hide-cron-reminder"
                                onClick={() => setHidden(true)}
                            >
                                {t('dashboard.cron_hide')}
                            </Button>
                        </div>
                    )}
                    <div className="stats" data-tour="dashboard-stats">
                        <Stat
                            icon={FolderKanban}
                            tone="tone-blue"
                            value={n(projects.length)}
                            label={t('dashboard.stat.projects')}
                            href="/projects"
                        />
                        {sees.requirements && (
                            <Stat
                                icon={FileText}
                                tone="tone-indigo"
                                value={`${n(sum(covered))} / ${n(requirements)}`}
                                label={t('dashboard.stat.covered')}
                                parts={covered}
                            >
                                {t('dashboard.percent', {
                                    percent: percent(
                                        sum(covered),
                                        requirements,
                                    ),
                                })}
                            </Stat>
                        )}
                        {sees.cases && (
                            <>
                                <Stat
                                    icon={ListChecks}
                                    tone="tone-teal"
                                    value={n(sum(cases))}
                                    label={t('dashboard.stat.test_cases')}
                                    parts={cases}
                                />
                                <Stat
                                    icon={Bot}
                                    tone="tone-purple"
                                    value={n(sum(automated))}
                                    label={t('dashboard.stat.automated')}
                                    parts={automated}
                                >
                                    {t('dashboard.of_cases', {
                                        percent: percent(
                                            sum(automated),
                                            sum(cases),
                                        ),
                                    })}
                                </Stat>
                                <Stat
                                    icon={Percent}
                                    tone="tone-green"
                                    value={
                                        counted === 0
                                            ? '—'
                                            : `${percent(sum(passed), counted)}%`
                                    }
                                    label={t('dashboard.stat.pass_rate')}
                                    parts={passed}
                                >
                                    <SplitLink parts={ran}>
                                        {t('dashboard.ran', {
                                            ran: n(sum(ran)),
                                            total: n(sum(cases)),
                                        })}
                                    </SplitLink>
                                </Stat>
                                <Stat
                                    icon={CircleDashed}
                                    tone="tone-orange"
                                    value={n(sum(untested))}
                                    label={t('dashboard.stat.untested')}
                                    parts={untested}
                                >
                                    {t('dashboard.of_cases', {
                                        percent: percent(
                                            sum(untested),
                                            sum(cases),
                                        ),
                                    })}
                                </Stat>
                                <Stat
                                    icon={Play}
                                    tone="tone-sky"
                                    value={n(sum(openRuns))}
                                    label={t('dashboard.stat.runs')}
                                    parts={openRuns}
                                >
                                    <SplitLink parts={doneRuns}>
                                        {t('dashboard.done_runs', {
                                            count: n(sum(doneRuns)),
                                        })}
                                    </SplitLink>
                                </Stat>
                            </>
                        )}
                        <Stat
                            icon={Bug}
                            tone="tone-red"
                            value={n(sum(openBugs))}
                            label={t('dashboard.stat.open_bugs')}
                            parts={openBugs}
                        >
                            <SplitLink parts={critical}>
                                {t('dashboard.critical_bugs', {
                                    count: n(sum(critical)),
                                })}
                            </SplitLink>
                        </Stat>
                    </div>
                    {projects.length === 0 ? (
                        <section className="card">
                            <div className="empty">
                                <span
                                    className="stat__icon tone-blue"
                                    aria-hidden="true"
                                >
                                    <FolderKanban />
                                </span>
                                <strong className="text-[var(--text)]">
                                    {t('dashboard.empty_title')}
                                </strong>
                                <span>{t('dashboard.empty_text')}</span>
                            </div>
                        </section>
                    ) : (
                        <div className="grid items-start gap-6 xl:grid-cols-2">
                            <div className="contents xl:grid xl:min-w-0 xl:gap-6">
                                <MyWork
                                    work={work}
                                    mine={split(
                                        (p) => work.tickets_by[p.code],
                                        'tickets/list',
                                        { assignee: 'me', state: 'open' },
                                    )}
                                />
                                <Results projects={projects} />
                                {sees.cases && <RecentRuns runs={runs} />}
                            </div>
                            <div className="contents xl:grid xl:min-w-0 xl:gap-6">
                                <Section
                                    title={t('dashboard.attention')}
                                    test="attention"
                                    order="order-2"
                                    tour="dashboard-attention"
                                >
                                    {waiting.length === 0 ? (
                                        <div className="empty">
                                            {t('dashboard.attention_none')}
                                        </div>
                                    ) : (
                                        <ul className="num-rows">
                                            {waiting.map(
                                                ([key, Icon, parts]) => (
                                                    <li key={key}>
                                                        <span className="flex min-w-0 items-center gap-3">
                                                            <Icon
                                                                className="size-5 shrink-0 text-[var(--muted)]"
                                                                aria-hidden="true"
                                                            />
                                                            {t(
                                                                `dashboard.attention.${key}`,
                                                            )}
                                                        </span>
                                                        <SplitLink
                                                            parts={parts}
                                                            className="num-rows__value"
                                                            test={`attention-${key}`}
                                                        >
                                                            <span className="sr-only">
                                                                {t(
                                                                    `dashboard.attention.${key}`,
                                                                )}
                                                                :{' '}
                                                            </span>
                                                            {n(sum(parts))}
                                                        </SplitLink>
                                                    </li>
                                                ),
                                            )}
                                        </ul>
                                    )}
                                </Section>
                                <Section
                                    title={t('dashboard.bug_months')}
                                    help={t('dashboard.bug_months_help')}
                                    test="bug-months"
                                    order="order-4"
                                    tour="dashboard-charts"
                                >
                                    {months.every(
                                        (m) => m.found + m.closed === 0,
                                    ) ? (
                                        <div className="empty">
                                            {t('dashboard.bug_months_none')}
                                        </div>
                                    ) : (
                                        <MonthChart
                                            wide
                                            months={months}
                                            number={(series, month, count) => (
                                                <SplitLink
                                                    parts={split(
                                                        (p) =>
                                                            p.months.find(
                                                                (m) =>
                                                                    m.month ===
                                                                    month,
                                                            )?.[series],
                                                        'tickets/list',
                                                        {
                                                            type: 'bug',
                                                            defect: 'real',
                                                            [series === 'found'
                                                                ? 'found'
                                                                : 'resolved']:
                                                                month,
                                                        },
                                                    )}
                                                >
                                                    {n(count)}
                                                </SplitLink>
                                            )}
                                        />
                                    )}
                                </Section>
                                {sum(openBugs) > 0 && (
                                    <Section
                                        title={t('dashboard.bug_severity')}
                                        test="bug-severity"
                                        order="order-5"
                                    >
                                        <ul className="num-rows is-bars">
                                            {severities
                                                .filter(
                                                    ({ severity, parts }) =>
                                                        severity !== 'none' ||
                                                        sum(parts) > 0,
                                                )
                                                .map(({ severity, parts }) => (
                                                    <li key={severity}>
                                                        {severity === 'none' ? (
                                                            <span>
                                                                {t(
                                                                    'dashboard.no_severity',
                                                                )}
                                                            </span>
                                                        ) : (
                                                            <SeverityDot
                                                                severity={
                                                                    severity
                                                                }
                                                            />
                                                        )}
                                                        <span aria-hidden="true">
                                                            {sum(parts) > 0 && (
                                                                <span
                                                                    className="num-rows__bar block"
                                                                    style={{
                                                                        width: `${(sum(parts) / widest) * 100}%`,
                                                                    }}
                                                                />
                                                            )}
                                                        </span>
                                                        <SplitLink
                                                            parts={parts}
                                                            className="num-rows__value"
                                                            test={`severity-${severity}`}
                                                        >
                                                            {n(sum(parts))}
                                                        </SplitLink>
                                                    </li>
                                                ))}
                                        </ul>
                                    </Section>
                                )}
                                {milestones.length > 0 && (
                                    <Milestones milestones={milestones} />
                                )}
                            </div>
                        </div>
                    )}
                </div>
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'nav.dashboard',
            href: dashboard(),
        },
    ],
};
