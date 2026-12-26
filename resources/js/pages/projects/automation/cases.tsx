import { formatDateTime } from '@/lib/audit';
import { Head, Link } from '@inertiajs/react';
import { Bot, CalendarClock, CircleX, Shuffle } from 'lucide-react';
import {
    DeprecatedPill,
    LevelDot,
    PlatformLabel,
    platformIcon,
} from '@/components/asset-pills';
import {
    AutomationKindPill,
    FlakyPill,
    RunHistory,
} from '@/components/automation/pills';
import ColumnMenu from '@/components/column-menu';
import DataTable from '@/components/data-table';
import FilterBar from '@/components/filter-bar';
import FilterSelect from '@/components/filter-select';
import Markdown from '@/components/markdown';
import Pager from '@/components/pager';
import type { Paginated } from '@/components/pager';
import { OutcomeBadge } from '@/components/runs/pills';
import { Stat } from '@/components/runs/progress';
import SubTabs from '@/components/sub-tabs';
import { useColumns } from '@/hooks/use-columns';
import { useFilters } from '@/hooks/use-filters';
import ProjectLayout from '@/layouts/project-layout';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import { percent } from '@/lib/percent';
import { automationPages } from '@/lib/project-tabs';
import type { AutomationCase } from '@/types/automation';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';
import type { ModuleRef } from '@/types/ticket';

type Summary = Record<
    | 'total'
    | 'automated'
    | 'planned'
    | 'manual'
    | 'flaky'
    | 'failing'
    | 'deprecated',
    number
>;

