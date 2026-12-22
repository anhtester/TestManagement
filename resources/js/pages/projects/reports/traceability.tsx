import { Head, Link } from '@inertiajs/react';
import {
    ArrowLeft,
    Bot,
    Download,
    FileText,
    MonitorSmartphone,
    Play,
} from 'lucide-react';
import { PlatformLabel, RequirementStatusPill } from '@/components/asset-pills';
import FilterBar from '@/components/filter-bar';
import FilterSelect from '@/components/filter-select';
import Markdown from '@/components/markdown';
import {
    CoverageBar,
    CoverageLegend,
    CoveragePill,
} from '@/components/reports/coverage';
import {
    OutcomeIcon,
    OutcomeLegend,
    ResultBar,
    SeverityDot,
} from '@/components/runs/pills';
import {
    countMetrics,
    MetricChecks,
    MetricLine,
    MetricList,
} from '@/components/reports/metrics';
import { Stat } from '@/components/runs/progress';
import SubTabs from '@/components/sub-tabs';
import { Button } from '@/components/ui/button';
import { useFilters } from '@/hooks/use-filters';
import ProjectLayout from '@/layouts/project-layout';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import { reportPages } from '@/lib/project-tabs';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';
import { COVERAGES } from '@/types/report';
import type { CoverageSummary, MatrixRow } from '@/types/report';
import type { ModuleRef } from '@/types/ticket';

const percent = (part: number, whole: number) =>
    whole === 0 ? 0 : Math.floor((part / whole) * 100);

/** Một requirement: mức độ phủ, từng test case kèm kết quả gần nhất, bug đang mở */
function Row({ root, row }: { root: string; row: MatrixRow }) {
    const t = useT();

    return (
        <li
            className="grid gap-2 border-t border-[var(--border)] py-4 first:border-t-0"
            data-test={`req-${row.key}`}
        >
            <span className="flex flex-wrap items-center gap-2">
                <Link
                    className="code-chip"
                    href={`${root}/requirements?open=${row.key}`}
                >
                    {row.key}
                </Link>
                <CoveragePill coverage={row.coverage} />
                {row.status !== 'active' && (
                    <RequirementStatusPill status={row.status} />
                )}
                {row.platforms.length > 1 &&
                    row.platforms.map((p) => (
                        <PlatformLabel key={p} platform={p} />
                    ))}
            </span>
            {row.title && (
                <strong className="font-semibold">
                    <Markdown inline text={row.title} />
                </strong>
            )}
            {row.coverage !== 'excluded' && (
                <MetricChecks metrics={row.metrics} />
            )}
            {row.test_cases.length > 0 && (
                <span className="flex flex-wrap gap-2">
                    {row.test_cases.map((c) => (
                        <Link
                            key={c.key}
                            className="code-chip items-center gap-2"
                            href={`${root}/test-cases?open=${c.key}`}
                        >
                            <OutcomeIcon result={c.result} />
                            {c.key}
                            {c.automated && (
                                <span className="font-sans text-[var(--purple-ink)]">
                                    {t(
                                        c.flaky
                                            ? 'reports.auto_flaky'
                                            : 'reports.auto',
                                    )}
                                </span>
                            )}
                        </Link>
                    ))}
                </span>
            )}
            {row.checklist_items > 0 && row.test_cases.length === 0 && (
                <span className="text-[var(--muted)]">
                    {t('reports.checklist_items', {
                        count: row.checklist_items,
                    })}
                </span>
            )}
            {row.open_bugs.length > 0 && (
                <span className="flex flex-wrap items-center gap-x-4 gap-y-1">
                    {row.open_bugs.map((b) => (
                        <span
                            key={b.number}
                            className="inline-flex items-center gap-2"
                        >
                            <Link
                                className="text-link"
                                href={`${root}/ticket/${b.key}`}
                            >
                                {b.key}
                            </Link>
                            <SeverityDot severity={b.severity} />
                        </span>
                    ))}
                </span>
            )}
        </li>
    );
}

