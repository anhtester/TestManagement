import DateTime from '@/components/date-time';
import { Head, Link, router } from '@inertiajs/react';
import { CirclePlay, Plus } from 'lucide-react';
import StartJob from '@/components/agents/start-job';
import { assetUrl } from '@/components/asset-browser';
import CodeText from '@/components/code-text';
import { PlatformLabel, platformIcon } from '@/components/asset-pills';
import ColumnMenu from '@/components/column-menu';
import DataTable from '@/components/data-table';
import FilterBar from '@/components/filter-bar';
import FilterSelect from '@/components/filter-select';
import Pager from '@/components/pager';
import type { Paginated } from '@/components/pager';
import {
    AgentPill,
    OutcomeLegend,
    ResultBar,
    RunStatusPill,
} from '@/components/runs/pills';
import LatestBar from '@/components/runs/latest-bar';
import { rerunLabel } from '@/lib/rerun';
import type { LatestCounts } from '@/components/runs/latest-bar';
import ImportButton from '@/components/import-button';
import { Button } from '@/components/ui/button';
import { useColumns } from '@/hooks/use-columns';
import ProjectLayout from '@/layouts/project-layout';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';
import type { Run, RunStats } from '@/types/run';
import type { ModuleRef } from '@/types/ticket';
import { useSearchBox } from '@/hooks/use-search-box';
import { useSort } from '@/hooks/use-sort';

type Filters = Record<
    'q' | 'platform' | 'status' | 'module' | 'result',
    string
>;