/** Trạng thái automate từng test case, tính từ kết quả CI */
export default function AutomationCases({
    project,
    can,
    cases,
    summary,
    filters,
    modules,
    window: recent,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    cases: Paginated<AutomationCase>;
    summary: Summary;
    filters: Record<
        'q' | 'module' | 'platform' | 'kind' | 'flaky' | 'last',
        string
    >;
    modules: ModuleRef[];
    /** Số lần chạy gần nhất đem xét flaky */
    window: number;
}) {
    const t = useT();
    const locale = useLocale();
    const root = `/projects/${project.code}`;
    const base = `${root}/automation/cases`;
    const f = useFilters(base, filters);
    const n = (value: number) => formatNumber(value, locale);
    const columns = useColumns<AutomationCase>('automation-cases', [
        {
            id: 'case',
            sort: true,
            label: t('audit.type.test_case'),
            headClass: 'w-full min-w-[260px]',
            cell: (c) => (
                <>
                    <span className="flex flex-wrap items-center gap-2">
                        <Link
                            className="code-chip"
                            href={`${root}/test-cases?open=${c.key}`}
                        >
                            {c.key}
                        </Link>
                        {c.deprecated && <DeprecatedPill />}
                    </span>
                    <span className="mt-1 block">
                        <Markdown inline text={c.title} />
                    </span>
                </>
            ),
        },
        {
            id: 'kind',
            sort: true,
            label: t('automation.status'),
            cell: (c) => <AutomationKindPill kind={c.kind} />,
        },
        {
            id: 'last',
            sort: true,
            sortFirst: 'desc',
            label: t('runs.last_result'),
            cell: (c) =>
                c.state ? (
                    <span className="grid w-max justify-items-start gap-1">
                        <OutcomeBadge result={c.state.last} />
                        <Link
                            className="text-link whitespace-nowrap"
                            href={`${root}/automation/${c.state.run}`}
                        >
                            {project.code}-A{c.state.run} ·{' '}
                            {formatDateTime(c.state.at, locale)}
                        </Link>
                    </span>
                ) : (
                    '-'
                ),
        },
        {
            id: 'history',
            label: t('automation.recent', { count: recent }),
            cell: (c) =>
                c.state ? (
                    <span className="grid justify-items-start gap-2">
                        <RunHistory
                            state={c.state}
                            project={project.code}
                            tcId={c.key}
                        />
                        {c.state.flaky && <FlakyPill />}
                    </span>
                ) : (
                    '-'
                ),
        },
        {
            id: 'priority',
            sort: true,
            sortFirst: 'desc',
            label: 'Priority',
            cell: (c) => <LevelDot level={c.priority} />,
        },
        {
            id: 'platform',
            sort: true,
            label: t('audit.field.platform'),
            wideOnly: true,
            cell: (c) => <PlatformLabel platform={c.platform} />,
        },
    ]);
    const select = (
        id: 'kind' | 'last',
        label: string,
        options: { value: string; label: string }[],
    ) => (
        <FilterSelect
            id={`cases-${id}`}
            label={label}
            value={filters[id]}
            options={options}
            onChange={(value) =>
                f.apply({ [id]: value } as Partial<typeof filters>)
            }
        />
    );

    return (
        <>
            <Head title={`${t('automation.cases')} · ${project.code}`} />
            <ProjectLayout project={project} can={can}>
                <SubTabs
                    pages={automationPages(project.code)}
                    label={t('automation.nav')}
                />
                <div className="stats">
                    <Stat
                        icon={Bot}
                        tone="tone-purple"
                        value={`${n(summary.automated)} / ${n(summary.total)}`}
                        label={t('automation.kind.automated')}
                        href={`${base}?kind=automated`}
                    >
                        {t('dashboard.percent', {
                            percent: percent(summary.automated, summary.total),
                        })}
                    </Stat>
                    <Stat
                        icon={CalendarClock}
                        tone="tone-gold"
                        value={n(summary.planned)}
                        label={t('automation.kind.planned')}
                        href={`${base}?kind=planned`}
                    >
                        {t('automation.planned_help')}
                    </Stat>
                    <Stat
                        icon={CircleX}
                        tone="tone-red"
                        value={n(summary.failing)}
                        label={t('automation.failing')}
                        href={`${base}?last=fail`}
                    >
                        {t('automation.failing_help')}
                    </Stat>
                    <Stat
                        icon={Shuffle}
                        tone="tone-orange"
                        value={n(summary.flaky)}
                        label={t('automation.flaky')}
                        href={`${base}?flaky=yes`}
                    >
                        {t('automation.flaky_help', { count: recent })}
                    </Stat>
                </div>
                {summary.deprecated > 0 && (
                    <div className="callout callout-amber">
                        <span>
                            {t('automation.deprecated_scripts', {
                                count: n(summary.deprecated),
                            })}
                        </span>
                    </div>
                )}
                <section className="card grid gap-4">
                    <FilterBar
                        id="automation-cases"
                        search={{
                            id: 'automation-case-q',
                            value: f.q,
                            placeholder: t('automation.search_cases'),
                            onChange: f.setQ,
                            onSubmit: () => f.apply({}),
                        }}
                        active={f.active}
                        onClear={f.filtered ? f.clear : undefined}
                        end={<ColumnMenu columns={columns} />}
                    >
                        {select(
                            'kind',
                            t('automation.status'),
                            ['automated', 'planned', 'manual'].map((value) => ({
                                value,
                                label: t(`automation.kind.${value}`),
                            })),
                        )}
                        {select(
                            'last',
                            t('runs.last_result'),
                            ['pass', 'fail', 'skipped'].map((value) => ({
                                value,
                                label: t(`runs.outcome.${value}`),
                            })),
                        )}
                        <FilterSelect
                            id="cases-flaky"
                            label={t('automation.stability')}
                            value={filters.flaky}
                            options={[
                                { value: 'yes', label: t('automation.flaky') },
                            ]}
                            onChange={(flaky) => f.apply({ flaky })}
                        />
                        <FilterSelect
                            id="cases-module"
                            searchable
                            label={t('assets.module')}
                            value={filters.module}
                            options={modules.map((m) => ({
                                value: m.prefix,
                                label: `${m.prefix} · ${m.name}`,
                            }))}
                            onChange={(module) => f.apply({ module })}
                        />
                        <FilterSelect
                            id="cases-platform"
                            label={t('audit.field.platform')}
                            value={filters.platform}
                            options={['web', 'mobile', 'api'].map((value) => ({
                                value,
                                label: t(`assets.platform.${value}`),
                                icon: platformIcon(value),
                            }))}
                            onChange={(platform) => f.apply({ platform })}
                        />
                    </FilterBar>
                    <p className="muted" aria-live="polite">
                        {t('automation.total_cases', { count: n(cases.total) })}
                    </p>
                    {cases.data.length === 0 ? (
                        <div className="empty">{t('assets.no_match')}</div>
                    ) : (
                        <DataTable
                            columns={columns}
                            rows={cases.data}
                            minWidth={1080}
                        />
                    )}
                    <Pager page={cases} />
                </section>
            </ProjectLayout>
        </>
    );
}

AutomationCases.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
