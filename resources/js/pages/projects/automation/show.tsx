import { Head, Link, router } from '@inertiajs/react';
import { ChevronDown, ExternalLink, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { Fact } from '@/components/asset-browser';
import { DeprecatedPill, PlatformLabel } from '@/components/asset-pills';
import { FlakyPill, formatDuration } from '@/components/automation/pills';
import CodeText from '@/components/code-text';
import ConfirmDialog from '@/components/confirm-dialog';
import FilterBar from '@/components/filter-bar';
import { HistoryDialog } from '@/components/history-list';
import Pager from '@/components/pager';
import type { Paginated } from '@/components/pager';
import {
    OutcomeBadge,
    OutcomeLegend,
    ResultBar,
} from '@/components/runs/pills';
import { Button } from '@/components/ui/button';
import { useFilters } from '@/hooks/use-filters';
import ProjectLayout from '@/layouts/project-layout';
import { formatDateTime } from '@/lib/audit';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import type {
    AutomationResult,
    AutomationRun,
    AutomationStats,
} from '@/types/automation';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';

const SHOW = ['', 'fail', 'flaky', 'unlinked', 'skipped', 'pass'] as const;

/** Một lần chạy automation: test hỏng đứng đầu, kèm thông báo lỗi và test case mà script phủ */
export default function AutomationShow({
    project,
    can,
    run,
    stats,
    results,
    filters,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    run: AutomationRun;
    stats: AutomationStats;
    results: Paginated<AutomationResult>;
    filters: Record<'q' | 'show', string>;
}) {
    const t = useT();
    const locale = useLocale();
    const root = `/projects/${project.code}`;
    const [deleting, setDeleting] = useState(false);
    const f = useFilters(`${root}/automation/${run.number}`, filters);
    const count = {
        '': stats.total,
        fail: stats.fail,
        flaky: stats.flaky,
        unlinked: stats.unlinked,
        skipped: stats.skipped,
        pass: stats.pass,
    };
    const facts = [
        ['automation.branch', run.branch],
        ['automation.commit', run.commit?.slice(0, 12)],
        ['runs.build', run.build],
        ['runs.environment', run.environment],
        ['automation.run_id', run.external_code],
        ['automation.duration', formatDuration(run.duration_ms)],
        ['runs.date', formatDateTime(run.started_at, locale)],
        ['automation.sent_by', run.creator],
    ].filter(([, value]) => value) as [string, string][];

    return (
        <>
            <Head title={`${run.key} · ${run.name}`} />
            <ProjectLayout
                project={project}
                can={can}
                back={`${root}/automation`}
            >
                <section className="card grid gap-5">
                    <header className="flex flex-wrap items-start justify-between gap-4">
                        <div className="grid min-w-0 gap-2">
                            <span className="flex flex-wrap items-center gap-3">
                                <span className="code-chip">{run.key}</span>
                                <span className="tag">
                                    {t(`automation.format.${run.format}`)}
                                </span>
                                {run.platform && (
                                    <PlatformLabel platform={run.platform} />
                                )}
                            </span>
                            <h2 className="[overflow-wrap:anywhere]">
                                {run.name}
                            </h2>
                        </div>
                        <div className="ml-auto flex flex-wrap justify-end gap-2">
                            <HistoryDialog
                                projectCode={project.code}
                                type="automation_run"
                                id={run.id}
                                itemKey={run.key}
                            />
                            {can.manageRuns && (
                                <Button
                                    variant="ghost-danger"
                                    size="sm"
                                    data-test="delete-automation"
                                    onClick={() => setDeleting(true)}
                                >
                                    <Trash2 />
                                    {t('common.delete')}
                                </Button>
                            )}
                            {run.ci_url && (
                                <Button variant="outline" size="sm" asChild>
                                    <a
                                        href={run.ci_url}
                                        target="_blank"
                                        rel="noreferrer"
                                    >
                                        <ExternalLink />
                                        {t('automation.open_ci')}
                                    </a>
                                </Button>
                            )}
                        </div>
                    </header>
                    <div className="grid gap-2">
                        <ResultBar stats={stats} />
                        <OutcomeLegend stats={stats} />
                    </div>
                    <dl className="facts facts-roomy">
                        {facts.map(([label, value]) => (
                            <Fact key={label} label={t(label)}>
                                {value}
                            </Fact>
                        ))}
                    </dl>
                </section>
                <section className="card grid gap-4">
                    <FilterBar
                        id="automation-results"
                        search={{
                            id: 'result-q',
                            value: f.q,
                            placeholder: t('automation.search_results'),
                            onChange: f.setQ,
                            onSubmit: () => f.apply({}),
                        }}
                        quick={
                            <span
                                className="flex flex-wrap gap-2"
                                role="group"
                                aria-label={t('assets.filters')}
                            >
                                {SHOW.filter(
                                    (show) => show === '' || count[show] > 0,
                                ).map((show) => (
                                    <button
                                        key={show}
                                        type="button"
                                        className="chip"
                                        aria-pressed={filters.show === show}
                                        data-test={`show-${show || 'all'}`}
                                        onClick={() => f.apply({ show })}
                                    >
                                        {t(`automation.show.${show || 'all'}`)}{' '}
                                        {formatNumber(count[show], locale)}
                                    </button>
                                ))}
                            </span>
                        }
                    />
                    {stats.unlinked > 0 && filters.show === 'unlinked' && (
                        <div className="callout callout-blue">
                            <span>
                                <CodeText
                                    text={t('automation.unlinked_help', {
                                        code: project.code,
                                    })}
                                />
                            </span>
                        </div>
                    )}
                    {results.data.length === 0 ? (
                        <div className="empty">{t('assets.no_match')}</div>
                    ) : (
                        <ul className="grid gap-0" data-test="results">
                            {results.data.map((r) => (
                                <li
                                    key={r.id}
                                    className="grid gap-2 border-t border-[var(--border)] py-4 first:border-t-0"
                                >
                                    <span className="flex flex-wrap items-center gap-x-3 gap-y-2">
                                        <OutcomeBadge result={r.result} />
                                        {r.key &&
                                            (r.known ? (
                                                <Link
                                                    className="code-chip"
                                                    href={`${root}/test-cases?open=${r.key}`}
                                                >
                                                    {r.key}
                                                </Link>
                                            ) : (
                                                <span className="code-chip">
                                                    {r.key}
                                                </span>
                                            ))}
                                        {r.is_flaky && <FlakyPill />}
                                        {r.deprecated && <DeprecatedPill />}
                                        {r.key && !r.known && (
                                            <span className="pill pill-no-dot pill-amber">
                                                {t('automation.unknown_case')}
                                            </span>
                                        )}
                                        <span className="text-[var(--muted)]">
                                            {formatDuration(r.duration_ms)}
                                        </span>
                                        {r.retries > 0 && (
                                            <span className="text-[var(--muted)]">
                                                {t('automation.retries', {
                                                    count: r.retries,
                                                })}
                                            </span>
                                        )}
                                    </span>
                                    <strong className="[overflow-wrap:anywhere]">
                                        {r.title}
                                    </strong>
                                    {(r.file ?? r.variant) && (
                                        <span className="font-mono [overflow-wrap:anywhere] text-[var(--muted)]">
                                            {[r.file, r.variant]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </span>
                                    )}
                                    {r.error && (
                                        <details className="accordion">
                                            <summary>
                                                {t('automation.error_text')}
                                                <ChevronDown
                                                    className="i dropdown__chev"
                                                    aria-hidden="true"
                                                />
                                            </summary>
                                            <div className="accordion__body">
                                                <pre className="m-0 max-h-96 overflow-auto font-mono [overflow-wrap:anywhere] whitespace-pre-wrap">
                                                    {r.error}
                                                </pre>
                                            </div>
                                        </details>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                    <Pager page={results} />
                </section>
            </ProjectLayout>
            {deleting && (
                <ConfirmDialog
                    title={t('runs.delete_title', { key: run.key })}
                    description={t('automation.delete_help')}
                    confirm={t('common.delete')}
                    onClose={() => setDeleting(false)}
                    onConfirm={() =>
                        router.delete(`${root}/automation/${run.number}`)
                    }
                />
            )}
        </>
    );
}

AutomationShow.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
