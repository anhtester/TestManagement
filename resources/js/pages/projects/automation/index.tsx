import { Head, Link } from '@inertiajs/react';
import { Bot, ChartPie, GitBranch, TriangleAlert } from 'lucide-react';
import { PlatformLabel, platformIcon } from '@/components/asset-pills';
import ConnectCi from '@/components/automation/connect-ci';
import { formatDuration } from '@/components/automation/pills';
import UploadReport from '@/components/automation/upload-report';
import CodeText from '@/components/code-text';
import ColumnMenu from '@/components/column-menu';
import DataTable from '@/components/data-table';
import FilterBar from '@/components/filter-bar';
import FilterSelect from '@/components/filter-select';
import Pager from '@/components/pager';
import type { Paginated } from '@/components/pager';
import { OutcomeLegend, ResultBar } from '@/components/runs/pills';
import SubTabs from '@/components/sub-tabs';
import TextLink from '@/components/text-link';
import { useColumns } from '@/hooks/use-columns';
import { useFilters } from '@/hooks/use-filters';
import ProjectLayout from '@/layouts/project-layout';
import { formatDateTime } from '@/lib/audit';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import { automationPages } from '@/lib/project-tabs';
import type { AutomationRun, AutomationStats } from '@/types/automation';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';

type Row = AutomationRun & { stats: AutomationStats };

export default function AutomationIndex({
    project,
    can,
    runs,
    filters,
    endpoint,
    githubError,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    runs: Paginated<Row>;
    filters: Record<'q' | 'platform' | 'result', string>;
    endpoint: string;
    /** mã lỗi của lần hỏi GitHub gần nhất; null: không nối hoặc đang chạy tốt */
    githubError: string | null;
}) {
    const t = useT();
    const locale = useLocale();
    const base = `/projects/${project.code}/automation`;
    const f = useFilters(base, filters);
    const columns = useColumns<Row>('automation', [
        {
            id: 'run',
            sort: true,
            sortFirst: 'desc',
            label: t('audit.type.automation_run'),
            cell: (run) => (
                <>
                    <span className="flex flex-wrap items-center gap-2">
                        <span className="code-chip">{run.key}</span>
                        {run.has_report && (
                            <Link
                                className="run-chart__report"
                                href={`${base}/${run.key}/report`}
                                data-tip={t('automation.report.open')}
                                aria-label={`${t('automation.report.open')} ${run.key}`}
                            >
                                <ChartPie
                                    className="size-5"
                                    aria-hidden="true"
                                />
                            </Link>
                        )}
                        <span className="tag">
                            {t(`automation.format.${run.format}`)}
                        </span>
                    </span>
                    <Link
                        className="text-link mt-1 block [overflow-wrap:anywhere]"
                        href={`${base}/${run.key}`}
                    >
                        {run.name}
                    </Link>
                    {run.branch && (
                        <span className="flex items-center gap-2 [overflow-wrap:anywhere] text-[var(--muted)]">
                            <GitBranch
                                className="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            {run.branch}
                        </span>
                    )}
                </>
            ),
        },
        {
            id: 'result',
            label: t('runs.result'),
            headClass: 'w-[36%]',
            cell: (run) => (
                <span className="grid gap-2">
                    <ResultBar stats={run.stats} />
                    <OutcomeLegend
                        stats={run.stats}
                        href={(show) => `${base}/${run.key}?show=${show}`}
                    />
                </span>
            ),
        },
        {
            id: 'flaky',
            sort: true,
            sortFirst: 'desc',
            label: t('automation.flaky'),
            className: 'text-right',
            cell: (run) => formatNumber(run.stats.flaky, locale),
        },
        {
            id: 'platform',
            sort: true,
            label: t('audit.field.platform'),
            cell: (run) =>
                run.platform ? <PlatformLabel platform={run.platform} /> : '—',
        },
        {
            id: 'duration',
            sort: true,
            sortFirst: 'desc',
            label: t('automation.duration'),
            className: 'whitespace-nowrap text-right',
            cell: (run) => formatDuration(run.duration_ms),
        },
        {
            id: 'date',
            sort: true,
            sortFirst: 'desc',
            label: t('runs.date'),
            className: 'whitespace-nowrap',
            cell: (run) => formatDateTime(run.started_at, locale),
        },
    ]);
    const actions = (
        <>
            <ConnectCi endpoint={endpoint} github={`${base}/github`} />
            {can.manageRuns && <UploadReport project={project.code} />}
        </>
    );

    return (
        <>
            <Head title={`${t('projects.tab.automation')} · ${project.code}`} />
            <ProjectLayout project={project} can={can}>
                <SubTabs
                    pages={automationPages(project.code)}
                    label={t('automation.nav')}
                />
                {githubError && (
                    <p
                        className="callout callout-red"
                        role="alert"
                        data-test="github-error"
                    >
                        <TriangleAlert className="i" aria-hidden="true" />
                        <span>
                            <CodeText text={githubError} />{' '}
                            <TextLink href={`${base}/github`}>
                                {t('automation.github.tab')}
                            </TextLink>
                        </span>
                    </p>
                )}
                {runs.total === 0 && !f.filtered ? (
                    <section className="card">
                        <div className="empty">
                            <span
                                className="stat__icon tone-purple"
                                aria-hidden="true"
                            >
                                <Bot />
                            </span>
                            <strong className="text-[var(--text)]">
                                {t('automation.empty')}
                            </strong>
                            <span>
                                <CodeText text={t('automation.empty_help')} />
                            </span>
                            <span className="flex flex-wrap justify-center gap-3">
                                {actions}
                            </span>
                        </div>
                    </section>
                ) : (
                    <section className="card grid gap-4">
                        <FilterBar
                            id="automation"
                            search={{
                                id: 'automation-q',
                                value: f.q,
                                placeholder: t('automation.search'),
                                onChange: f.setQ,
                                onSubmit: () => f.apply({}),
                            }}
                            active={f.active}
                            onClear={f.filtered ? f.clear : undefined}
                            end={
                                <>
                                    <ColumnMenu columns={columns} />
                                    {actions}
                                </>
                            }
                        >
                            <FilterSelect
                                id="automation-result"
                                label={t('runs.result')}
                                value={filters.result}
                                options={[
                                    {
                                        value: 'fail',
                                        label: t('automation.has_fail'),
                                    },
                                    {
                                        value: 'flaky',
                                        label: t('automation.has_flaky'),
                                    },
                                ]}
                                onChange={(result) => f.apply({ result })}
                            />
                            <FilterSelect
                                id="automation-platform"
                                label={t('audit.field.platform')}
                                value={filters.platform}
                                options={['web', 'mobile', 'api'].map(
                                    (value) => ({
                                        value,
                                        label: t(`assets.platform.${value}`),
                                        icon: platformIcon(value),
                                    }),
                                )}
                                onChange={(platform) => f.apply({ platform })}
                            />
                        </FilterBar>
                        <p className="muted" aria-live="polite">
                            {t('runs.total', {
                                count: formatNumber(runs.total, locale),
                            })}
                        </p>
                        {runs.data.length === 0 ? (
                            <div className="empty">{t('assets.no_match')}</div>
                        ) : (
                            <DataTable
                                columns={columns}
                                rows={runs.data}
                                minWidth={1080}
                            />
                        )}
                        <Pager page={runs} />
                    </section>
                )}
            </ProjectLayout>
        </>
    );
}

AutomationIndex.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