export default function TraceabilityPage({
    project,
    can,
    overall,
    summary,
    matrix,
    filters,
    modules,
    scopes,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    overall: CoverageSummary;
    summary: (CoverageSummary & {
        prefix: string;
        name: string;
        requirements: number;
    })[];
    matrix: MatrixRow[] | null;
    filters: Record<
        'module' | 'coverage' | 'q' | 'milestone' | 'environment',
        string
    >;
    modules: ModuleRef[];
    /** Phạm vi kết quả: mốc release, môi trường */
    scopes: {
        milestones: { value: string; label: string }[];
        environments: string[];
    };
}) {
    const t = useT();
    const locale = useLocale();
    const root = `/projects/${project.code}`;
    const base = `${root}/reports`;
    const f = useFilters(base, filters);
    const n = (value: number) => formatNumber(value, locale);
    const current = summary.find((m) => m.prefix === filters.module);
    const shown = current ?? overall;
    const stories = [
        ...new Map(
            (matrix ?? []).map((r) => [r.story?.number ?? 0, r]),
        ).values(),
    ];
    const query = new URLSearchParams(
        Object.entries(filters).filter(([, v]) => v !== ''),
    );
    const blind = summary.filter((m) => m.requirements === 0);
    // giữ mốc release, môi trường đang chọn khi chuyển module
    const scope = new URLSearchParams(
        Object.entries({
            milestone: filters.milestone,
            environment: filters.environment,
        }).filter(([, v]) => v !== ''),
    ).toString();
    const withScope = (extra: string) =>
        [extra, scope].filter(Boolean).join('&');

    return (
        <>
            <Head title={`${t('reports.traceability')} · ${project.code}`} />
            <ProjectLayout project={project} can={can}>
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <SubTabs
                        pages={reportPages(project.code)}
                        label={t('reports.nav')}
                    />
                    <Button variant="outline" asChild>
                        <a
                            href={`${base}/traceability.csv?${query}`}
                            data-test="export-rtm"
                        >
                            <Download />
                            {t('reports.export')}
                        </a>
                    </Button>
                </div>
                <section className="card grid gap-3" data-test="report-scope">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <FilterSelect
                            id="rtm-milestone"
                            searchable
                            label={t('reports.scope_milestone')}
                            value={filters.milestone}
                            options={scopes.milestones}
                            onChange={(milestone) => f.apply({ milestone })}
                        />
                        <FilterSelect
                            id="rtm-environment"
                            searchable
                            label={t('reports.scope_environment')}
                            value={filters.environment}
                            options={scopes.environments.map((e) => ({
                                value: e,
                                label: e,
                            }))}
                            onChange={(environment) => f.apply({ environment })}
                        />
                    </div>
                    <p className="help">{t('reports.scope_help')}</p>
                </section>
                <div className="stats">
                    <Stat
                        icon={FileText}
                        tone="tone-teal"
                        value={`${percent(shown.covered, shown.in_scope)}%`}
                        label={t('reports.requirement_coverage')}
                    >
                        {t('reports.covered_of', {
                            covered: n(shown.covered),
                            total: n(shown.in_scope),
                            excluded: n(shown.coverage.excluded),
                        })}
                    </Stat>
                    <Stat
                        icon={MonitorSmartphone}
                        tone="tone-blue"
                        value={`${percent(shown.platforms.covered, shown.platforms.total)}%`}
                        label={t('reports.platform_coverage')}
                    >
                        {t('reports.pairs_of', {
                            covered: n(shown.platforms.covered),
                            total: n(shown.platforms.total),
                        })}
                    </Stat>
                    <Stat
                        icon={Bot}
                        tone="tone-purple"
                        value={`${percent(shown.automated, shown.cases)}%`}
                        label={t('reports.automation_coverage')}
                    >
                        {t('reports.scripts_of', {
                            automated: n(shown.automated),
                            total: n(shown.cases),
                        })}
                    </Stat>
                    <Stat
                        icon={Play}
                        tone="tone-green"
                        value={`${percent(shown.results.pass, shown.results.total - shown.results.untested - shown.results.skipped)}%`}
                        label={t('plans.pass_rate')}
                    >
                        {t('reports.untested', {
                            count: n(shown.results.untested),
                        })}
                    </Stat>
                </div>

                <section className="card grid gap-4" data-test="metric-card">
                    <header className="grid gap-1">
                        <h3>{t('reports.metrics')}</h3>
                        <p className="muted">{t('reports.metrics_help')}</p>
                    </header>
                    <MetricList
                        counts={shown.metrics}
                        total={shown.in_scope}
                        onPick={
                            current
                                ? (m) => f.apply({ coverage: `not_${m}` })
                                : undefined
                        }
                    />
                </section>

                {!current ? (
                    <section className="card grid gap-5">
                        <header className="grid gap-1">
                            <h3>{t('reports.by_module')}</h3>
                            <p className="muted">
                                {t('reports.by_module_help')}
                            </p>
                        </header>
                        {blind.length > 0 && (
                            <div className="callout callout-amber">
                                <span>
                                    {t('reports.blind', {
                                        modules: blind
                                            .map((m) => m.name)
                                            .join(', '),
                                    })}
                                </span>
                            </div>
                        )}
                        <ul className="grid gap-0">
                            {summary
                                .filter((m) => m.requirements > 0)
                                .map((m) => (
                                    <li
                                        key={m.prefix}
                                        className="grid gap-x-8 gap-y-3 border-t border-[var(--border)] py-4 first:border-t-0 xl:grid-cols-[minmax(0,1fr)_minmax(0,1.6fr)_minmax(0,1.4fr)]"
                                    >
                                        <span className="grid content-start gap-1">
                                            <Link
                                                className="text-link"
                                                href={`${base}?${withScope(`module=${m.prefix}`)}`}
                                                data-test={`module-${m.prefix}`}
                                            >
                                                {m.name}
                                            </Link>
                                            <span className="text-[var(--muted)]">
                                                {t('reports.module_line', {
                                                    requirements: n(
                                                        m.requirements,
                                                    ),
                                                    cases: n(m.cases),
                                                    automated: n(m.automated),
                                                })}
                                            </span>
                                            <MetricLine
                                                counts={m.metrics}
                                                total={m.in_scope}
                                            />
                                        </span>
                                        <span className="grid content-start gap-2">
                                            <CoverageBar counts={m.coverage} />
                                            <CoverageLegend
                                                counts={m.coverage}
                                            />
                                        </span>
                                        <span className="grid content-start gap-2">
                                            <ResultBar stats={m.results} />
                                            <OutcomeLegend stats={m.results} />
                                        </span>
                                    </li>
                                ))}
                        </ul>
                    </section>
                ) : (
                    <section className="card grid gap-5">
                        <header className="grid justify-items-start gap-3">
                            <Button variant="neutral" size="sm" asChild>
                                <Link href={`${base}?${withScope('')}`}>
                                    <ArrowLeft />
                                    {t('reports.all_modules')}
                                </Link>
                            </Button>
                            <h3>
                                {current.prefix} · {current.name}
                            </h3>
                        </header>
                        <CoverageBar counts={current.coverage} />
                        <CoverageLegend counts={current.coverage} />
                        <FilterBar
                            id="traceability"
                            search={{
                                id: 'rtm-q',
                                value: f.q,
                                placeholder: t('reports.search'),
                                onChange: f.setQ,
                                onSubmit: () => f.apply({}),
                            }}
                            active={filters.coverage === '' ? 0 : 1}
                            onClear={
                                filters.coverage + f.q !== ''
                                    ? () => {
                                          f.setQ('');
                                          f.apply({ coverage: '', q: '' });
                                      }
                                    : undefined
                            }
                        >
                            <FilterSelect
                                id="rtm-coverage"
                                label={t('reports.coverage')}
                                value={filters.coverage}
                                options={[
                                    ...COVERAGES.map((value) => ({
                                        value,
                                        label: t(`reports.level.${value}`),
                                    })),
                                    {
                                        value: 'failing',
                                        label: t('reports.failing'),
                                    },
                                    {
                                        value: 'bugs',
                                        label: t('reports.has_bugs'),
                                    },
                                    ...(
                                        [
                                            'tested',
                                            'reviewed',
                                            'executed',
                                            'passed',
                                        ] as const
                                    ).map((m) => ({
                                        value: `not_${m}`,
                                        label: t(`reports.not_metric.${m}`),
                                    })),
                                ]}
                                onChange={(coverage) => f.apply({ coverage })}
                            />
                            <FilterSelect
                                id="rtm-module"
                                searchable
                                label={t('assets.module')}
                                value={filters.module}
                                options={modules.map((m) => ({
                                    value: m.prefix,
                                    label: `${m.prefix} · ${m.name}`,
                                }))}
                                onChange={(module) => f.apply({ module })}
                            />
                        </FilterBar>
                    </section>
                )}

                {matrix &&
                    (matrix.length === 0 ? (
                        <section className="card">
                            <div className="empty">{t('assets.no_match')}</div>
                        </section>
                    ) : (
                        stories.map(({ story, epic }) => {
                            const rows = matrix.filter(
                                (r) => r.story?.number === story?.number,
                            );

                            return (
                                <section
                                    key={story?.number ?? 0}
                                    className="card grid gap-3"
                                >
                                    <header className="grid gap-1">
                                        {epic && (
                                            <span className="grid gap-1">
                                                <Link
                                                    className="text-link justify-self-start text-[var(--muted)]"
                                                    href={`${root}/ticket/${epic.key}`}
                                                >
                                                    Epic · {epic.title}
                                                </Link>
                                                {/* cộng dồn lên Epic: mọi requirement của các Story thuộc Epic này */}
                                                <MetricLine
                                                    {...countMetrics(
                                                        matrix.filter(
                                                            (r) =>
                                                                r.epic
                                                                    ?.number ===
                                                                epic.number,
                                                        ),
                                                    )}
                                                />
                                            </span>
                                        )}
                                        <h3>
                                            {story ? (
                                                <Link
                                                    className="text-link"
                                                    href={`${root}/ticket/${story.key}`}
                                                >
                                                    {story.code ?? story.key} ·{' '}
                                                    {story.title}
                                                </Link>
                                            ) : (
                                                t('reports.no_story')
                                            )}
                                        </h3>
                                        <MetricLine {...countMetrics(rows)} />
                                    </header>
                                    <ul className="grid gap-0">
                                        {rows.map((row) => (
                                            <Row
                                                key={row.id}
                                                root={root}
                                                row={row}
                                            />
                                        ))}
                                    </ul>
                                </section>
                            );
                        })
                    ))}
            </ProjectLayout>
        </>
    );
}

TraceabilityPage.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
