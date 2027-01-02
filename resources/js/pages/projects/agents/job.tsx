import { Head, Link, router } from '@inertiajs/react';
import { toast } from 'sonner';
import {
    CircleAlert,
    Clock,
    ListChecks,
    OctagonX,
    Repeat,
    RotateCcw,
} from 'lucide-react';
import { memo, useEffect, useRef, useState } from 'react';
import CopyKey from '@/components/copy-key';
import { agentName, JobStatusPill, targetUrl } from '@/components/agents/pills';
import { Fact } from '@/components/asset-browser';
import CodeText from '@/components/code-text';
import ConfirmDialog from '@/components/confirm-dialog';
import Heading from '@/components/heading';
import Markdown from '@/components/markdown';
import { OutcomeLegend, ResultBar } from '@/components/runs/pills';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import ProjectLayout from '@/layouts/project-layout';
import { formatDateTime } from '@/lib/audit';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import type { JobDetail, JobEvent, JobFeed } from '@/types/job';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';
import type { RunStats } from '@/types/run';

type Props = {
    project: ProjectSummary;
    can: ProjectAbilities;
    job: JobDetail;
    stats: RunStats | null;
    /** job chờ tối đa mấy giờ, nhật ký giữ mấy ngày */
    keeps: { queue_hours: number; event_days: number };
};

const POLL = 3000;

/** Hỏi server định kỳ khi job chưa xong; chỉ lấy các dòng nhật ký chưa có. refresh() để hỏi ngay. */
function useFeed(url: string, initial: Pick<JobFeed, 'job' | 'stats'>) {
    const [live, setLive] = useState(initial);
    const [events, setEvents] = useState<JobEvent[]>([]);
    const [ready, setReady] = useState(false);
    const [failed, setFailed] = useState(false);
    const [turn, setTurn] = useState(0);
    const last = useRef(0);

    useEffect(() => {
        const abort = new AbortController();
        let timer: ReturnType<typeof setTimeout>;

        const ask = async () => {
            let wait = POLL;

            try {
                const res = await fetch(`${url}/feed?after=${last.current}`, {
                    headers: { Accept: 'application/json' },
                    signal: abort.signal,
                });

                if (!res.ok) {
                    throw new Error(res.statusText);
                }

                const feed = (await res.json()) as JobFeed;
                setLive({ job: feed.job, stats: feed.stats });
                setFailed(false);

                if (feed.events.length > 0) {
                    last.current = feed.events[feed.events.length - 1].seq;
                    setEvents((now) => [...now, ...feed.events]);
                }

                if (feed.more) {
                    wait = 0;
                } else {
                    setReady(true);

                    if (!['queued', 'running'].includes(feed.job.status)) {
                        return;
                    }
                }
            } catch {
                if (abort.signal.aborted) {
                    return;
                }

                setFailed(true);
                wait = POLL * 3;
            }

            timer = setTimeout(() => void ask(), wait);
        };

        void ask();

        return () => {
            abort.abort();
            clearTimeout(timer);
        };
    }, [url, turn]);

    return {
        ...live,
        events,
        ready,
        failed,
        refresh: () => setTurn((n) => n + 1),
    };
}

function useDuration(job: JobDetail): string | null {
    const t = useT();
    const locale = useLocale();
    const [now, setNow] = useState(() => Date.now());

    useEffect(() => {
        const timer = setInterval(() => setNow(Date.now()), 15_000);

        return () => clearInterval(timer);
    }, []);

    if (job.started_at === null) {
        return null;
    }

    const end = job.finished_at === null ? now : Date.parse(job.finished_at);
    const minutes = Math.floor((end - Date.parse(job.started_at)) / 60_000);

    return minutes < 1
        ? t('jobs.under_minute')
        : t('jobs.minutes', { count: formatNumber(minutes, locale) });
}

/** Lời của agent viết bằng Markdown (người dùng yêu cầu 26-12-2026). Nhớ lại: nhật ký dài, cứ 3 giây lại có dòng mới. */
const AgentText = memo(function AgentText({ text }: { text: string }) {
    return <Markdown rich text={text} className="runlog__text" />;
});