export default function RunIndex({
    project,
    can,
    runs,
    filters,
    modules,
    latest,
    workflows,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    runs: Paginated<Run & { stats: RunStats }>;
    filters: Filters;
    modules: ModuleRef[];
    latest: LatestCounts;
    /** workflow chạy test => nền tảng chạy được; rỗng khi không có quyền giao việc */
    workflows: Record<string, string[]>;
}) {
    const t = useT();
    const locale = useLocale();
    const base = `/projects/${project.code}/runs`;
    const filtered = Object.values(filters).some((v) => v !== '');
    const sort = useSort();
    const visit = (next: Partial<Filters>) =>
        router.get(
            base,
            Object.fromEntries(
                Object.entries({ ...filters, ...sort.params, ...next }).filter(
                    ([, v]) => v !== '',
                ),
            ),
            { preserveState: true, preserveScroll: true, replace: true },
        );
    const search = useSearchBox(filters.q, (q) => visit({ q }));
    const q = search.q;
    const apply = (next: Partial<Filters>) => {
        search.send(next.q ?? q);
        visit({ q, ...next });
    };

    const columns = useColumns<Run & { stats: RunStats }>('runs', [
        {
            id: 'run',
            sort: true,
            sortFirst: 'desc',
            label: t('audit.type.test_run'),
            cell: (run) => (
                <>
                    <span className="flex flex-wrap items-center gap-2">
                        <span className="code-chip">{run.key}</span>
                        {run.source === 'ai' && <AgentPill agent={run.agent} />}
                    </span>
                    <Link
                        className="text-link mt-1 block"
                        href={`/projects/${project.code}/run/${run.key}`}
                    >
                        {run.name}
                    </Link>
                    {run.module && (
                        <span className="block text-[var(--muted)]">
                            {run.module.name}
                        </span>
                    )}
                </>
            ),
        },
        {
            id: 'result',
            label: t('runs.result'),
            headClass: 'w-[30%]',
            cell: (run) => (
                <span className="grid gap-2">
                    <ResultBar stats={run.stats} />
                    <OutcomeLegend
                        stats={run.stats}
                        href={(show) =>
                            `/projects/${project.code}/run/${run.key}?show=${show}`
                        }
                    />
                </span>
            ),
        },
        {
            id: 'status',
            sort: true,
            label: t('audit.field.status'),
            cell: (run) => <RunStatusPill status={run.status} />,
        },
        {
            id: 'platform',
            sort: true,
            label: t('audit.field.platform'),
            cell: (run) => <PlatformLabel platform={run.platform} />,
        },
        {
            id: 'date',
            sort: true,
            sortFirst: 'desc',
            label: t('runs.date'),
            className: 'whitespace-nowrap',
            cell: (run) => <DateTime iso={run.started_at ?? run.created_at} />,
        },
        {
            id: 'actions',
            label: t('common.actions'),
            cell: (run) => {
                const failed = run.stats.fail + run.stats.blocked;
                const workflow = Object.keys(workflows).find((w) =>
                    workflows[w].includes(run.platform),
                );

                return failed > 0 && workflow ? (
                    <StartJob
                        project={project.code}
                        target={{ run: run.number }}
                        name={run.key}
                        help={t('jobs.start_run_help')}
                        label={t(
                            rerunLabel(run.stats.fail, run.stats.blocked),
                            {
                                count: formatNumber(failed, locale),
                            },
                        )}
                        variant="outline"
                        size="sm"
                        workflow={workflow}
                        scopes={{ untested: 0, failed, all: 0 }}
                        test={`rerun-${run.key}`}
                    />
                ) : (
                    '-'
                );
            },
        },
    ]);

    const create = can.manageRuns && (
        <Button asChild>
            <Link href={`${base}/new`} data-test="new-run">
                <Plus />
                {t('runs.create')}
            </Link>
        </Button>
    );

    return (
        <>
            <Head title={`${t('projects.tab.runs')} · ${project.code}`} />
            <ProjectLayout project={project} can={can}>
                {runs.total === 0 && !filtered ? (
                    <section className="card">
                        <div className="empty">
                            <span
                                className="stat__icon tone-green"
                                aria-hidden="true"
                            >
                                <CirclePlay />
                            </span>
                            <strong className="text-[var(--text)]">
                                {t('runs.empty')}
                            </strong>
                            <span>
                                <CodeText text={t('runs.empty_help')} />
                            </span>
                            <span className="flex flex-wrap justify-center gap-3">
                                {can.import && (
                                    <ImportButton
                                        variant="outline"
                                        help={t('imports.in.runs')}
                                        accept=".md"
                                    />
                                )}
                                {create}
                            </span>
                        </div>
                    </section>
                ) : (
                    <section className="card grid gap-4">
                        <FilterBar
                            id="runs"
                            search={{
                                id: 'run-q',
                                value: q,
                                placeholder: t('runs.search'),
                                onChange: search.type,
                                onSubmit: () => apply({ q }),
                            }}
                            active={
                                [
                                    filters.status,
                                    filters.platform,
                                    filters.module,
                                    filters.result,
                                ].filter(Boolean).length
                            }
                            onClear={
                                filtered
                                    ? () => {
                                          apply({
                                              q: '',
                                              platform: '',
                                              status: '',
                                              module: '',
                                              result: '',
                                          });
                                      }
                                    : undefined
                            }
                            end={
                                <>
                                    <ColumnMenu columns={columns} />
                                    {can.import && (
                                        <ImportButton
                                            help={t('imports.in.runs')}
                                            accept=".md"
                                        />
                                    )}
                                    {create}
                                </>
                            }
                        >
                            <FilterSelect
                                id="run-status"
                                label={t('audit.field.status')}
                                value={filters.status}
                                options={['open', 'done'].map((value) => ({
                                    value,
                                    label: t(`runs.status.${value}`),
                                }))}
                                onChange={(status) => apply({ status })}
                            />
                            <FilterSelect
                                id="run-platform"
                                label={t('audit.field.platform')}
                                value={filters.platform}
                                options={['web', 'mobile', 'api'].map(
                                    (value) => ({
                                        value,
                                        label: t(`assets.platform.${value}`),
                                        icon: platformIcon(value),
                                    }),
                                )}
                                onChange={(platform) => apply({ platform })}
                            />
                            <FilterSelect
                                id="run-module"
                                searchable
                                label={t('assets.module')}
                                value={filters.module}
                                options={modules.map((m) => ({
                                    value: m.prefix,
                                    label: `${m.prefix} · ${m.name}`,
                                }))}
                                onChange={(module) => apply({ module })}
                            />
                            <FilterSelect
                                id="run-result"
                                label={t('runs.has_result')}
                                value={filters.result}
                                options={(
                                    ['fail', 'blocked', 'untested'] as const
                                ).map((value) => ({
                                    value,
                                    label: t(`runs.outcome.${value}`),
                                }))}
                                onChange={(result) => apply({ result })}
                            />
                        </FilterBar>
                        <LatestBar
                            project={project.code}
                            latest={latest}
                            value=""
                            canRun={can.manageRuns}
                            href={(result) =>
                                assetUrl(project.code, 'test-cases', {
                                    result,
                                    module: filters.module,
                                    platform: filters.platform,
                                })
                            }
                        />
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
                                minWidth={980}
                            />
                        )}
                        <Pager page={runs} />
                    </section>
                )}
            </ProjectLayout>
        </>
    );
}

RunIndex.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
