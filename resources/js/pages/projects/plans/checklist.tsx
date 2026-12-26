import ItemText from '@/components/item-text';
import { formatDateTime } from '@/lib/audit';
import { Head, Link, router } from '@inertiajs/react';
import { ClipboardCheck, Flag, Play, Trash2 } from 'lucide-react';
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
    OUTCOME,
    OutcomeBadge,
    OutcomeLegend,
    ResultBar,
    RunStatusPill,
} from '@/components/runs/pills';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { useSending } from '@/hooks/use-sending';
import ProjectLayout from '@/layouts/project-layout';
import { useLocale, useT } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type {
    Checklist,
    ChecklistItem,
    ChecklistRun,
    ItemState,
    MilestoneRef,
} from '@/types/plan';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';
import { OUTCOMES } from '@/types/run';
import type { Outcome } from '@/types/run';

type Result = { result: Outcome; note: string | null; by: string | null };

function StartDialog({
    url,
    milestones,
    onClose,
}: {
    url: string;
    milestones: MilestoneRef[];
    onClose: () => void;
}) {
    const t = useT();
    const sending = useSending();
    const [data, setData] = useState({
        environment: '',
        build: '',
        milestone_id: '',
    });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const start = (accept = false) =>
        router.post(
            url,
            {
                ...data,
                milestone_id: data.milestone_id || null,
                ...(accept ? { accept_secret: true } : {}),
            },
            { onSuccess: onClose, onError: setErrors },
        );

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogTitle>{t('checklists.start')}</DialogTitle>
                <DialogDescription>
                    {t('checklists.start_help')}
                </DialogDescription>
                <div className="grid gap-5">
                    {(['environment', 'build'] as const).map((name) => (
                        <div className="field" key={name}>
                            <Label htmlFor={`start-${name}`}>
                                {t(`runs.${name}`)}
                            </Label>
                            <Input
                                id={`start-${name}`}
                                maxLength={name === 'build' ? 255 : 500}
                                value={data[name]}
                                placeholder={t(`runs.${name}_placeholder`)}
                                onChange={(e) =>
                                    setData({ ...data, [name]: e.target.value })
                                }
                            />
                            <InputError message={errors[name]} />
                        </div>
                    ))}
                    {milestones.length > 0 && (
                        <div className="field">
                            <Label htmlFor="start-milestone">
                                {t('plans.milestone')}
                            </Label>
                            <Combobox
                                id="start-milestone"
                                value={data.milestone_id}
                                options={[
                                    { value: '', label: t('plans.none') },
                                    ...milestones.map((m) => ({
                                        value: String(m.id),
                                        label: m.name,
                                    })),
                                ]}
                                onChange={(value) =>
                                    setData({ ...data, milestone_id: value })
                                }
                            />
                        </div>
                    )}
                    <SecretWarning
                        message={errors.secret}
                        disabled={sending}
                        onAccept={() => start(true)}
                    />
                </div>
                <DialogFooter className="gap-2">
                    <Button variant="neutral" onClick={onClose}>
                        {t('common.cancel')}
                    </Button>
                    <Button
                        data-test="confirm-start"
                        disabled={sending}
                        onClick={() => start()}
                    >
                        {sending && <Spinner />}
                        {t('checklists.start')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

/** Bốn nút chấm và ô ghi chú của một mục, khi đang rà */
function Marking({
    url,
    item,
    current,
}: {
    url: string;
    item: ChecklistItem;
    current: Result | undefined;
}) {
    const t = useT();
    const [note, setNote] = useState(current?.note ?? '');
    const [errors, setErrors] = useState<Record<string, string>>({});
    // lượt chấm vừa bị từ chối: xác nhận không phải bí mật thì gửi lại đúng lượt đó
    const [last, setLast] = useState<Outcome | null>(null);
    const save = (result: Outcome | null, accept = false) => {
        // ghi chú là của Fail / Blocked / Skipped: chuyển sang Pass hay bỏ chấm thì không đem theo
        const keep = result !== null && result !== 'pass';

        setLast(result);
        router.patch(
            url,
            {
                item: item.id,
                result,
                note: (keep && note) || null,
                ...(accept ? { accept_secret: true } : {}),
            },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    setErrors({});

                    if (!keep) {
                        setNote('');
                    }
                },
                onError: setErrors,
            },
        );
    };

    return (
        <div className="grid gap-3">
            <div
                className="flex flex-wrap gap-2"
                role="group"
                aria-label={t('checklists.mark', { no: item.no })}
            >
                {OUTCOMES.map((outcome) => {
                    const Icon = OUTCOME[outcome][1];
                    const on = current?.result === outcome;

                    return (
                        <button
                            key={outcome}
                            type="button"
                            className="chip"
                            aria-pressed={on}
                            data-test={`mark-${item.no}-${outcome}`}
                            onClick={() => save(on ? null : outcome)}
                        >
                            <span className={`outcome-icon is-${outcome}`}>
                                <Icon
                                    className="size-4 shrink-0"
                                    aria-hidden="true"
                                />
                            </span>
                            {t(`runs.outcome.${outcome}`)}
                        </button>
                    );
                })}
            </div>
            {current && current.result !== 'pass' && (
                <Textarea
                    rows={1}
                    autosize
                    maxLength={5000}
                    value={note}
                    aria-label={t('runs.note')}
                    placeholder={t('checklists.note_placeholder')}
                    onChange={(e) => setNote(e.target.value)}
                    onBlur={() =>
                        note !== (current.note ?? '') && save(current.result)
                    }
                />
            )}
            <InputError message={errors.note} />
            <SecretWarning
                message={errors.secret}
                disabled={false}
                onAccept={() => save(last, true)}
            />
        </div>
    );
}

