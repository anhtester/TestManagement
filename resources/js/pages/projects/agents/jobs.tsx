import { Head, Link, router, usePoll } from '@inertiajs/react';
import { Bot } from 'lucide-react';
import { useEffect } from 'react';
import AgentTabs from '@/components/agents/agent-tabs';
import { agentName, JobStatusPill, targetUrl } from '@/components/agents/pills';
import ColumnMenu from '@/components/column-menu';
import DataTable from '@/components/data-table';
import FilterBar from '@/components/filter-bar';
import FilterSelect from '@/components/filter-select';
import Heading from '@/components/heading';
import Pager from '@/components/pager';
import type { Paginated } from '@/components/pager';
import { OutcomeLegend, ResultBar } from '@/components/runs/pills';
import { Button } from '@/components/ui/button';
import { useColumns } from '@/hooks/use-columns';
import { useSort } from '@/hooks/use-sort';
import ProjectLayout from '@/layouts/project-layout';
import { formatDateTime } from '@/lib/audit';
import { useLocale, useT } from '@/lib/i18n';
import type { Job, JobStatus } from '@/types/job';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';
import type { RunStats } from '@/types/run';

type Filters = Record<'status' | 'agent', string>;

/** Danh sách job giao cho agent */
export default function JobIndex({
    project,
    can,
    filters,
    agents,
    statuses,
    jobs,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    filters: Filters;
    agents: string[];
    statuses: JobStatus[];
    jobs: Paginated<Job & { stats: RunStats | null }>;
}) {
    const t = useT();
    const locale = useLocale();
    const base = `/projects/${project.code}`;
    const filtered = filters.status !== '' || filters.agent !== '';
    const active = jobs.data.some(
        (j) => j.status === 'queued' || j.status === 'running',
    );
    const { start, stop } = usePoll(
        10_000,
        { only: ['jobs'] },
        { autoStart: false },
    );
    // chỉ hỏi lại khi còn job đang chờ hoặc đang chạy
    useEffect(() => {
        if (active) {
            start();
        }

        return stop;
    }, [active, start, stop]);

    const sort = useSort();
    const apply = (next: Partial<Filters>) =>
        router.get(
            `${base}/jobs`,
            Object.fromEntries(
                Object.entries({ ...filters, ...sort.params, ...next }).filter(
                    ([, v]) => v,
                ),
            ),
            { preserveState: true, preserveScroll: true, replace: true },
        );

    const columns = useColumns<Job & { stats: RunStats | null }>('jobs', [
        {
            id: 'job',
            sort: true,
            sortFirst: 'desc',
            label: t('jobs.job'),
            cell: (job) => (
                <>
                    <Link
                        className="text-link font-mono"
                        href={`${base}/job/${job.key}`}
                        data-test={`job-${job.number}`}
                    >
                        {job.key}
                    </Link>
                    {job.target && (
                        <Link
                            className="text-link mt-1 block"
                            href={targetUrl(project.code, job.target)}
                        >
                            {job.target.type === 'run'
                                ? job.target.name
                                : `${job.target.key} · ${job.target.name ?? ''}`}
                        </Link>
                    )}
                </>
            ),
        },
        {
            id: 'status',
            sort: true,
            label: t('audit.field.status'),
            cell: (job) => <JobStatusPill status={job.status} />,
        },
        {
            id: 'progress',
            label: t('jobs.progress'),
            headClass: 'w-[32%]',
            cell: (job) =>
                job.stats && (
                    <span className="grid gap-2">
                        <ResultBar stats={job.stats} />
                        <OutcomeLegend stats={job.stats} />
                    </span>
                ),
        },
        {
            id: 'agent',
            sort: true,
            label: t('jobs.agent'),
            cell: (job) => (
                <>
                    <span className="block">{agentName(job.agent)}</span>
                    <span className="block text-[var(--muted)]">
                        {job.runner}
                    </span>
                </>
            ),
        },
        {
            id: 'created',
            sort: true,
            sortFirst: 'desc',
            label: t('jobs.created_at'),
            cell: (job) => (
                <>
                    <span className="block whitespace-nowrap">
                        {formatDateTime(job.created_at, locale)}
                    </span>
                    <span className="block text-[var(--muted)]">
                        {job.creator ?? '-'}
                    </span>
                </>
            ),
        },
    ]);

    return (
        <>
            <Head title={`${t('jobs.title')} · ${project.code}`} />
            <ProjectLayout project={project} can={can}>
                <AgentTabs project={project.code} can={can} />
                <section className="card grid gap-5">
                    <Heading
                        variant="small"
                        title={t('jobs.title')}
                        description={t('jobs.help')}
                    />
                    {(filtered || jobs.total > 0) && (
                        <FilterBar
                            id="jobs"
                            active={
                                [filters.status, filters.agent].filter(Boolean)
                                    .length
                            }
                            onClear={
                                filtered
                                    ? () => apply({ status: '', agent: '' })
                                    : undefined
                            }
                            end={<ColumnMenu columns={columns} />}
                        >
                            <FilterSelect
                                id="job-status"
                                label={t('audit.field.status')}
                                value={filters.status}
                                options={statuses.map((value) => ({
                                    value,
                                    label: t(`jobs.status.${value}`),
                                }))}
                                onChange={(status) => apply({ status })}
                            />
                            <FilterSelect
                                id="job-agent"
                                label={t('jobs.agent')}
                                value={filters.agent}
                                options={agents.map((value) => ({
                                    value,
                                    label: agentName(value),
                                }))}
                                onChange={(agent) => apply({ agent })}
                            />
                        </FilterBar>
                    )}
                    {jobs.data.length === 0 && filtered ? (
                        <div className="empty">{t('common.no_results')}</div>
                    ) : jobs.data.length === 0 ? (
                        <div className="empty">
                            <span
                                className="stat__icon tone-indigo"
                                aria-hidden="true"
                            >
                                <Bot />
                            </span>
                            <strong className="text-[var(--text)]">
                                {t('jobs.empty')}
                            </strong>
                            {can.runJobs && (
                                <>
                                    <span>{t('jobs.empty_help')}</span>
                                    <Button asChild>
                                        <Link href={`${base}/runs`}>
                                            {t('jobs.open_runs')}
                                        </Link>
                                    </Button>
                                </>
                            )}
                        </div>
                    ) : (
                        <DataTable
                            columns={columns}
                            rows={jobs.data}
                            minWidth={980}
                        />
                    )}
                    <Pager page={jobs} />
                </section>
            </ProjectLayout>
        </>
    );
}

JobIndex.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
