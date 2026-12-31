import { Head, Link } from '@inertiajs/react';
import {
    ArrowLeft,
    Bot,
    FileText,
    MonitorSmartphone,
    Play,
} from 'lucide-react';
import DownloadButton from '@/components/download-button';
import { listUrl } from '@/lib/list-url';
import NumberLink from '@/components/number-link';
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
import { useGrowing } from '@/hooks/use-growing';
import ProjectLayout from '@/layouts/project-layout';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import { percent } from '@/lib/percent';
import { reportPages } from '@/lib/project-tabs';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';
import { COVERAGES } from '@/types/report';
import type { CoverageSummary, MatrixRow } from '@/types/report';
import type { ModuleRef } from '@/types/ticket';

/** Map.groupBy chỉ có từ Safari 17.4, nên tự gom */
function groupRows(
    rows: MatrixRow[],
    keyOf: (row: MatrixRow) => number,
): Map<number, MatrixRow[]> {
    const groups = new Map<number, MatrixRow[]>();

    for (const row of rows) {
        const own = groups.get(keyOf(row));

        if (own) {
            own.push(row);
        } else {
            groups.set(keyOf(row), [row]);
        }
    }

    return groups;
}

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
    // requirement theo Story, theo Epic: gom một lượt, không lọc lại cả danh sách cho từng Story
    const groups = groupRows(matrix ?? [], (r) => r.story?.number ?? 0);
    const epics = groupRows(matrix ?? [], (r) => r.epic?.number ?? 0);
    const growing = useGrowing(
        matrix?.length ?? 0,
        new URLSearchParams(filters).toString(),
    );
    const stories = [...groups.values()].map((rows, i, all) => ({
        ...rows[0],
        rows,
        // Story này còn được vẽ bao nhiêu dòng, sau khi trừ các Story đứng trước
        room:
            growing.limit -
            all.slice(0, i).reduce((sum, own) => sum + own.length, 0),
    }));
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

    /** Requirement của module đang xem (hoặc cả dự án) ở một mức; giữ mốc release, môi trường */
    const inMatrix = (coverage: string, module = filters.module) =>
        `${base}?${withScope(new URLSearchParams({ ...(module && { module }), coverage }).toString())}`;
    /** Test case mà báo cáo đếm: đang dùng và có gắn requirement của module đó (test case có thể thuộc module khác) */
    const inCases = (extra: Record<string, string>, module = filters.module) =>
        listUrl(`${root}/test-cases`, {
            ...(module ? { req_module: module } : { linked: 'yes' }),
            ...extra,
        });
    const byResult = (result: string, module = filters.module) =>
        inCases(
            {
                result,
                milestone: filters.milestone,
                environment: filters.environment,
            },
            module,
        );
    const filterBar = (
        <FilterBar
            id="traceability"
            search={{
                id: 'rtm-q',
                value: f.q,
                placeholder: t('reports.search'),
                onChange: f.setQ,
                onSubmit: () => f.apply({}),
            }}
            active={[filters.coverage, filters.module].filter(Boolean).length}
            onClear={
                filters.coverage + f.q !== ''
                    ? () => {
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
                        value: value as string,
                        label: t(`reports.level.${value}`),
                    })),
                    {
                        value: 'covered',
                        label: t('reports.covered'),
                    },
                    {
                        value: 'platform_gap',
                        label: t('reports.platform_gap'),
                    },
                    {
                        value: 'failing',
                        label: t('reports.failing'),
                    },
                    {
                        value: 'bugs',
                        label: t('reports.has_bugs'),
                    },
                    ...(
                        ['tested', 'reviewed', 'executed', 'passed'] as const
                    ).flatMap((m) => [
                        {
                            value: m as string,
                            label: t(`reports.is_metric.${m}`),
                        },
                        {
                            value: `not_${m}`,
                            label: t(`reports.not_metric.${m}`),
                        },
                    ]),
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
    );
    const filtering = filters.coverage !== '' || filters.q !== '';

    return (
        <>
            <Head title={`${t('reports.traceability')} · ${project.code}`} />
            <ProjectLayout project={project} can={can}>
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <SubTabs
                        pages={reportPages(project.code)}
                        label={t('reports.nav')}
                    />
                    <DownloadButton
                        variant="outline"
                        href={`${base}/traceability.csv?${query}`}
                        data-test="export-rtm"
                    >
                        {t('reports.export')}
                    </DownloadButton>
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
                        href={inMatrix('covered')}
                    >
                        {t('reports.covered_of', {
                            covered: n(shown.covered),
                            total: n(shown.in_scope),
                        })}
                        {shown.coverage.excluded > 0 && (
                            <>
                                {', '}
                                <Link href={inMatrix('excluded')}>
                                    {t('reports.excluded_count', {
                                        count: n(shown.coverage.excluded),
                                    })}
                                </Link>
                            </>
                        )}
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
                        {shown.platforms.gaps > 0 && (
                            <>
                                {'. '}
                                <NumberLink href={inMatrix('platform_gap')}>
                                    {t('reports.platform_gaps', {
                                        count: n(shown.platforms.gaps),
                                    })}
                                </NumberLink>
                            </>
                        )}
                    </Stat>
                    <Stat
                        icon={Bot}
                        tone="tone-purple"
                        value={`${percent(shown.automated, shown.cases)}%`}
                        label={t('reports.automation_coverage')}
                        href={inCases({ script: 'yes' })}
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
                        href={byResult('pass')}
                    >
                        <Link href={byResult('untested')}>
                            {t('reports.untested', {
                                count: n(shown.results.untested),
                            })}
                        </Link>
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
                        href={(m) => inMatrix(m)}
                        onPick={(m) => f.apply({ coverage: `not_${m}` })}
                    />
                </section>

                {!current && <section className="card">{filterBar}</section>}
                {!current && filtering ? null : !current ? (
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
                                                <NumberLink
                                                    href={listUrl(
                                                        `${root}/requirements`,
                                                        { module: m.prefix },
                                                    )}
                                                >
                                                    {t(
                                                        'reports.module_requirements',
                                                        {
                                                            count: n(
                                                                m.requirements,
                                                            ),
                                                        },
                                                    )}
                                                </NumberLink>
                                                {', '}
                                                <NumberLink
                                                    href={inCases({}, m.prefix)}
                                                >
                                                    {t('reports.module_cases', {
                                                        count: n(m.cases),
                                                    })}
                                                </NumberLink>
                                                {', '}
                                                <NumberLink
                                                    href={inCases(
                                                        { script: 'yes' },
                                                        m.prefix,
                                                    )}
                                                >
                                                    {t(
                                                        'reports.module_automated',
                                                        {
                                                            count: n(
                                                                m.automated,
                                                            ),
                                                        },
                                                    )}
                                                </NumberLink>
                                            </span>
                                            <MetricLine
                                                counts={m.metrics}
                                                total={m.in_scope}
                                                href={(metric) =>
                                                    inMatrix(metric, m.prefix)
                                                }
                                            />
                                        </span>
                                        <span className="grid content-start gap-2">
                                            <CoverageBar counts={m.coverage} />
                                            <CoverageLegend
                                                counts={m.coverage}
                                                href={(level) =>
                                                    inMatrix(level, m.prefix)
                                                }
                                            />
                                        </span>
                                        <span className="grid content-start gap-2">
                                            <ResultBar stats={m.results} />
                                            <OutcomeLegend
                                                stats={m.results}
                                                href={(result) =>
                                                    byResult(result, m.prefix)
                                                }
                                            />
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
                        <CoverageLegend
                            counts={current.coverage}
                            href={(level) => inMatrix(level)}
                        />
                        {filterBar}
                    </section>
                )}

                {matrix && filtering && matrix.length > 0 && (
                    <p className="muted" role="status" data-test="matrix-count">
                        {t('reports.matrix_count', { count: n(matrix.length) })}
                    </p>
                )}
                {matrix &&
                    (matrix.length === 0 ? (
                        <section className="card">
                            <div className="empty">{t('assets.no_match')}</div>
                        </section>
                    ) : (
                        stories
                            .filter(({ room }) => room > 0)
                            .map(({ story, epic, rows, room }) => (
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
                                                        epics.get(
                                                            epic.number,
                                                        ) ?? [],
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
                                        {rows.slice(0, room).map((row) => (
                                            <Row
                                                key={row.id}
                                                root={root}
                                                row={row}
                                            />
                                        ))}
                                    </ul>
                                </section>
                            ))
                    ))}
                {growing.more}
            </ProjectLayout>
        </>
    );
}

TraceabilityPage.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
