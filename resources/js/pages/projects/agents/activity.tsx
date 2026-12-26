import ItemText from '@/components/item-text';
import { Head, Link, router } from '@inertiajs/react';
import { Activity, X } from 'lucide-react';
import AgentTabs from '@/components/agents/agent-tabs';
import { agentName } from '@/components/agents/pills';
import BatchStatus from '@/components/batch-status';
import ColumnMenu from '@/components/column-menu';
import DataTable from '@/components/data-table';
import FilterBar from '@/components/filter-bar';
import FilterSelect from '@/components/filter-select';
import Heading from '@/components/heading';
import { StatPills } from '@/components/import-rows';
import Pager from '@/components/pager';
import type { Paginated } from '@/components/pager';
import { Combobox } from '@/components/ui/combobox';
import { Label } from '@/components/ui/label';
import { useColumns } from '@/hooks/use-columns';
import { useSort } from '@/hooks/use-sort';
import ProjectLayout from '@/layouts/project-layout';
import { formatDateTime } from '@/lib/audit';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import type { AgentBatch, AgentSummary } from '@/types/job';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';

type Filters = Record<'agent' | 'days' | 'job', string>;

/** Nhật ký hoạt động của agent: tổng theo agent, rồi từng lần ghi */
export default function AgentActivity({
    project,
    can,
    seesAll,
    filters,
    agents,
    batches,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    seesAll: boolean;
    filters: Filters;
    agents: AgentSummary[];
    batches: Paginated<AgentBatch>;
}) {
    const t = useT();
    const locale = useLocale();
    const base = `/projects/${project.code}`;
    const count = (n: number) => formatNumber(n, locale);
    const name = (agent: string | null) =>
        agent ? agentName(agent) : t('activity.unknown');
    const sort = useSort();
    const apply = (next: Partial<Filters>) =>
        router.get(
            `${base}/jobs/activity`,
            Object.fromEntries(
                Object.entries({ ...filters, ...sort.params, ...next }).filter(
                    ([, v]) => v,
                ),
            ),
            { preserveState: true, preserveScroll: true, replace: true },
        );

    const columns = useColumns<AgentBatch & { id: string }>('agent-activity', [
        {
            id: 'time',
            sort: true,
            sortFirst: 'desc',
            label: t('audit.time'),
            cell: (b) => (
                <>
                    <span className="block whitespace-nowrap">
                        {formatDateTime(b.created_at, locale)}
                    </span>
                    <Link
                        className="text-link"
                        href={`${base}/imports/${b.code}`}
                    >
                        {t('activity.open')}
                    </Link>
                </>
            ),
        },
        {
            id: 'agent',
            sort: true,
            label: t('activity.by'),
            headClass: 'min-w-[200px]',
            cell: (b) => (
                <>
                    <strong className="block">{name(b.agent)}</strong>
                    <span className="block text-[var(--muted)]">
                        {[b.model, b.user].filter(Boolean).join(' · ')}
                    </span>
                    {b.job !== null ? (
                        <Link
                            className="text-link font-mono"
                            href={`${base}/job/${b.job}`}
                        >
                            {project.code}-J{b.job}
                        </Link>
                    ) : (
                        <span className="block text-[var(--muted)]">
                            {t(`imports.source.${b.source}`)}
                            {b.token && ` · ${b.token}`}
                        </span>
                    )}
                </>
            ),
        },
        {
            id: 'wrote',
            label: t('activity.wrote'),
            headClass: 'w-full min-w-[280px]',
            cell: (b) => (
                <>
                    <span className="mb-2 block text-[var(--muted)]">
                        {t(`imports.kind.${b.kind}`)}
                    </span>
                    <span className="flex flex-wrap items-center gap-2">
                        {b.items
                            .filter((i) => i.key !== '')
                            .map((i, n) => (
                                <span
                                    key={n}
                                    className="code-chip code-chip--wrap"
                                >
                                    <ItemText text={i.key} />
                                </span>
                            ))}
                        {b.more > 0 && (
                            <span className="text-[var(--muted)]">
                                {t('activity.more', { count: count(b.more) })}
                            </span>
                        )}
                    </span>
                </>
            ),
        },
        {
            id: 'result',
            label: t('imports.result'),
            headClass: 'min-w-[220px]',
            cell: (b) => (
                <span className="grid justify-items-start gap-2">
                    <StatPills stats={b.stats} />
                    {b.status !== 'applied' && (
                        <BatchStatus status={b.status} />
                    )}
                </span>
            ),
        },
    ]);

    return (
        <>
            <Head title={`${t('activity.title')} · ${project.code}`} />
            <ProjectLayout project={project} can={can}>
                <AgentTabs project={project.code} can={can} />
                <section className="card grid gap-5">
                    <Heading
                        variant="small"
                        title={t('activity.title')}
                        description={t(
                            seesAll ? 'activity.help_all' : 'activity.help_own',
                        )}
                    />
                    <FilterBar
                        id="agent-activity"
                        active={
                            (filters.agent ? 1 : 0) +
                            (filters.days === '30' ? 0 : 1)
                        }
                        onClear={
                            filters.agent || filters.days !== '30'
                                ? () => apply({ agent: '', days: '' })
                                : undefined
                        }
                        end={<ColumnMenu columns={columns} />}
                    >
                        <div className="field">
                            <Label htmlFor="activity-days">
                                {t('activity.days')}
                            </Label>
                            <Combobox
                                id="activity-days"
                                value={filters.days}
                                onChange={(days) => apply({ days })}
                                options={['7', '30', '90'].map((value) => ({
                                    value,
                                    label: t(`activity.days.${value}`),
                                }))}
                            />
                        </div>
                        <FilterSelect
                            id="activity-agent"
                            label={t('jobs.agent')}
                            value={filters.agent}
                            options={agents
                                .filter((a) => a.agent !== '')
                                .map((a) => ({
                                    value: a.agent,
                                    label: agentName(a.agent),
                                }))}
                            onChange={(agent) => apply({ agent })}
                        />
                    </FilterBar>
                    {filters.job !== '' && (
                        <button
                            type="button"
                            className="chip justify-self-start"
                            aria-pressed="true"
                            data-test="clear-job"
                            onClick={() => apply({ job: '' })}
                        >
                            {t('activity.only_job', {
                                key: `${project.code}-J${filters.job}`,
                            })}
                            <X className="size-4 shrink-0" aria-hidden="true" />
                            <span className="sr-only">{t('audit.clear')}</span>
                        </button>
                    )}
                    {filters.job === '' && agents.length > 0 && (
                        <ul className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                            {agents.map((a) => (
                                <li
                                    key={a.agent}
                                    className="grid content-start gap-2 rounded-[12px] border border-[var(--border)] p-4"
                                >
                                    <strong>{name(a.agent)}</strong>
                                    <span className="text-[var(--muted)]">
                                        {t('activity.batches', {
                                            count: count(a.batches),
                                        })}
                                        {' · '}
                                        {t('activity.last')}{' '}
                                        {formatDateTime(a.last_at, locale)}
                                    </span>
                                    <span className="flex flex-wrap gap-2">
                                        {Object.entries(a.written).map(
                                            ([type, n]) => (
                                                <span
                                                    key={type}
                                                    className="pill pill-no-dot pill-blue"
                                                >
                                                    {count(n)}{' '}
                                                    {t(`activity.type.${type}`)}
                                                </span>
                                            ),
                                        )}
                                        {a.blocked > 0 && (
                                            <span className="pill pill-no-dot pill-red">
                                                {t('activity.blocked', {
                                                    count: count(a.blocked),
                                                })}
                                            </span>
                                        )}
                                        {a.reverted > 0 && (
                                            <span className="pill pill-no-dot">
                                                {t('activity.reverted', {
                                                    count: count(a.reverted),
                                                })}
                                            </span>
                                        )}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                    {batches.data.length === 0 ? (
                        <div className="empty">
                            <span
                                className="stat__icon tone-indigo"
                                aria-hidden="true"
                            >
                                <Activity />
                            </span>
                            <strong className="text-[var(--text)]">
                                {t('activity.empty')}
                            </strong>
                        </div>
                    ) : (
                        <DataTable
                            columns={columns}
                            rows={batches.data.map((b) => ({
                                ...b,
                                id: b.code,
                            }))}
                            minWidth={940}
                        />
                    )}
                    <Pager page={batches} />
                </section>
            </ProjectLayout>
        </>
    );
}

AgentActivity.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
