import { Head, Link } from '@inertiajs/react';
import { ChartNoAxesColumn, CircleX, Gauge, Shuffle } from 'lucide-react';
import { platformIcon } from '@/components/asset-pills';
import { FlakyPill } from '@/components/automation/pills';
import RunChart from '@/components/automation/run-chart';
import type { ChartRun } from '@/components/automation/run-chart';
import ColumnMenu from '@/components/column-menu';
import DataTable from '@/components/data-table';
import FilterBar from '@/components/filter-bar';
import FilterSelect from '@/components/filter-select';
import Markdown from '@/components/markdown';
import Pager from '@/components/pager';
import type { Paginated } from '@/components/pager';
import { OutcomeIcon } from '@/components/runs/pills';
import { Stat } from '@/components/runs/progress';
import SubTabs from '@/components/sub-tabs';
import { Combobox } from '@/components/ui/combobox';
import { Label } from '@/components/ui/label';
import { useColumns } from '@/hooks/use-columns';
import { useFilters } from '@/hooks/use-filters';
import ProjectLayout from '@/layouts/project-layout';
import { formatDate, formatNumber, useLocale, useT } from '@/lib/i18n';
import { listUrl } from '@/lib/list-url';
import { percent } from '@/lib/percent';
import { automationPages } from '@/lib/project-tabs';
import type { AutomationOutcome } from '@/types/automation';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';
import type { ModuleRef } from '@/types/ticket';

type Row = {
    id: string;
    key: string;
    title: string | null;
    module: string | null;
    /** false: script mang TC ID chưa có trong hệ thống */
    known: boolean;
    ran: number;
    pass: number;
    fail: number;
    flaky: boolean;
    /** Kết quả ở từng lần chạy, cùng thứ tự với runs; null: lần đó không chạy test case này */
    cells: (AutomationOutcome | null)[];
};