function RunLog({
    events,
    ready,
    failed,
    ended,
    days,
}: {
    events: JobEvent[];
    ready: boolean;
    failed: boolean;
    ended: boolean;
    days: number;
}) {
    const t = useT();
    const locale = useLocale();
    const [follow, setFollow] = useState(!ended);
    const box = useRef<HTMLOListElement>(null);

    useEffect(() => {
        if (follow && box.current) {
            box.current.scrollTop = box.current.scrollHeight;
        }
    }, [follow, events.length]);

    return (
        <section className="card grid gap-4">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <Heading
                    variant="small"
                    title={t('jobs.log')}
                    description={t('jobs.log_note')}
                />
                {!ended && (
                    <label className="check">
                        <Checkbox
                            checked={follow}
                            onCheckedChange={(on) => setFollow(on === true)}
                        />
                        <span>{t('jobs.log_follow')}</span>
                    </label>
                )}
            </div>
            {failed && (
                <p className="callout callout-amber" role="status">
                    <CircleAlert className="i" aria-hidden="true" />
                    {t('jobs.log_failed')}
                </p>
            )}
            {events.length === 0 ? (
                <div className="empty">
                    {t(ready && ended ? 'jobs.log_gone' : 'jobs.log_empty', {
                        days,
                    })}
                </div>
            ) : (
                <ol
                    ref={box}
                    className="runlog"
                    tabIndex={0}
                    aria-label={t('jobs.log')}
                    data-test="job-log"
                >
                    {events.map((e) => (
                        <li key={e.seq} className={`runlog__line is-${e.type}`}>
                            <span className="runlog__meta">
                                <strong>{t(`jobs.type.${e.type}`)}</strong>
                                {e.at && (
                                    <time dateTime={e.at}>
                                        {new Date(e.at).toLocaleTimeString(
                                            locale === 'vi' ? 'vi-VN' : 'en-US',
                                            {
                                                hour: '2-digit',
                                                minute: '2-digit',
                                                second: '2-digit',
                                            },
                                        )}
                                    </time>
                                )}
                            </span>
                            {e.type === 'text' ? (
                                <AgentText text={e.text} />
                            ) : (
                                <span className="runlog__text">{e.text}</span>
                            )}
                        </li>
                    ))}
                </ol>
            )}
        </section>
    );
}