export default function ChecklistShow({
    project,
    can,
    checklist,
    items,
    states,
    run,
    runs,
    milestones,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    checklist: Checklist & { scope: string | null; source_file: string | null };
    items: ChecklistItem[];
    states: Record<string, ItemState>;
    run: (ChecklistRun & { results: Record<string, Result> }) | null;
    runs: ChecklistRun[];
    milestones: MilestoneRef[];
}) {
    const t = useT();
    const locale = useLocale();
    const root = `/projects/${project.code}`;
    const url = `${root}/plans/checklists/${checklist.id}`;
    const [starting, setStarting] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const [finishing, setFinishing] = useState(false);
    const marking = run?.status === 'open' && can.manageRuns;
    const hasOpen = runs.some((r) => r.status === 'open');
    const groups = [...new Set(items.map((i) => i.group_name))];
    const finish = () =>
        router.post(
            `${url}/runs/${run?.id}/finish`,
            {},
            { preserveScroll: true, onFinish: () => setFinishing(false) },
        );

    return (
        <>
            <Head title={`${checklist.code} · ${project.code}`} />
            <ProjectLayout
                project={project}
                can={can}
                back={`${root}/plans/checklists`}
            >
                <section className="card grid gap-5">
                    <header className="flex flex-wrap items-start justify-between gap-4">
                        <div className="grid min-w-0 gap-2">
                            <span className="flex flex-wrap items-center gap-2">
                                <CopyKey value={checklist.code} />
                                <span className="tag">
                                    {t(`checklists.type.${checklist.type}`)}
                                </span>
                                <PlatformLabel platform={checklist.platform} />
                            </span>
                            <h2 className="[overflow-wrap:anywhere]">
                                {checklist.title}
                            </h2>
                            <span className="text-[var(--muted)]">
                                {[
                                    checklist.module?.name ??
                                        t('checklists.whole_system'),
                                    checklist.creator,
                                    checklist.created_at &&
                                        formatDateTime(
                                            checklist.created_at,
                                            locale,
                                        ),
                                ]
                                    .filter(Boolean)
                                    .join(' · ')}
                            </span>
                        </div>
                        <div className="ml-auto flex flex-wrap justify-end gap-2">
                            <HistoryDialog
                                projectCode={project.code}
                                type="checklist"
                                id={checklist.id}
                                itemKey={checklist.code}
                            />
                            <DownloadButton
                                variant="outline"
                                size="sm"
                                href={`/projects/${project.code}/plans/checklists/${checklist.id}/export.md`}
                                data-test="export-checklist"
                                data-tip={t('checklists.export_help')}
                            >
                                {t('checklists.export')}
                            </DownloadButton>
                            {can.managePlans && (
                                <Button
                                    variant="ghost-danger"
                                    size="sm"
                                    onClick={() => setDeleting(true)}
                                >
                                    <Trash2 />
                                    {t('common.delete')}
                                </Button>
                            )}
                            {can.manageRuns && !hasOpen && (
                                <Button
                                    size="sm"
                                    data-test="start-checklist"
                                    onClick={() => setStarting(true)}
                                >
                                    <Play />
                                    {t('checklists.start')}
                                </Button>
                            )}
                            {marking && (
                                <Button
                                    size="sm"
                                    variant="success"
                                    data-test="finish-checklist"
                                    onClick={() =>
                                        run.stats.untested > 0
                                            ? setFinishing(true)
                                            : finish()
                                    }
                                >
                                    <ClipboardCheck />
                                    {t('checklists.finish')}
                                </Button>
                            )}
                        </div>
                    </header>
                    {checklist.scope && (
                        <Markdown rich text={checklist.scope} />
                    )}
                    {run && (
                        <div className="grid gap-2">
                            <span className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                <RunStatusPill status={run.status} />
                                <span className="text-[var(--muted)]">
                                    {[
                                        run.creator,
                                        run.build,
                                        run.environment,
                                        run.started_at &&
                                            formatDateTime(
                                                run.started_at,
                                                locale,
                                            ),
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')}
                                </span>
                            </span>
                            <ResultBar stats={run.stats} />
                            <OutcomeLegend stats={run.stats} />
                        </div>
                    )}
                    {!run && (
                        <p className="muted">{t('checklists.states_help')}</p>
                    )}
                </section>

                {groups.map((group) => (
                    <section key={group ?? ''} className="card grid gap-2">
                        {group && <h3>{group}</h3>}
                        <ol className="grid gap-0">
                            {items
                                .filter((i) => i.group_name === group)
                                .map((item) => {
                                    const own = run?.results[item.id];
                                    const state = run ? own : states[item.id];

                                    return (
                                        <li
                                            key={item.id}
                                            className={cn(
                                                'grid gap-3 border-t border-[var(--border)] py-4 first:border-t-0',
                                                marking &&
                                                    'lg:grid-cols-[minmax(0,1fr)_minmax(0,430px)]',
                                            )}
                                            data-test={`item-${item.no}`}
                                        >
                                            <div className="grid min-w-0 content-start gap-1">
                                                <span className="flex flex-wrap items-center gap-2">
                                                    <span className="code-chip">
                                                        {String(
                                                            item.no,
                                                        ).padStart(2, '0')}
                                                    </span>
                                                    {item.priority && (
                                                        <span className="tag">
                                                            {item.priority}
                                                        </span>
                                                    )}
                                                    {!marking && (
                                                        <OutcomeBadge
                                                            result={
                                                                state?.result ??
                                                                null
                                                            }
                                                        />
                                                    )}
                                                    {!run &&
                                                        state &&
                                                        'from' in state &&
                                                        state.from ===
                                                            'test_case' && (
                                                            <span className="text-[var(--muted)]">
                                                                <ItemText
                                                                    text={t(
                                                                        'checklists.from_cases',
                                                                        {
                                                                            run: `${project.code}-R${state.run}`,
                                                                        },
                                                                    )}
                                                                />
                                                            </span>
                                                        )}
                                                </span>
                                                <strong>
                                                    <Markdown
                                                        inline
                                                        text={item.title}
                                                    />
                                                </strong>
                                                {item.expected && (
                                                    <div className="text-[var(--muted)]">
                                                        <Markdown
                                                            text={item.expected}
                                                        />
                                                    </div>
                                                )}
                                                <span className="flex flex-wrap gap-2">
                                                    {(item.tc_ids ?? []).map(
                                                        (key) => (
                                                            <Link
                                                                key={key}
                                                                className="code-chip"
                                                                href={`${root}/test-cases?open=${key}`}
                                                            >
                                                                {key}
                                                            </Link>
                                                        ),
                                                    )}
                                                    {(item.req_ids ?? []).map(
                                                        (key) => (
                                                            <Link
                                                                key={key}
                                                                className="code-chip"
                                                                href={`${root}/requirements?open=${key}`}
                                                            >
                                                                {key}
                                                            </Link>
                                                        ),
                                                    )}
                                                </span>
                                                {!marking && own?.note && (
                                                    <span className="whitespace-pre-line">
                                                        {own.note}
                                                    </span>
                                                )}
                                            </div>
                                            {marking && (
                                                <Marking
                                                    key={`${run.id}-${item.id}`}
                                                    url={`${url}/runs/${run.id}`}
                                                    item={item}
                                                    current={own}
                                                />
                                            )}
                                        </li>
                                    );
                                })}
                        </ol>
                    </section>
                ))}

                {runs.length > 0 && (
                    <section className="card grid gap-5">
                        <h3>{t('checklists.runs')}</h3>
                        <ul className="grid gap-5">
                            {runs.map((r) => (
                                <li key={r.id} className="grid gap-2">
                                    <span className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                        <RunStatusPill status={r.status} />
                                        <Link
                                            className="text-link"
                                            href={`${url}?run=${r.id}`}
                                        >
                                            {[
                                                r.started_at &&
                                                    formatDateTime(
                                                        r.started_at,
                                                        locale,
                                                    ),
                                                r.creator,
                                                r.build,
                                                r.environment,
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </Link>
                                        {r.milestone && (
                                            <span className="tag gap-1">
                                                <Flag
                                                    className="size-4"
                                                    aria-hidden="true"
                                                />
                                                {r.milestone.slug ? (
                                                    <Link
                                                        className="text-link"
                                                        href={`/projects/${project.code}/plans/${r.milestone.slug}`}
                                                    >
                                                        {r.milestone.name}
                                                    </Link>
                                                ) : (
                                                    r.milestone.name
                                                )}
                                            </span>
                                        )}
                                    </span>
                                    <ResultBar stats={r.stats} />
                                    <OutcomeLegend stats={r.stats} />
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </ProjectLayout>
            {starting && (
                <StartDialog
                    url={`${url}/runs`}
                    milestones={milestones}
                    onClose={() => setStarting(false)}
                />
            )}
            {finishing && run && (
                <ConfirmDialog
                    title={t('checklists.finish')}
                    description={t('checklists.finish_help', {
                        count: run.stats.untested,
                    })}
                    confirm={t('checklists.finish')}
                    variant="success"
                    onClose={() => setFinishing(false)}
                    onConfirm={finish}
                />
            )}
            {deleting && (
                <ConfirmDialog
                    title={t('plans.delete_title', { name: checklist.code })}
                    description={t('checklists.delete_help')}
                    confirm={t('common.delete')}
                    onClose={() => setDeleting(false)}
                    onConfirm={() => router.delete(url)}
                />
            )}
        </>
    );
}

ChecklistShow.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