/** Nhiều lần chạy đặt cạnh nhau: số của từng lần, và kết quả từng test case qua các lần */
export default function AutomationHistory({
    project,
    can,
    runs,
    cases,
    summary,
    total,
    range,
    filters,
    modules,
    branches,
    milestones,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    runs: ChartRun[];
    cases: Paginated<Row>;
    summary: { cases: number; failed: number; flaky: number };
    /** Mọi lần chạy của dự án, không theo bộ lọc */
    total: number;
    range: { options: number[]; default: number };
    filters: Record<
        'q' | 'last' | 'platform' | 'branch' | 'milestone' | 'module' | 'show',
        string
    >;
    modules: ModuleRef[];
    branches: string[];
    milestones: { slug: string; name: string }[];
}) {
    const t = useT();
    const locale = useLocale();
    const root = `/projects/${project.code}`;
    const auto = `${root}/automation`;
    const base = `${auto}/history`;
    const f = useFilters(base, filters);
    const n = (value: number) => formatNumber(value, locale);
    const sum = (key: 'pass' | 'fail' | 'unlinked') =>
        runs.reduce((all, r) => all + r.stats[key], 0);
    const [pass, fail, unlinked] = [sum('pass'), sum('fail'), sum('unlinked')];
    /** Danh sách bên dưới đúng bằng con số trên thẻ: giữ nguyên các lần chạy đang xét */
    const show = (value: string) =>
        listUrl(base, { ...filters, q: '', show: value });
    const columns = useColumns<Row>('automation-history', [
        {
            id: 'case',
            sort: true,
            label: t('audit.type.test_case'),
            headClass: 'w-[34%]',
            cell: (c) => (
                <>
                    <span className="flex flex-wrap items-center gap-2">
                        {c.known ? (
                            <Link
                                className="code-chip"
                                href={`${root}/test-cases?open=${c.key}`}
                            >
                                {c.key}
                            </Link>
                        ) : (
                            <span
                                className="code-chip"
                                data-tip={t('automation.unknown_case')}
                            >
                                {c.key}
                            </span>
                        )}
                        {c.flaky && <FlakyPill />}
                    </span>
                    <span className="mt-1 block">
                        <Markdown inline text={c.title} />
                    </span>
                </>
            ),
        },
        {
            id: 'fail',
            sort: true,
            sortFirst: 'desc',
            label: t('automation.history.failed_times'),
            className: 'whitespace-nowrap text-right',
            cell: (c) =>
                t('automation.history.of', { part: n(c.fail), all: n(c.ran) }),
        },
        {
            id: 'rate',
            sort: true,
            label: t('automation.history.rate'),
            className: 'whitespace-nowrap text-right',
            cell: (c) =>
                c.pass + c.fail === 0
                    ? '—'
                    : `${percent(c.pass, c.pass + c.fail)}%`,
        },
        {
            id: 'runs',
            label: t('automation.history.each'),
            cell: (c) => (
                <span className="run-cells">
                    {c.cells.map((result, i) => {
                        const run = runs[i];
                        const tip = `${run.key} · ${formatDate(run.started_at, locale)} · ${t(result ? `runs.outcome.${result}` : 'automation.history.not_run')}`;

                        return result ? (
                            <Link
                                key={run.key}
                                href={`${auto}/${run.key}?q=${c.key}`}
                                data-tip={tip}
                                aria-label={tip}
                            >
                                <OutcomeIcon result={result} />
                            </Link>
                        ) : (
                            <span
                                key={run.key}
                                className="is-none"
                                data-tip={tip}
                            />
                        );
                    })}
                </span>
            ),
        },
    ]);

    return (
        <>
            <Head title={`${t('automation.history')} · ${project.code}`} />
            <ProjectLayout project={project} can={can}>
                <SubTabs
                    pages={automationPages(project.code)}
                    label={t('automation.nav')}
                />
                {total === 0 ? (
                    <section className="card">
                        <div className="empty">
                            <span
                                className="stat__icon tone-blue"
                                aria-hidden="true"
                            >
                                <ChartNoAxesColumn />
                            </span>
                            <strong className="text-[var(--text)]">
                                {t('automation.empty')}
                            </strong>
                        </div>
                    </section>
                ) : (
                    <>
                        <section className="card grid gap-4">
                            <FilterBar
                                id="automation-history"
                                search={{
                                    id: 'automation-history-q',
                                    value: f.q,
                                    placeholder: t('automation.search_cases'),
                                    onChange: f.setQ,
                                    onSubmit: () => f.apply({}),
                                }}
                                active={f.active}
                                onClear={f.filtered ? f.clear : undefined}
                                end={<ColumnMenu columns={columns} />}
                            >
                                <div className="field">
                                    <Label htmlFor="history-last">
                                        {t('automation.history.range')}
                                    </Label>
                                    <Combobox
                                        id="history-last"
                                        value={
                                            filters.last ||
                                            String(range.default)
                                        }
                                        onChange={(last) =>
                                            f.apply({
                                                last:
                                                    last ===
                                                    String(range.default)
                                                        ? ''
                                                        : last,
                                            })
                                        }
                                        options={range.options.map((count) => ({
                                            value: String(count),
                                            label: t('automation.recent', {
                                                count,
                                            }),
                                        }))}
                                    />
                                </div>
                                <FilterSelect
                                    id="history-branch"
                                    searchable={branches.length > 7}
                                    label={t('automation.branch')}
                                    value={filters.branch}
                                    options={branches.map((value) => ({
                                        value,
                                        label: value,
                                    }))}
                                    onChange={(branch) => f.apply({ branch })}
                                />
                                <FilterSelect
                                    id="history-milestone"
                                    searchable={milestones.length > 7}
                                    label={t('automation.history.milestone')}
                                    value={filters.milestone}
                                    options={milestones.map((m) => ({
                                        value: m.slug,
                                        label: m.name,
                                    }))}
                                    onChange={(milestone) =>
                                        f.apply({ milestone })
                                    }
                                />
                                <FilterSelect
                                    id="history-platform"
                                    label={t('audit.field.platform')}
                                    value={filters.platform}
                                    options={['web', 'mobile', 'api'].map(
                                        (value) => ({
                                            value,
                                            label: t(
                                                `assets.platform.${value}`,
                                            ),
                                            icon: platformIcon(value),
                                        }),
                                    )}
                                    onChange={(platform) =>
                                        f.apply({ platform })
                                    }
                                />
                                <FilterSelect
                                    id="history-module"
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
                                    id="history-show"
                                    label={t('automation.history.show')}
                                    value={filters.show}
                                    options={[
                                        {
                                            value: 'fail',
                                            label: t(
                                                'automation.history.failed',
                                            ),
                                        },
                                        {
                                            value: 'flaky',
                                            label: t('automation.flaky'),
                                        },
                                    ]}
                                    onChange={(value) =>
                                        f.apply({ show: value })
                                    }
                                />
                            </FilterBar>
                            {runs.length === 0 ? (
                                <div className="empty">
                                    {t('assets.no_match')}
                                </div>
                            ) : (
                                <div data-tour="automation-history">
                                    <RunChart runs={runs} base={auto} />
                                </div>
                            )}
                        </section>
                        {runs.length > 0 && (
                            <>
                                <div className="stats">
                                    <Stat
                                        icon={ChartNoAxesColumn}
                                        tone="tone-blue"
                                        value={`${n(runs.length)} / ${n(total)}`}
                                        label={t('automation.history.runs')}
                                    >
                                        {formatDate(runs[0].started_at, locale)}{' '}
                                        –{' '}
                                        {formatDate(
                                            runs[runs.length - 1].started_at,
                                            locale,
                                        )}
                                    </Stat>
                                    <Stat
                                        icon={Gauge}
                                        tone="tone-green"
                                        value={`${percent(pass, pass + fail)}%`}
                                        label={t('automation.history.rate')}
                                    >
                                        {t('automation.history.rate_help', {
                                            pass: n(pass),
                                            fail: n(fail),
                                        })}
                                    </Stat>
                                    <Stat
                                        icon={CircleX}
                                        tone="tone-red"
                                        value={`${n(summary.failed)} / ${n(summary.cases)}`}
                                        label={t('automation.history.failed')}
                                        href={show('fail')}
                                    >
                                        {t('automation.history.failed_help')}
                                    </Stat>
                                    <Stat
                                        icon={Shuffle}
                                        tone="tone-orange"
                                        value={n(summary.flaky)}
                                        label={t('automation.flaky')}
                                        href={show('flaky')}
                                    >
                                        {t('automation.flaky_help', {
                                            count: runs.length,
                                        })}
                                    </Stat>
                                </div>
                                <section className="card grid gap-4">
                                    <p className="muted" aria-live="polite">
                                        {t('automation.total_cases', {
                                            count: n(cases.total),
                                        })}
                                        {unlinked > 0 &&
                                            ` · ${t('automation.history.unlinked', { count: n(unlinked) })}`}
                                    </p>
                                    {cases.data.length === 0 ? (
                                        <div className="empty">
                                            {t('assets.no_match')}
                                        </div>
                                    ) : (
                                        <DataTable
                                            columns={columns}
                                            rows={cases.data}
                                            minWidth={760 + runs.length * 24}
                                        />
                                    )}
                                    <Pager page={cases} />
                                </section>
                            </>
                        )}
                    </>
                )}
            </ProjectLayout>
        </>
    );
}

AutomationHistory.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
