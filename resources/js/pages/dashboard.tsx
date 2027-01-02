import { formatDateTime } from '@/lib/audit';
import { Head, Link, usePage } from '@inertiajs/react';
import {
    Bot,
    Bug,
    CalendarClock,
    CalendarDays,
    ChartBarStacked,
    ChartColumn,
    ChartColumnStacked,
    ChartLine,
    CircleDashed,
    CircleHelp,
    CircleX,
    FileText,
    FileWarning,
    FolderKanban,
    Gauge,
    History,
    Hourglass,
    Flag,
    Info,
    LayoutDashboard,
    ListChecks,
    ListTodo,
    Percent,
    Play,
    Shapes,
    SignalHigh,
    TrendingUp,
    TriangleAlert,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { Fragment, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import DashboardCalendar from '@/components/dashboard/calendar';
import { PassTrend, RunResults } from '@/components/dashboard/charts';
import LayoutEditor, { gridOf } from '@/components/dashboard/layout-editor';
import { BarRow, Section, Shares } from '@/components/dashboard/section';
import type {
    StatInfo,
    WidgetInfo,
} from '@/components/dashboard/layout-editor';
import Heading from '@/components/heading';
import NumberLink from '@/components/number-link';
import { RecommendationPill } from '@/components/plans/pills';
import MonthChart from '@/components/reports/month-chart';
import {
    OutcomeIcon,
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
    useTicketType,
} from '@/components/tickets/pills';
import { PriorityIcon } from '@/components/asset-pills';
import { ticketUrl } from '@/components/tickets/ticket-card';
import { Button } from '@/components/ui/button';
import { usePreferences } from '@/hooks/use-preferences';
import { useStored } from '@/hooks/use-stored';
import {
    COLUMNS,
    DEFAULT_LAYOUT,
    readLayout,
    sameLayout,
    stackOrder,
} from '@/lib/dashboard-layout';
import type { DashboardLayout, StatId, WidgetId } from '@/lib/dashboard-layout';
import { formatDate, formatNumber, useLocale, useT } from '@/lib/i18n';
import { listUrl } from '@/lib/list-url';
import { percent } from '@/lib/percent';
import { dashboard } from '@/routes';
import type { Level } from '@/types/asset';
import type { Milestone, MilestoneSummary } from '@/types/plan';
import type { TrendReport } from '@/types/report';
import { OUTCOMES, SEVERITIES } from '@/types/run';
import type { RunStats } from '@/types/run';
import { PRIORITIES } from '@/types/ticket';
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
    modules: { prefix: string; name: string; counts: RunStats }[];
    /** Ticket chưa xong */
    tickets: {
        type: { key: TicketType; info: TypeInfo | null; count: number }[];
        priority: Partial<Record<Level, number>>;
    };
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

/** Icon và tên loại ticket, không nền: đứng trong cột nhãn hẹp của biểu đồ thanh */
function TypeName({ type, info }: { type: TicketType; info: TypeInfo | null }) {
    const { name, ink, Icon } = useTicketType()(type, info);

    return (
        <span className="flex items-center gap-2">
            <Icon
                className="size-4 shrink-0"
                style={{ color: ink }}
                aria-hidden="true"
            />
            <span className="min-w-0">{name}</span>
        </span>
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
        <Section title={t('dashboard.recent_runs')} test="recent-runs">
            {runs.length === 0 ? (
                <div className="empty">{t('runs.empty')}</div>
            ) : (
                <ul className="grid gap-5">
                    {runs.map((r) => {
                        const url = `/projects/${r.project}/run/${r.key}`;

                        return (
                            <li key={r.key} className="grid gap-2">
                                <span className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                    <Link className="code-chip" href={url}>
                                        {r.key}
                                    </Link>
                                    <RunStatusPill status={r.status} />
                                    {r.date && (
                                        <span className="text-[var(--muted)]">
                                            {formatDateTime(r.date, locale)}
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
        <Section title={t('dashboard.milestones')} test="milestones">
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
    const { preferences, update } = usePreferences();
    const [editing, setEditing] = useState(false);
    const customize = useRef<HTMLButtonElement>(null);
    const layout = readLayout(preferences.dashboard);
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

    /** Module có test case đang Fail hoặc Blocked, nhiều nhất trước */
    const weakest = projects
        .flatMap((p) => p.modules.map((m) => ({ ...m, project: p.code })))
        .filter((m) => m.counts.fail + m.counts.blocked > 0)
        .sort(
            (a, b) =>
                b.counts.fail - a.counts.fail ||
                b.counts.blocked - a.counts.blocked,
        )
        .slice(0, 6);

    // loại dự án tự thêm có thể trùng khoá giữa hai dự án mà khác tên: gộp theo khoá và tên
    const ticketTypes = [
        ...new Map(
            projects
                .flatMap((p) => p.tickets.type)
                .map((x) => [`${x.key}|${x.info?.name ?? ''}`, x]),
        ).values(),
    ]
        .map(({ key, info }) => ({
            key,
            info,
            parts: split(
                (p) =>
                    p.tickets.type.find(
                        (x) => x.key === key && x.info?.name === info?.name,
                    )?.count,
                'tickets/list',
                { type: key, state: 'open' },
            ),
        }))
        .sort((a, b) => sum(b.parts) - sum(a.parts));
    const priorities = PRIORITIES.map((level) => ({
        level,
        parts: split((p) => p.tickets.priority[level], 'tickets/list', {
            priority: level,
            state: 'open',
        }),
    }));

    // mọi dự án cùng một dãy tháng, nên cộng theo vị trí
    const months = (projects[0]?.months ?? []).map(({ month }, i) => ({
        month,
        found: projects.reduce((s, p) => s + p.months[i].found, 0),
        closed: projects.reduce((s, p) => s + p.months[i].closed, 0),
    }));

    /** Thẻ và widget vai trò của người dùng xem được; phần không xem được thì trang và màn sắp xếp đều không có */
    const statInfo: Partial<Record<StatId, StatInfo>> = {
        projects: {
            icon: FolderKanban,
            tone: 'tone-blue',
            label: t('dashboard.stat.projects'),
        },
        covered: sees.requirements
            ? {
                  icon: FileText,
                  tone: 'tone-indigo',
                  label: t('dashboard.stat.covered'),
              }
            : undefined,
        test_cases: sees.cases
            ? {
                  icon: ListChecks,
                  tone: 'tone-teal',
                  label: t('dashboard.stat.test_cases'),
              }
            : undefined,
        automated: sees.cases
            ? {
                  icon: Bot,
                  tone: 'tone-purple',
                  label: t('dashboard.stat.automated'),
              }
            : undefined,
        pass_rate: sees.cases
            ? {
                  icon: Percent,
                  tone: 'tone-green',
                  label: t('dashboard.stat.pass_rate'),
              }
            : undefined,
        untested: sees.cases
            ? {
                  icon: CircleDashed,
                  tone: 'tone-orange',
                  label: t('dashboard.stat.untested'),
              }
            : undefined,
        runs: sees.cases
            ? { icon: Play, tone: 'tone-sky', label: t('dashboard.stat.runs') }
            : undefined,
        open_bugs: {
            icon: Bug,
            tone: 'tone-red',
            label: t('dashboard.stat.open_bugs'),
        },
    };
    const card = (id: StatId) => statInfo[id] as StatInfo;
    const statNodes: Record<StatId, ReactNode> = {
        projects: (
            <Stat
                {...card('projects')}
                value={n(projects.length)}
                href="/projects"
            />
        ),
        covered: (
            <Stat
                {...card('covered')}
                value={`${n(sum(covered))} / ${n(requirements)}`}
                parts={covered}
            >
                {t('dashboard.percent', {
                    percent: percent(sum(covered), requirements),
                })}
            </Stat>
        ),
        test_cases: (
            <Stat {...card('test_cases')} value={n(sum(cases))} parts={cases} />
        ),
        automated: (
            <Stat
                {...card('automated')}
                value={n(sum(automated))}
                parts={automated}
            >
                {t('dashboard.of_cases', {
                    percent: percent(sum(automated), sum(cases)),
                })}
            </Stat>
        ),
        pass_rate: (
            <Stat
                {...card('pass_rate')}
                value={
                    counted === 0 ? '-' : `${percent(sum(passed), counted)}%`
                }
                parts={passed}
            >
                <SplitLink parts={ran}>
                    {t('dashboard.ran', {
                        ran: n(sum(ran)),
                        total: n(sum(cases)),
                    })}
                </SplitLink>
            </Stat>
        ),
        untested: (
            <Stat
                {...card('untested')}
                value={n(sum(untested))}
                parts={untested}
            >
                {t('dashboard.of_cases', {
                    percent: percent(sum(untested), sum(cases)),
                })}
            </Stat>
        ),
        runs: (
            <Stat {...card('runs')} value={n(sum(openRuns))} parts={openRuns}>
                <SplitLink parts={doneRuns}>
                    {t('dashboard.done_runs', {
                        count: n(sum(doneRuns)),
                    })}
                </SplitLink>
            </Stat>
        ),
        open_bugs: (
            <Stat
                {...card('open_bugs')}
                value={n(sum(openBugs))}
                parts={openBugs}
            >
                <SplitLink parts={critical}>
                    {t('dashboard.critical_bugs', {
                        count: n(sum(critical)),
                    })}
                </SplitLink>
            </Stat>
        ),
    };
    const statIds = layout.stats.filter(
        (id) => statInfo[id] && !layout.stats_hidden.includes(id),
    );
    const noData = t('dashboard.layout.no_data');
    const widgetInfo: Partial<Record<WidgetId, WidgetInfo>> = {
        stats: { icon: Gauge, title: t('dashboard.stats') },
        'my-work': { icon: ListTodo, title: t('dashboard.my_work') },
        attention: { icon: TriangleAlert, title: t('dashboard.attention') },
        'by-project': { icon: TrendingUp, title: t('dashboard.by_project') },
        'bug-months': { icon: ChartColumn, title: t('dashboard.bug_months') },
        calendar: {
            icon: CalendarDays,
            title: t('dashboard.calendar'),
        },
        'ticket-types': {
            icon: Shapes,
            title: t('dashboard.ticket_types'),
        },
        'ticket-priority': {
            icon: SignalHigh,
            title: t('dashboard.ticket_priority'),
        },
        'bug-severity': {
            icon: Bug,
            title: t('dashboard.bug_severity'),
            note: sum(openBugs) > 0 ? undefined : noData,
        },
        ...(sees.cases && {
            'recent-runs': { icon: History, title: t('dashboard.recent_runs') },
            milestones: {
                icon: Flag,
                title: t('dashboard.milestones'),
                note: milestones.length > 0 ? undefined : noData,
            },
            results: { icon: ListChecks, title: t('dashboard.results') },
            'run-results': {
                icon: ChartColumnStacked,
                title: t('dashboard.run_results'),
            },
            'pass-trend': { icon: ChartLine, title: t('dashboard.pass_trend') },
            modules: { icon: ChartBarStacked, title: t('dashboard.modules') },
            automation: { icon: Bot, title: t('dashboard.automation') },
        }),
        ...(sees.requirements && {
            coverage: { icon: FileText, title: t('dashboard.coverage') },
        }),
    };
    /** null: không có gì để hiện */
    const widgets: Record<WidgetId, () => ReactNode> = {
        stats: () =>
            statIds.length > 0 && (
                <div className="stats" data-tour="dashboard-stats">
                    {statIds.map((id) => (
                        <Fragment key={id}>{statNodes[id]}</Fragment>
                    ))}
                </div>
            ),
        'my-work': () => (
            <MyWork
                work={work}
                mine={split((p) => work.tickets_by[p.code], 'tickets/list', {
                    assignee: 'me',
                    state: 'open',
                })}
            />
        ),
        'by-project': () => <Results projects={projects} />,
        'recent-runs': () => <RecentRuns runs={runs} />,
        attention: () => (
            <Section
                title={t('dashboard.attention')}
                test="attention"
                tour="dashboard-attention"
            >
                {waiting.length === 0 ? (
                    <div className="empty">{t('dashboard.attention_none')}</div>
                ) : (
                    <ul className="num-rows">
                        {waiting.map(([key, Icon, parts]) => (
                            <li key={key}>
                                <span className="flex min-w-0 items-center gap-3">
                                    <Icon
                                        className="size-5 shrink-0 text-[var(--muted)]"
                                        aria-hidden="true"
                                    />
                                    {t(`dashboard.attention.${key}`)}
                                </span>
                                <SplitLink
                                    parts={parts}
                                    className="num-rows__value"
                                    test={`attention-${key}`}
                                >
                                    <span className="sr-only">
                                        {t(`dashboard.attention.${key}`)}:{' '}
                                    </span>
                                    {n(sum(parts))}
                                </SplitLink>
                            </li>
                        ))}
                    </ul>
                )}
            </Section>
        ),
        'bug-months': () => (
            <Section
                title={t('dashboard.bug_months')}
                help={t('dashboard.bug_months_help')}
                test="bug-months"
                tour="dashboard-charts"
            >
                {months.every((m) => m.found + m.closed === 0) ? (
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
                                            (m) => m.month === month,
                                        )?.[series],
                                    'tickets/list',
                                    {
                                        type: 'bug',
                                        defect: 'real',
                                        [series === 'found'
                                            ? 'found'
                                            : 'resolved']: month,
                                    },
                                )}
                            >
                                {n(count)}
                            </SplitLink>
                        )}
                    />
                )}
            </Section>
        ),
        'bug-severity': () =>
            sum(openBugs) > 0 && (
                <Section
                    title={t('dashboard.bug_severity')}
                    test="bug-severity"
                >
                    <ul className="num-rows is-bars">
                        {severities
                            .filter(
                                ({ severity, parts }) =>
                                    severity !== 'none' || sum(parts) > 0,
                            )
                            .map(({ severity, parts }) => (
                                <li key={severity}>
                                    {severity === 'none' ? (
                                        <span>
                                            {t('dashboard.no_severity')}
                                        </span>
                                    ) : (
                                        <SeverityDot severity={severity} />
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
            ),
        milestones: () =>
            milestones.length > 0 && <Milestones milestones={milestones} />,
        calendar: () => <DashboardCalendar />,
        'run-results': () => <RunResults />,
        'pass-trend': () => <PassTrend />,
        modules: () => (
            <Section
                title={t('dashboard.modules')}
                help={t('dashboard.modules_help')}
                test="modules"
            >
                {weakest.length === 0 ? (
                    <div className="empty">{t('dashboard.modules_none')}</div>
                ) : (
                    <ul className="grid gap-5">
                        {weakest.map((m) => (
                            <li
                                key={`${m.project}.${m.prefix}`}
                                className="grid gap-2"
                            >
                                <span className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                    <span className="code-chip">
                                        {m.project}
                                    </span>
                                    <Link
                                        className="text-link"
                                        href={listUrl(
                                            `/projects/${m.project}/test-cases`,
                                            { module: m.prefix },
                                        )}
                                    >
                                        {m.name}
                                    </Link>
                                </span>
                                <ResultBar stats={m.counts} />
                                <OutcomeLegend
                                    stats={m.counts}
                                    href={(outcome) =>
                                        listUrl(
                                            `/projects/${m.project}/test-cases`,
                                            {
                                                module: m.prefix,
                                                result: outcome,
                                            },
                                        )
                                    }
                                />
                            </li>
                        ))}
                    </ul>
                )}
            </Section>
        ),
        'ticket-types': () => (
            <Section title={t('dashboard.ticket_types')} test="ticket-types">
                {ticketTypes.length === 0 ? (
                    <div className="empty">{t('dashboard.no_tickets')}</div>
                ) : (
                    <ul className="num-rows is-bars">
                        {ticketTypes.map(({ key, info, parts }) => (
                            <BarRow
                                key={key}
                                share={
                                    (sum(parts) /
                                        Math.max(
                                            ...ticketTypes.map((x) =>
                                                sum(x.parts),
                                            ),
                                        )) *
                                    100
                                }
                                label={<TypeName type={key} info={info} />}
                            >
                                <SplitLink
                                    parts={parts}
                                    className="num-rows__value"
                                    test={`ticket-type-${key}`}
                                >
                                    {n(sum(parts))}
                                </SplitLink>
                            </BarRow>
                        ))}
                    </ul>
                )}
            </Section>
        ),
        'ticket-priority': () => (
            <Section
                title={t('dashboard.ticket_priority')}
                test="ticket-priority"
            >
                {priorities.every((x) => sum(x.parts) === 0) ? (
                    <div className="empty">{t('dashboard.no_tickets')}</div>
                ) : (
                    <ul className="num-rows is-bars">
                        {priorities.map(({ level, parts }) => (
                            <BarRow
                                key={level}
                                share={
                                    (sum(parts) /
                                        Math.max(
                                            1,
                                            ...priorities.map((x) =>
                                                sum(x.parts),
                                            ),
                                        )) *
                                    100
                                }
                                label={
                                    <span className="flex items-center gap-2">
                                        <PriorityIcon level={level} />
                                        {t(`assets.level.${level}`)}
                                    </span>
                                }
                            >
                                <SplitLink
                                    parts={parts}
                                    className="num-rows__value"
                                    test={`ticket-priority-${level}`}
                                >
                                    {n(sum(parts))}
                                </SplitLink>
                            </BarRow>
                        ))}
                    </ul>
                )}
            </Section>
        ),
        results: () => (
            <Section
                title={t('dashboard.results')}
                help={t('dashboard.by_module_help')}
                test="results"
            >
                {sum(cases) === 0 ? (
                    <div className="empty">{t('assets.empty_test_cases')}</div>
                ) : (
                    <ul className="num-rows is-bars">
                        {([...OUTCOMES, 'untested'] as const).map((o) => {
                            const parts = result(o);

                            return (
                                <BarRow
                                    key={o}
                                    share={percent(sum(parts), sum(cases))}
                                    label={
                                        <span className="flex items-center gap-2">
                                            <OutcomeIcon
                                                result={
                                                    o === 'untested' ? null : o
                                                }
                                            />
                                            {t(`runs.outcome.${o}`)}
                                        </span>
                                    }
                                >
                                    <SplitLink
                                        parts={parts}
                                        className="num-rows__value"
                                        test={`results-${o}`}
                                    >
                                        {n(sum(parts))}
                                    </SplitLink>
                                </BarRow>
                            );
                        })}
                    </ul>
                )}
            </Section>
        ),
        coverage: () => (
            <Shares
                title={t('dashboard.coverage')}
                help={t('dashboard.about.coverage')}
                test="coverage"
                empty={t('dashboard.no_requirements')}
                rows={projects.flatMap((p) =>
                    p.coverage && p.coverage.total > 0
                        ? [
                              {
                                  code: p.code,
                                  name: p.name,
                                  part: p.coverage.covered,
                                  total: p.coverage.total,
                                  href: `/projects/${p.code}/requirements?covered=yes`,
                              },
                          ]
                        : [],
                )}
            />
        ),
        automation: () => (
            <Shares
                title={t('dashboard.automation')}
                help={t('dashboard.about.automation')}
                test="automation"
                empty={t('assets.empty_test_cases')}
                rows={projects.flatMap((p) =>
                    p.cases && p.cases.total > 0
                        ? [
                              {
                                  code: p.code,
                                  name: p.name,
                                  part: p.automated ?? 0,
                                  total: p.cases.total,
                                  href: `/projects/${p.code}/automation/cases?kind=automated`,
                              },
                          ]
                        : [],
                )}
            />
        ),
    };
    /** Hàng và ô trống thì bỏ; các ô còn lại của hàng tự giãn ra */
    const rows = layout.rows.flatMap((r) => {
        const cells = r.cells
            .map((ids, i) => ({
                weight: COLUMNS[r.columns][i],
                items: ids.flatMap((id) => {
                    const node = widgetInfo[id] && widgets[id]();

                    return node ? [{ id, node }] : [];
                }),
            }))
            .filter((c) => c.items.length > 0);

        return cells.length > 0 ? [cells] : [];
    });

    const finish = (next?: DashboardLayout) => {
        if (next && !sameLayout(next, layout)) {
            update({
                dashboard: sameLayout(next, DEFAULT_LAYOUT) ? null : next,
            });
        }

        setEditing(false);
        window.scrollTo({ top: 0 });
        requestAnimationFrame(() =>
            customize.current?.focus({ preventScroll: true }),
        );
    };

    return (
        <>
            <Head title={t('nav.dashboard')} />
            <div className="p-4 md:p-6">
                <Heading
                    title={
                        editing
                            ? t('dashboard.layout.title')
                            : t('dashboard.greeting', { name: auth.user.name })
                    }
                    description={
                        editing ? undefined : t('dashboard.description')
                    }
                    action={
                        projects.length > 0 &&
                        !editing && (
                            <Button
                                ref={customize}
                                variant="neutral"
                                onClick={() => setEditing(true)}
                                data-test="customize"
                                data-tour="dashboard-customize"
                            >
                                <LayoutDashboard aria-hidden="true" />
                                {t('dashboard.layout.customize')}
                            </Button>
                        )
                    }
                />
                {editing ? (
                    <LayoutEditor
                        layout={layout}
                        widgets={widgetInfo}
                        stats={statInfo}
                        onSave={finish}
                        onCancel={() => finish()}
                    />
                ) : (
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

                        {projects.length === 0 ? (
                            <>
                                {widgets.stats()}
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
                                        <span>
                                            {t(
                                                auth.user.is_admin
                                                    ? 'dashboard.empty_text'
                                                    : 'projects.empty_member',
                                            )}
                                        </span>
                                    </div>
                                </section>
                            </>
                        ) : (
                            <>
                                <div className="dash">
                                    <div className="dash__rows">
                                        {rows.map((cells, r) => (
                                            <div
                                                key={r}
                                                className="dash-grid"
                                                data-n={cells.length}
                                                style={gridOf(
                                                    cells.map((c) => c.weight),
                                                )}
                                                data-test={`dash-row-${r + 1}`}
                                            >
                                                {cells.map((cell, c) => (
                                                    <div
                                                        key={c}
                                                        className="dash-col"
                                                    >
                                                        {cell.items.map(
                                                            (
                                                                { id, node },
                                                                i,
                                                            ) => (
                                                                <div
                                                                    key={id}
                                                                    className="min-w-0"
                                                                    style={{
                                                                        order: stackOrder(
                                                                            c,
                                                                            i,
                                                                            cells.length,
                                                                        ),
                                                                    }}
                                                                >
                                                                    {node}
                                                                </div>
                                                            ),
                                                        )}
                                                    </div>
                                                ))}
                                            </div>
                                        ))}
                                    </div>
                                </div>
                                {rows.length === 0 && (
                                    <section className="card">
                                        <div className="empty">
                                            {t('dashboard.layout.all_hidden')}
                                        </div>
                                    </section>
                                )}
                            </>
                        )}
                    </div>
                )}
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
