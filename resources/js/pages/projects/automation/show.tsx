import type { ReactNode } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { Bug, ChevronDown, ExternalLink, Trash2 } from 'lucide-react';
import { useState } from 'react';
import CopyKey from '@/components/copy-key';
import { Fact } from '@/components/asset-browser';
import { DeprecatedPill, PlatformLabel } from '@/components/asset-pills';
import {
    FailurePill,
    FlakyPill,
    formatDuration,
} from '@/components/automation/pills';
import FailurePoint from '@/components/automation/failure-point';
import EditRun from '@/components/automation/edit-run';
import ReportBar from '@/components/automation/report-bar';
import CodeText from '@/components/code-text';
import ConfirmDialog from '@/components/confirm-dialog';
import FilterBar from '@/components/filter-bar';
import { HistoryDialog } from '@/components/history-list';
import { BugDialog } from '@/components/runs/bug-forms';
import { AttachmentList } from '@/components/tickets/attachments';
import Pager from '@/components/pager';
import type { Paginated } from '@/components/pager';
import {
    OutcomeBadge,
    OutcomeLegend,
    ResultBar,
} from '@/components/runs/pills';
import { ticketUrl } from '@/components/tickets/ticket-card';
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
import type { Member } from '@/types/ticket';

const plain = (html: string | null) =>
    (html ?? '').replace(/<br\s*\/?>/gi, '\n');

const SHOW = ['', 'fail', 'flaky', 'unlinked', 'skipped', 'pass'] as const;

/** Mô tả kết quả thực tế của bug: bộ dữ liệu, bước hỏng, lỗi, và chỗ xem lại */
function bugActual(
    r: AutomationResult,
    run: AutomationRun,
    project: string,
    t: ReturnType<typeof useT>,
): string {
    return [
        r.params && `**${t('automation.params')}:** ${r.params}`,
        r.step && `**${t('automation.step')}:** ${r.step}`,
        r.error && `\`\`\`\n${r.error}\n\`\`\``,
        r.point &&
            `**${t('automation.failed_line')}:** ${
                r.point.url
                    ? `[${r.point.path}:${r.point.line}](${r.point.url})`
                    : `\`${r.point.path}:${r.point.line}\``
            }`,
        r.point &&
            r.point.code.length > 0 &&
            `\`\`\`${/\.(\w+)$/.exec(r.point.path)?.[1] ?? ''}\n${r.point.code
                .map((c) => `${c.bad ? '>' : ' '} ${c.line} | ${c.text}`)
                .join('\n')}\n\`\`\``,
        `[${run.key}](/projects/${project}/automation/${run.key})`,
    ]
        .filter(Boolean)
        .join('\n\n');
}

