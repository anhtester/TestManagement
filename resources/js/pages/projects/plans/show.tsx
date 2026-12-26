import { formatDateTime } from '@/lib/audit';
import { Head, Link, router } from '@inertiajs/react';
import { CirclePlay, Gavel, Pencil, Trash2 } from 'lucide-react';
import { useState } from 'react';
import CopyKey from '@/components/copy-key';
import { PlatformLabel } from '@/components/asset-pills';
import ConfirmDialog from '@/components/confirm-dialog';
import DownloadButton from '@/components/download-button';
import { HistoryDialog } from '@/components/history-list';
import InputError from '@/components/input-error';
import SecretWarning from '@/components/tickets/secret-warning';
import Markdown from '@/components/markdown';
import {
    MilestoneStatusPill,
    RecommendationPill,
} from '@/components/plans/pills';
import ReleaseReport from '@/components/plans/release-report';
import {
    OutcomeLegend,
    ResultBar,
    RunStatusPill,
    SeverityDot,
} from '@/components/runs/pills';
import { TicketStatusPill, TypeIcon } from '@/components/tickets/pills';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { useSending } from '@/hooks/use-sending';
import ProjectLayout from '@/layouts/project-layout';
import { formatDate, formatNumber, useLocale, useT } from '@/lib/i18n';
import type { Platform } from '@/types/asset';
import type {
    Decision,
    Milestone,
    MilestoneSummary,
    ReleaseReportData,
} from '@/types/plan';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';
import type { RunStats, Severity } from '@/types/run';
import type {
    StatusInfo,
    TicketStatus,
    TicketType,
    TypeInfo,
} from '@/types/ticket';

type Detail = Milestone & {
    description: string | null;
    objectives: string | null;
    out_of_scope: string | null;
    creator: string | null;
    criteria_changed_at: string | null;
    decision_note: string | null;
    decided_by: string | null;
    decided_at: string | null;
    decision_snapshot: MilestoneSummary | null;
    scope: { module: { prefix: string; name: string }; platform: Platform }[];
};

const DECISIONS: Decision[] = ['go', 'conditional', 'no_go'];

