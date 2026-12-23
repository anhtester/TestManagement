import { Head, Link, usePage } from '@inertiajs/react';
import { Bug, FolderKanban, Info, ListChecks, Play } from 'lucide-react';
import NumberLink from '@/components/number-link';
import Heading from '@/components/heading';
import { OutcomeLegend, ResultBar } from '@/components/runs/pills';
import { Stat } from '@/components/runs/progress';
import {
    DueDate,
    TicketStatusPill,
    TypePill,
} from '@/components/tickets/pills';
import { ticketUrl } from '@/components/tickets/ticket-card';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { useStored } from '@/hooks/use-stored';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import { dashboard } from '@/routes';
import type { RunStats } from '@/types/run';
import type { StatusInfo, TicketStatus, TicketType } from '@/types/ticket';

type ProjectRow = {
    code: string;
    name: string;
    /** null: vai trò không được xem test case của dự án này */
    cases: RunStats | null;
    open_runs: number | null;
    open_bugs: number;
};

type Work = {
    runs: {
        project: string;
        number: number;
        key: string;
        name: string | null;
        count: number;
    }[];
    tickets_total: number;
    tickets: {
        project: string;
        number: number;
        key: string;
        type: TicketType;
        title: string | null;
        status: TicketStatus;
        status_info: StatusInfo | null;
        due_date: string | null;
    }[];
};

/** Tổng quan: số liệu các dự án tôi vào được, và việc đang chờ tôi */
export default function Dashboard({
    projects,
    work,
    cron,
}: {
    projects: ProjectRow[];
    work: Work;
    /** Chỉ Admin, khi máy chủ chưa có cron: việc nền chỉ chạy lúc có người mở hệ thống */
    cron: boolean;
}) {
    const t = useT();
    const [hidden, setHidden] = useStored('cron-reminder-hidden');
    const locale = useLocale();
    const { auth } = usePage().props;
    const sum = (pick: (p: ProjectRow) => number) =>
        formatNumber(
            projects.reduce((total, p) => total + pick(p), 0),
            locale,
        );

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
                            value={formatNumber(projects.length, locale)}
                            label={t('dashboard.stat.projects')}
                            href="/projects"
                        />
                        <Stat
                            icon={ListChecks}
                            tone="tone-teal"
                            value={sum((p) => p.cases?.total ?? 0)}
                            label={t('dashboard.stat.test_cases')}
                        />
                        <Stat
                            icon={Play}
                            tone="tone-green"
                            value={sum((p) => p.open_runs ?? 0)}
                            label={t('dashboard.stat.runs')}
                        />
                        <Stat
                            icon={Bug}
                            tone="tone-red"
                            value={sum((p) => p.open_bugs)}
                            label={t('dashboard.stat.open_bugs')}
                        />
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
                            <section
                                className="card grid gap-5"
                                data-test="my-work"
                                data-tour="dashboard-work"
                            >
                                <h3>{t('dashboard.my_work')}</h3>
                                {work.runs.length === 0 &&
                                work.tickets.length === 0 ? (
                                    <div className="empty">
                                        {t('dashboard.no_work')}
                                    </div>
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
                                                            href={`/projects/${r.project}/run/${r.project}-R${r.number}`}
                                                        >
                                                            {r.key}
                                                        </Link>
                                                        <span className="min-w-0 flex-1 basis-[200px] break-words">
                                                            {r.name}
                                                        </span>
                                                        <span className="text-[var(--muted)]">
                                                            {t(
                                                                'dashboard.to_run',
                                                                {
                                                                    count: r.count,
                                                                },
                                                            )}
                                                        </span>
                                                    </li>
                                                ))}
                                            </ul>
                                        )}
                                        <ul className="grid gap-3">
                                            {work.tickets.map((w) => (
                                                <li
                                                    key={w.key}
                                                    className="flex flex-wrap items-center gap-x-3 gap-y-1"
                                                >
                                                    <TypePill type={w.type} />
                                                    <Link
                                                        className="text-link font-mono"
                                                        href={ticketUrl(
                                                            w.project,
                                                            w.number,
                                                        )}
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
                                        {work.tickets_total >
                                            work.tickets.length && (
                                            <p className="muted">
                                                {t('dashboard.more_tickets', {
                                                    count:
                                                        work.tickets_total -
                                                        work.tickets.length,
                                                })}
                                            </p>
                                        )}
                                    </>
                                )}
                            </section>
                            <section className="card grid gap-5">
                                <h3>{t('dashboard.by_project')}</h3>
                                <ul className="grid gap-5">
                                    {projects.map((p) => (
                                        <li key={p.code} className="grid gap-2">
                                            <span className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                                <span className="code-chip">
                                                    {p.code}
                                                </span>
                                                <Link
                                                    className="text-link"
                                                    href={`/projects/${p.code}`}
                                                >
                                                    {p.name}
                                                </Link>
                                                <NumberLink
                                                    href={`/projects/${p.code}/tickets/list?type=bug&state=open`}
                                                    className="ml-auto text-[var(--muted)]"
                                                >
                                                    {t('dashboard.bugs', {
                                                        count: p.open_bugs,
                                                    })}
                                                </NumberLink>
                                            </span>
                                            {p.cases &&
                                                (p.cases.total > 0 ? (
                                                    <>
                                                        <ResultBar
                                                            stats={p.cases}
                                                        />
                                                        <OutcomeLegend
                                                            stats={p.cases}
                                                            href={(result) =>
                                                                `/projects/${p.code}/test-cases?result=${result}`
                                                            }
                                                        />
                                                    </>
                                                ) : (
                                                    <span className="text-[var(--muted)]">
                                                        {t(
                                                            'assets.empty_test_cases',
                                                        )}
                                                    </span>
                                                ))}
                                        </li>
                                    ))}
                                </ul>
                            </section>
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