/** Theo dõi một job: trạng thái, tiến độ của lần chạy, nhật ký agent; dừng hoặc chạy tiếp */
function JobView({ project, can, keeps, ...initial }: Props) {
    const t = useT();
    const locale = useLocale();
    const base = `/projects/${project.code}`;
    const url = `${base}/job/${initial.job.key}`;
    const { job, stats, events, ready, failed, refresh } = useFeed(
        url,
        initial,
    );
    const duration = useDuration(job);
    const [asking, setAsking] = useState(false);
    const [busy, setBusy] = useState(false);
    const left = job.picks ? job.picks.left : (stats?.untested ?? 0);
    const ended = job.status !== 'queued' && job.status !== 'running';
    const post = (path: string, after?: () => void) => {
        setBusy(true);
        router.post(
            `${url}/${path}`,
            {},
            {
                preserveScroll: true,
                onSuccess: after,
                // việc khác đang giữ đúng mục này, runner đã gỡ…: trang không có ô nào để hiện nên báo ngay
                onError: (e) => toast.error(Object.values(e)[0]),
                onFinish: () => setBusy(false),
            },
        );
    };

    return (
        <>
            <Head title={`${job.key} · ${t(`jobs.status.${job.status}`)}`} />
            <ProjectLayout project={project} can={can} back={`${base}/jobs`}>
                <section className="card grid gap-5">
                    <div
                        className="flex flex-wrap items-center gap-x-3 gap-y-2"
                        data-test="job-head"
                    >
                        <CopyKey value={job.key} />
                        <span aria-live="polite">
                            <JobStatusPill
                                status={job.status}
                                cancelling={job.cancelling}
                            />
                        </span>
                    </div>
                    {job.target && (
                        <h2 className="text-2xl font-bold break-words">
                            <Link
                                className="text-link"
                                href={targetUrl(project.code, job.target)}
                            >
                                {job.target.case ?? job.target.key}
                            </Link>{' '}
                            {job.target.name}
                        </h2>
                    )}
                    {job.status === 'queued' && (
                        <p
                            className={`callout ${job.runner_state === 'online' ? 'callout-blue' : 'callout-amber'}`}
                        >
                            <Clock className="i" aria-hidden="true" />
                            <span>
                                <CodeText
                                    text={
                                        job.runner_state === 'online'
                                            ? t('jobs.waiting_online')
                                            : t('jobs.waiting_offline', {
                                                  name: job.runner,
                                                  hours: keeps.queue_hours,
                                              })
                                    }
                                />
                            </span>
                        </p>
                    )}
                    {job.previous && (
                        <p
                            className="callout callout-blue"
                            data-test="job-previous"
                        >
                            <Repeat className="i" aria-hidden="true" />
                            <span>
                                {t('jobs.continues')}{' '}
                                <Link
                                    className="text-link text-link--inline"
                                    href={`${base}/job/${job.previous}`}
                                >
                                    {job.previous}
                                </Link>
                            </span>
                        </p>
                    )}
                    {job.next && (
                        <p
                            className="callout callout-amber"
                            data-test="job-next"
                        >
                            <Repeat className="i" aria-hidden="true" />
                            <span>
                                {t('jobs.moved', {
                                    agent: agentName(job.next.agent),
                                    runner: job.next.runner,
                                })}{' '}
                                <Link
                                    className="text-link text-link--inline"
                                    href={`${base}/job/${job.next.key}`}
                                >
                                    {t('jobs.active_open', {
                                        key: job.next.key,
                                    })}
                                </Link>
                            </span>
                        </p>
                    )}
                    {job.error && !job.next && (
                        <div className="callout callout-red" role="alert">
                            <CircleAlert className="i" aria-hidden="true" />
                            <span className="grid gap-1">
                                <strong>{t(`jobs.error.${job.error}`)}</strong>
                                {job.message && (
                                    <span className="[overflow-wrap:anywhere] whitespace-pre-wrap">
                                        {job.message}
                                    </span>
                                )}
                            </span>
                        </div>
                    )}
                    {job.picks && (
                        <p className="muted" data-test="job-picks">
                            {t('jobs.picks', {
                                done: formatNumber(
                                    job.picks.total - job.picks.left,
                                    locale,
                                ),
                                total: formatNumber(job.picks.total, locale),
                            })}
                        </p>
                    )}
                    {ended && left > 0 && !job.next && (
                        <p className="callout callout-amber">
                            <ListChecks className="i" aria-hidden="true" />
                            <span>
                                {t('jobs.left', {
                                    count: formatNumber(left, locale),
                                })}
                            </span>
                        </p>
                    )}
                    {stats && (
                        <div className="grid gap-2">
                            <ResultBar stats={stats} />
                            <OutcomeLegend stats={stats} />
                        </div>
                    )}
                    <dl className="facts facts-roomy">
                        <Fact label={t('jobs.agent')}>
                            {agentName(job.agent)}
                        </Fact>
                        <Fact label={t('jobs.model')}>
                            {job.model ?? t('jobs.model_default')}
                        </Fact>
                        <Fact label={t('jobs.runner')}>{job.runner}</Fact>
                        <Fact label={t('jobs.workflow')}>
                            <span className="code-inline">/{job.workflow}</span>
                        </Fact>
                        <Fact label={t('jobs.creator')}>
                            {job.creator ?? '-'}
                        </Fact>
                        <Fact label={t('jobs.created_at')}>
                            {formatDateTime(job.created_at, locale)}
                        </Fact>
                        {duration && (
                            <Fact label={t('jobs.duration')}>{duration}</Fact>
                        )}
                        <Fact label={t('jobs.timeout')}>
                            {t('jobs.minutes', { count: job.timeout_minutes })}
                        </Fact>
                        <Fact label={t('jobs.on_limit')}>
                            {t(`jobs.on_limit.${job.on_limit}`)}
                        </Fact>
                        {job.usage?.turns !== undefined && (
                            <Fact label={t('jobs.usage')}>
                                {t('jobs.usage_value', {
                                    turns: formatNumber(
                                        job.usage.turns,
                                        locale,
                                    ),
                                    tokens: formatNumber(
                                        (job.usage.input_tokens ?? 0) +
                                            (job.usage.output_tokens ?? 0),
                                        locale,
                                    ),
                                })}
                            </Fact>
                        )}
                        {Object.entries(job.options).map(([name, value]) => (
                            <Fact key={name} label={t(`jobs.option.${name}`)}>
                                {t(`jobs.option.${name}.${value}`)}
                            </Fact>
                        ))}
                    </dl>
                    <div className="flex flex-wrap gap-3">
                        {job.can.cancel && (
                            <Button
                                variant="ghost-danger"
                                data-test="cancel-job"
                                onClick={() => setAsking(true)}
                            >
                                <OctagonX />
                                {t('jobs.cancel')}
                            </Button>
                        )}
                        <span className="ml-auto flex flex-wrap justify-end gap-3">
                            <Button variant="outline" asChild>
                                <Link
                                    href={`${base}/jobs/activity?job=${job.number}&days=90`}
                                >
                                    {t('jobs.activity_link')}
                                </Link>
                            </Button>
                            {job.can.again && (
                                <Button
                                    data-test="again-job"
                                    disabled={busy}
                                    onClick={() => post('again')}
                                >
                                    <RotateCcw />
                                    {t(
                                        job.target?.type === 'run' && left > 0
                                            ? 'jobs.again'
                                            : 'jobs.again_same',
                                    )}
                                </Button>
                            )}
                        </span>
                    </div>
                </section>
                {job.summary && (
                    <section className="card grid gap-4">
                        <Heading variant="small" title={t('jobs.summary')} />
                        <Markdown rich text={job.summary} />
                    </section>
                )}
                <RunLog
                    events={events}
                    ready={ready}
                    failed={failed}
                    ended={ended}
                    days={keeps.event_days}
                />
                {asking && (
                    <ConfirmDialog
                        title={t('jobs.cancel_title', { key: job.key })}
                        description={t('jobs.cancel_help')}
                        confirm={t('jobs.cancel')}
                        onClose={() => setAsking(false)}
                        onConfirm={() => {
                            setAsking(false);
                            post('cancel', refresh);
                        }}
                    />
                )}
            </ProjectLayout>
        </>
    );
}

/** "Chạy tiếp" mở job mới trên cùng trang: bắt đầu lại nhật ký từ đầu */
export default function JobShow(props: Props) {
    return <JobView key={props.job.id} {...props} />;
}

JobShow.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