function DecideDialog({
    url,
    milestone,
    suggested,
    onClose,
}: {
    url: string;
    milestone: Detail;
    suggested: Decision | null;
    onClose: () => void;
}) {
    const t = useT();
    const sending = useSending();
    const [decision, setDecision] = useState<Decision | null>(
        milestone.decision ?? suggested,
    );
    const [note, setNote] = useState(milestone.decision_note ?? '');
    const [finish, setFinish] = useState(milestone.status === 'done');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const save = (accept = false) =>
        router.post(
            url,
            {
                decision,
                note,
                finish,
                ...(accept ? { accept_secret: true } : {}),
            },
            {
                preserveScroll: true,
                onSuccess: onClose,
                onError: setErrors,
            },
        );

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogTitle>{t('plans.decide')}</DialogTitle>
                <DialogDescription>{t('plans.decide_help')}</DialogDescription>
                <div className="grid gap-5">
                    <div
                        className="flex flex-wrap gap-2"
                        role="group"
                        aria-label={t('plans.decide')}
                    >
                        {DECISIONS.map((value) => (
                            <button
                                key={value}
                                type="button"
                                className="chip"
                                aria-pressed={decision === value}
                                data-test={`decide-${value}`}
                                onClick={() => setDecision(value)}
                            >
                                {t(`plans.recommend.${value}`)}
                            </button>
                        ))}
                    </div>
                    <div className="field">
                        <Label htmlFor="decide-note">
                            {t('plans.decision_note')}
                        </Label>
                        <Textarea
                            id="decide-note"
                            rows={4}
                            maxLength={5000}
                            value={note}
                            placeholder={t('plans.decision_placeholder')}
                            aria-invalid={errors.note ? true : undefined}
                            onChange={(e) => setNote(e.target.value)}
                        />
                        <InputError message={errors.note} />
                        <SecretWarning
                            message={errors.secret}
                            disabled={sending}
                            onAccept={() => save(true)}
                        />
                    </div>
                    <label className="check">
                        <Checkbox
                            checked={finish}
                            onCheckedChange={(on) => setFinish(on === true)}
                        />
                        <span>{t('plans.finish')}</span>
                    </label>
                </div>
                <DialogFooter className="gap-2">
                    <Button variant="neutral" onClick={onClose}>
                        {t('common.cancel')}
                    </Button>
                    <Button
                        variant="success"
                        data-test="save-decision"
                        disabled={decision === null || sending}
                        onClick={() => save()}
                    >
                        {sending && <Spinner />}
                        {t('plans.decide_confirm')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

export default function MilestoneShow({
    project,
    can,
    milestone: m,
    report,
    runs,
    automation,
    tickets,
    decide,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    milestone: Detail;
    report: ReleaseReportData;
    runs: {
        number: number;
        key: string;
        name: string | null;
        status: 'open' | 'done';
        platform: Platform;
        date: string | null;
        stats: RunStats;
    }[];
    automation: {
        key: string;
        name: string;
        date: string;
        has_report: boolean;
        stats: RunStats;
    }[];
    tickets: {
        total: number;
        open: number;
        items: {
            number: number;
            key: string;
            type: TicketType;
            type_info: TypeInfo | null;
            title: string | null;
            status: TicketStatus;
            status_info: StatusInfo | null;
            severity: Severity | null;
            assignee: string | null;
        }[];
    };
    decide: boolean;
}) {
    const t = useT();
    const locale = useLocale();
    const root = `/projects/${project.code}`;
    const base = `${root}/plans`;
    const [deciding, setDeciding] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const texts = [
        ['objectives', m.objectives],
        ['out_of_scope', m.out_of_scope],
        ['description', m.description],
    ].filter(([, text]) => text) as [string, string][];
    const dates = [
        m.version,
        m.starts_on &&
            t('plans.from', { date: formatDate(m.starts_on, locale) }),
        m.due_on && t('plans.due', { date: formatDate(m.due_on, locale) }),
    ].filter(Boolean);

    return (
        <>
            <Head title={`${m.name} · ${project.code}`} />
            <ProjectLayout project={project} can={can} back={base}>
                <section className="card grid gap-5">
                    <header className="flex flex-wrap items-start justify-between gap-4">
                        <div className="grid min-w-0 gap-2">
                            <span className="flex flex-wrap items-center gap-2">
                                <CopyKey value={m.slug} />
                                <MilestoneStatusPill status={m.status} />
                            </span>
                            <h2 className="[overflow-wrap:anywhere]">
                                {m.name}
                            </h2>
                            {dates.length > 0 && (
                                <span className="text-[var(--muted)]">
                                    {dates.join(' · ')}
                                </span>
                            )}
                        </div>
                        <div className="ml-auto flex flex-wrap justify-end gap-2">
                            <HistoryDialog
                                projectCode={project.code}
                                type="milestone"
                                id={m.id}
                                itemKey={m.name}
                            />
                            {can.managePlans && (
                                <>
                                    <Button
                                        variant="ghost-danger"
                                        size="sm"
                                        data-test="delete-milestone"
                                        onClick={() => setDeleting(true)}
                                    >
                                        <Trash2 />
                                        {t('common.delete')}
                                    </Button>
                                    <Button variant="outline" size="sm" asChild>
                                        <Link
                                            href={`${base}/${m.slug}/edit`}
                                            data-test="edit-milestone"
                                        >
                                            <Pencil />
                                            {t('plans.edit')}
                                        </Link>
                                    </Button>
                                </>
                            )}
                            <DownloadButton
                                variant="outline"
                                size="sm"
                                href={`${base}/${m.slug}/report.md`}
                                data-test="export-report"
                                data-tip={t('plans.export_help')}
                            >
                                {t('plans.export')}
                            </DownloadButton>
                            {can.manageRuns && (
                                <Button variant="outline" size="sm" asChild>
                                    <Link
                                        href={`${root}/runs/new?milestone=${m.id}`}
                                    >
                                        <CirclePlay />
                                        {t('runs.create')}
                                    </Link>
                                </Button>
                            )}
                            {decide && (
                                <Button
                                    size="sm"
                                    variant="success"
                                    data-test="decide"
                                    onClick={() => setDeciding(true)}
                                >
                                    <Gavel />
                                    {t('plans.decide')}
                                </Button>
                            )}
                        </div>
                    </header>
                    {m.decision && (
                        <div className="callout" data-test="decision">
                            <div className="grid gap-2">
                                <span className="flex flex-wrap items-center gap-3">
                                    <strong>{t('plans.decision')}</strong>
                                    <RecommendationPill value={m.decision} />
                                    <span className="text-[var(--muted)]">
                                        {[
                                            m.decided_by,
                                            m.decided_at &&
                                                formatDate(
                                                    m.decided_at,
                                                    locale,
                                                ),
                                        ]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </span>
                                </span>
                                <span className="whitespace-pre-line">
                                    {m.decision_note}
                                </span>
                                {m.decision_snapshot && (
                                    <span className="text-[var(--muted)]">
                                        {t('plans.snapshot', {
                                            met: m.decision_snapshot.met,
                                            total: m.decision_snapshot.criteria,
                                            rate:
                                                m.decision_snapshot.rate ===
                                                null
                                                    ? '-'
                                                    : `${formatNumber(m.decision_snapshot.rate, locale)}%`,
                                            bugs: m.decision_snapshot.bugs,
                                        })}
                                    </span>
                                )}
                            </div>
                        </div>
                    )}
                    <div className="grid gap-2">
                        <strong>{t('plans.scope')}</strong>
                        {m.scope.length === 0 ? (
                            <span className="text-[var(--muted)]">
                                {t('plans.scope_all')}
                            </span>
                        ) : (
                            <span className="flex flex-wrap gap-2">
                                {m.scope.map((p) => (
                                    <span
                                        key={`${p.module.prefix}-${p.platform}`}
                                        className="tag"
                                    >
                                        {p.module.name} ·{' '}
                                        {t(`assets.platform.${p.platform}`)}
                                    </span>
                                ))}
                            </span>
                        )}
                    </div>
                    {texts.map(([label, text]) => (
                        <div key={label} className="grid gap-1">
                            <strong>{t(`plans.${label}`)}</strong>
                            <Markdown rich text={text} />
                        </div>
                    ))}
                </section>

                <ReleaseReport
                    project={project.code}
                    slug={m.slug}
                    report={report}
                    canDecide={decide}
                    canManage={can.managePlans}
                />

                {tickets.total > 0 && (
                    <section className="card grid gap-5" data-test="tickets">
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <h3>{t('plans.tickets')}</h3>
                            <Link
                                className="text-link"
                                href={`${root}/tickets/list?milestone=${encodeURIComponent(m.slug)}`}
                            >
                                {t('plans.tickets_all')}
                            </Link>
                        </div>
                        <p className="muted">
                            {tickets.open === 0
                                ? t('plans.tickets_done')
                                : t('plans.tickets_open', {
                                      open: formatNumber(tickets.open, locale),
                                      total: formatNumber(
                                          tickets.total,
                                          locale,
                                      ),
                                  })}
                        </p>
                        {tickets.items.length > 0 && (
                            <ul className="grid gap-4">
                                {tickets.items.map((w) => (
                                    <li key={w.number} className="grid gap-1">
                                        <span className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                            <TypeIcon
                                                type={w.type}
                                                info={w.type_info}
                                            />
                                            <Link
                                                className="code-chip"
                                                href={`${root}/ticket/${w.key}`}
                                            >
                                                {w.key}
                                            </Link>
                                            <TicketStatusPill
                                                status={w.status}
                                                info={w.status_info}
                                            />
                                            {w.severity && (
                                                <SeverityDot
                                                    severity={w.severity}
                                                />
                                            )}
                                            <span className="text-[var(--muted)]">
                                                {w.assignee ??
                                                    t('tickets.unassigned')}
                                            </span>
                                        </span>
                                        <Link
                                            className="text-link"
                                            href={`${root}/ticket/${w.key}`}
                                        >
                                            {w.title}
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                )}
                {runs.length > 0 && (
                    <section className="card grid gap-5">
                        <h3>{t('plans.runs')}</h3>
                        <ul className="grid gap-5">
                            {runs.map((r) => (
                                <li key={r.number} className="grid gap-2">
                                    <span className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                        <Link
                                            className="code-chip"
                                            href={`${root}/run/${r.key}`}
                                        >
                                            {r.key}
                                        </Link>
                                        <RunStatusPill status={r.status} />
                                        <PlatformLabel platform={r.platform} />
                                        {r.date && (
                                            <span className="text-[var(--muted)]">
                                                {formatDateTime(r.date, locale)}
                                            </span>
                                        )}
                                    </span>
                                    <Link
                                        className="text-link"
                                        href={`${root}/run/${r.key}`}
                                    >
                                        {r.name}
                                    </Link>
                                    <ResultBar stats={r.stats} />
                                    <OutcomeLegend
                                        stats={r.stats}
                                        href={(show) =>
                                            `${root}/run/${r.key}?show=${show}`
                                        }
                                    />
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
                {automation.length > 0 && (
                    <section className="card grid gap-5">
                        <h3>{t('plans.automation_runs')}</h3>
                        <ul className="grid gap-5">
                            {automation.map((r) => (
                                <li key={r.key} className="grid gap-2">
                                    <span className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                        <Link
                                            className="code-chip"
                                            href={`${root}/automation/${r.key}`}
                                        >
                                            {r.key}
                                        </Link>
                                        <span className="text-[var(--muted)]">
                                            {formatDateTime(r.date, locale)}
                                        </span>
                                        {r.has_report && (
                                            <Link
                                                className="text-link"
                                                href={`${root}/automation/${r.key}/report`}
                                            >
                                                {t('automation.report.open')}
                                            </Link>
                                        )}
                                    </span>
                                    <Link
                                        className="text-link"
                                        href={`${root}/automation/${r.key}`}
                                    >
                                        {r.name}
                                    </Link>
                                    <ResultBar stats={r.stats} />
                                    <OutcomeLegend
                                        stats={r.stats}
                                        href={(show) =>
                                            `${root}/automation/${r.key}?show=${show}`
                                        }
                                    />
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </ProjectLayout>
            {deciding && (
                <DecideDialog
                    url={`${base}/${m.slug}/decision`}
                    milestone={m}
                    suggested={
                        report.recommendation === 'no_data'
                            ? null
                            : report.recommendation
                    }
                    onClose={() => setDeciding(false)}
                />
            )}
            {deleting && (
                <ConfirmDialog
                    title={t('plans.delete_title', { name: m.name })}
                    description={t('plans.delete_help')}
                    confirm={t('common.delete')}
                    onClose={() => setDeleting(false)}
                    onConfirm={() => router.delete(`${base}/${m.slug}`)}
                />
            )}
        </>
    );
}

MilestoneShow.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