/** Một lần chạy automation: test hỏng đứng đầu, kèm thông báo lỗi và test case mà script phủ */
export default function AutomationShow({
    project,
    can,
    run,
    stats,
    results,
    filters,
    milestones,
    members,
    createBug,
    keep,
    reportMaxMb,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    run: AutomationRun;
    stats: AutomationStats;
    results: Paginated<AutomationResult>;
    filters: Record<'q' | 'show', string>;
    milestones: { id: number; slug: string; name: string }[];
    members: Member[];
    createBug: boolean;
    keep: number;
    reportMaxMb: number;
}) {
    const t = useT();
    const locale = useLocale();
    const root = `/projects/${project.code}`;
    const [deleting, setDeleting] = useState(false);
    const f = useFilters(`${root}/automation/${run.key}`, filters);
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
        ['runs.device', run.device],
        [
            'plans.milestone',
            run.milestone && (
                <Link
                    className="text-link"
                    href={`/projects/${project.code}/plans/${run.milestone.slug}`}
                >
                    {run.milestone.name}
                </Link>
            ),
        ],
        ['automation.run_id', run.external_code],
        ['automation.duration', formatDuration(run.duration_ms)],
        ['runs.date', formatDateTime(run.started_at, locale)],
        ['automation.sent_by', run.creator],
    ].filter(([, value]) => value) as [string, ReactNode][];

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
                                <CopyKey value={run.key} />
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
                                <EditRun
                                    project={project.code}
                                    run={run}
                                    milestones={milestones}
                                />
                            )}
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
                    <ReportBar
                        project={project.code}
                        run={run}
                        keep={keep}
                        maxMb={reportMaxMb}
                        canManage={can.manageRuns}
                    />
                    <dl className="facts facts-roomy">
                        {facts.map(([label, value]) => (
                            <Fact key={label} label={t(label)}>
                                {value}
                            </Fact>
                        ))}
                    </dl>
                </section>
                <section id="results" className="card grid scroll-mt-20 gap-4">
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
                                        {r.result === 'fail' &&
                                            r.failure_type && (
                                                <FailurePill
                                                    type={r.failure_type}
                                                />
                                            )}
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
                                    {r.params && (
                                        <span className="[overflow-wrap:anywhere]">
                                            <span className="text-[var(--muted)]">
                                                {t('automation.params')}:{' '}
                                            </span>
                                            {r.params}
                                        </span>
                                    )}
                                    {(r.file ?? r.variant) && (
                                        <span className="font-mono [overflow-wrap:anywhere] text-[var(--muted)]">
                                            {[r.file, r.variant]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </span>
                                    )}
                                    {r.step && (
                                        <span className="[overflow-wrap:anywhere]">
                                            <span className="text-[var(--muted)]">
                                                {t('automation.step')}:{' '}
                                            </span>
                                            {r.step}
                                        </span>
                                    )}
                                    {r.point && (
                                        <FailurePoint point={r.point} />
                                    )}
                                    {r.error && (
                                        <details
                                            className="accordion"
                                            open={results.total === 1}
                                        >
                                            <summary>
                                                {t('automation.error_text')}
                                                <ChevronDown
                                                    className="i dropdown__chev"
                                                    aria-hidden="true"
                                                />
                                            </summary>
                                            <div className="accordion__body">
                                                <pre className="m-0 max-h-96 overflow-auto font-mono [overflow-wrap:anywhere] whitespace-pre-wrap">
                                                    {[r.error, r.trace]
                                                        .filter(Boolean)
                                                        .join('\n\n')}
                                                </pre>
                                            </div>
                                        </details>
                                    )}
                                    {r.evidence.length > 0 && (
                                        <div
                                            className="grid gap-2"
                                            data-test="evidence"
                                        >
                                            <span className="font-semibold text-[var(--muted)]">
                                                {t('runs.evidence', {
                                                    count: r.evidence.length,
                                                })}
                                            </span>
                                            <AttachmentList
                                                project={project.code}
                                                items={r.evidence}
                                            />
                                        </div>
                                    )}
                                    {(r.bugs.length > 0 ||
                                        (r.case && createBug)) && (
                                        <span className="flex flex-wrap items-center gap-x-4 gap-y-2">
                                            {r.bugs.map((bug) => (
                                                <Link
                                                    key={bug.key}
                                                    className="flex min-w-0 items-center gap-2"
                                                    href={ticketUrl(
                                                        project.code,
                                                        bug.number,
                                                    )}
                                                    data-tip={bug.title}
                                                >
                                                    <Bug
                                                        className="size-4 shrink-0 text-[var(--fail)]"
                                                        aria-hidden="true"
                                                    />
                                                    <span className="code-chip">
                                                        {bug.key}
                                                    </span>
                                                </Link>
                                            ))}
                                            {r.case && createBug && (
                                                <BugDialog
                                                    project={project.code}
                                                    evidence={r.evidence}
                                                    members={members}
                                                    draft={{
                                                        title: r.scenario
                                                            ? r.scenario
                                                            : r.title,
                                                        priority:
                                                            r.case.priority ??
                                                            'medium',
                                                        assignee_id: String(
                                                            r.case
                                                                .assignee_id ??
                                                                '',
                                                        ),
                                                        environment: [
                                                            run.environment,
                                                            r.variant,
                                                        ]
                                                            .filter(Boolean)
                                                            .join(' | '),
                                                        build: run.build ?? '',
                                                        steps: plain(
                                                            r.case.steps,
                                                        ),
                                                        expected: plain(
                                                            r.case.expected,
                                                        ),
                                                        actual: bugActual(
                                                            r,
                                                            run,
                                                            project.code,
                                                            t,
                                                        ),
                                                        platform: run.platform,
                                                        test_case_id: r.case.id,
                                                        automation_result_id:
                                                            r.id,
                                                    }}
                                                    trigger={
                                                        <Button
                                                            variant="outline"
                                                            size="sm"
                                                            data-test="create-bug"
                                                        >
                                                            <Bug />
                                                            {t('bugs.create')}
                                                        </Button>
                                                    }
                                                />
                                            )}
                                            {r.case &&
                                                createBug &&
                                                r.bugs.length > 0 && (
                                                    <span className="muted">
                                                        {t('bugs.already_open')}
                                                    </span>
                                                )}
                                        </span>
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
                        router.delete(`${root}/automation/${run.key}`)
                    }
                />
            )}
        </>
    );
}

AutomationShow.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
