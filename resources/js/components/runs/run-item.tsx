import { Link, router } from '@inertiajs/react';
import {
    Bot,
    Bug,
    Check,
    ChevronLeft,
    ChevronRight,
    ListChecks,
    Pencil,
    RotateCcw,
    Trash2,
    TriangleAlert,
    X,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { RefObject } from 'react';
import StartJob from '@/components/agents/start-job';
import TestCaseDialog from '@/components/assets/test-case-dialog';
import CodeText from '@/components/code-text';
import CopyKey from '@/components/copy-key';
import { assetUrl } from '@/components/asset-browser';
import { DeprecatedPill, LevelDot } from '@/components/asset-pills';
import ConfirmDialog from '@/components/confirm-dialog';
import RichText from '@/components/editor/rich-text';
import InputError from '@/components/input-error';
import Markdown from '@/components/markdown';
import { BugDialog, RetestDialog } from '@/components/runs/bug-forms';
import Evidence from '@/components/runs/evidence';
import {
    AgentPill,
    OUTCOME,
    OutcomeBadge,
    SeverityDot,
} from '@/components/runs/pills';
import { TicketStatusPill } from '@/components/tickets/pills';
import SecretWarning from '@/components/tickets/secret-warning';
import { ticketUrl } from '@/components/tickets/ticket-card';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDateTime } from '@/lib/audit';
import { markSubmitted } from '@/lib/draft';
import { useLocale, useT } from '@/lib/i18n';
import { personOption } from '@/lib/people';
import { isBlank } from '@/lib/markdown';
import { resultUnsaved } from '@/lib/result-draft';
import { pairSteps } from '@/lib/steps';
import { OUTCOMES } from '@/types/run';
import type {
    CaseOptions,
    Outcome,
    RunDetail,
    RunItem,
    RunJob,
} from '@/types/run';
import type { Member, ModuleRef } from '@/types/ticket';
import { formatDuration } from '@/lib/duration';

/** Phím chấm nhanh (docs/PLAN.md mục 7.3) */
const KEYS: Record<Outcome, string> = {
    pass: 'P',
    fail: 'F',
    blocked: 'B',
    skipped: 'S',
};

type StepResults = Record<string, 'pass' | 'fail'>;

function Section({
    label,
    children,
}: {
    label: string;
    children: React.ReactNode;
}) {
    return (
        <section className="grid gap-2">
            <h3 className="text-base font-semibold text-[var(--muted)]">
                {label}
            </h3>
            {children}
        </section>
    );
}

/** Từng bước kèm kết quả mong đợi; tích đạt / không đạt ở từng bước */
function Steps({
    item,
    value,
    onChange,
    disabled,
}: {
    item: RunItem;
    value: StepResults;
    onChange: (next: StepResults) => void;
    disabled: boolean;
}) {
    const t = useT();
    const parsed = pairSteps(item.steps, item.expected_result);

    if (parsed === null) {
        return (
            <>
                <Section label={t('audit.field.steps')}>
                    <Markdown text={item.steps} />
                </Section>
                <Section label={t('audit.field.expected_result')}>
                    <Markdown text={item.expected_result} />
                </Section>
            </>
        );
    }

    const toggle = (no: string, result: 'pass' | 'fail') => {
        const { [no]: old, ...rest } = value;
        onChange(old === result ? rest : { ...rest, [no]: result });
    };

    return (
        <>
            <Section label={t('audit.field.steps')}>
                {parsed.head && <Markdown text={parsed.head} />}
                <ol className="steps" data-test="steps">
                    {parsed.steps.map((step) => (
                        <li
                            key={step.no}
                            className={`step ${value[step.no] ? `is-${value[step.no]}` : ''}`}
                        >
                            <span className="step__no">{step.no}</span>
                            <span className="grid min-w-0 gap-2">
                                <Markdown text={step.text} />
                                {step.expected && (
                                    <span className="step__expected">
                                        <span className="text-[var(--muted)]">
                                            {t('runs.expected')}
                                        </span>
                                        <Markdown text={step.expected} />
                                    </span>
                                )}
                            </span>
                            <span
                                className="step__marks"
                                role="group"
                                aria-label={t('runs.step', { no: step.no })}
                            >
                                {/* lần chạy đã kết thúc: chỉ hiện dấu đã tích */}
                                {(['pass', 'fail'] as const)
                                    .filter(
                                        (r) =>
                                            !disabled || value[step.no] === r,
                                    )
                                    .map((r) => (
                                        <button
                                            key={r}
                                            type="button"
                                            className={`mark is-${r}`}
                                            disabled={disabled}
                                            aria-pressed={value[step.no] === r}
                                            aria-label={t(`runs.step_${r}`)}
                                            data-test={`step-${step.no}-${r}`}
                                            onClick={() => toggle(step.no, r)}
                                        >
                                            {r === 'pass' ? <Check /> : <X />}
                                        </button>
                                    ))}
                            </span>
                        </li>
                    ))}
                </ol>
            </Section>
            {parsed.rest && (
                <Section label={t('audit.field.expected_result')}>
                    <Markdown text={parsed.rest} />
                </Section>
            )}
        </>
    );
}

/** AI đang giữ mục này: đang chờ, đang chạy hay máy runner tắt; xem trực tiếp ở trang job */
function ItemJob({ project, job }: { project: string; job: RunJob }) {
    const t = useT();
    const off = job.status === 'queued' && job.runner_state !== 'online';
    const alone = job.pending.length === 1;

    return (
        <div
            className={`callout ${off ? 'callout-amber' : 'callout-blue'} flex-wrap items-center`}
            role="status"
            data-test="item-job"
        >
            {off ? (
                <TriangleAlert className="i" aria-hidden="true" />
            ) : (
                <Bot className="i" aria-hidden="true" />
            )}
            <span className="min-w-0 flex-1">
                <CodeText
                    text={
                        off
                            ? t('jobs.item.offline', { name: job.runner })
                            : t(
                                  job.status === 'queued'
                                      ? 'jobs.item.queued'
                                      : alone
                                        ? 'jobs.item.running'
                                        : 'jobs.item.in_queue',
                              )
                    }
                />
            </span>
            <Link
                className="text-link"
                href={`/projects/${project}/job/${job.key}`}
            >
                {t('jobs.item.watch')}
            </Link>
        </div>
    );
}

/** Test case đang chạy: đọc bước, chấm kết quả, evidence, bug. Pass thì tự sang mục kế tiếp chưa chạy. */
export default function RunItemPanel({
    project,
    run,
    item,
    members,
    canManage,
    onMove,
    onNextUntested,
    onSaving,
    unsaved,
    job,
    workflow,
    modules,
    caseOptions,
}: {
    project: string;
    run: RunDetail;
    item: RunItem;
    members: Member[];
    canManage: boolean;
    /** Sang mục trước (-1) hoặc sau (1) trong hàng đợi */
    onMove: (step: 1 | -1) => void;
    onNextUntested: () => void;
    onSaving: (saving: boolean) => void;
    /** Trang hỏi mục này còn gì chưa lưu không, trước khi sang mục khác */
    unsaved: RefObject<() => boolean>;
    /** Job AI đang giữ mục này */
    job: RunJob | null;
    /** Giao AI chạy được không; null khi không có quyền hoặc nền tảng chưa hỗ trợ */
    workflow: string | null;
    modules: ModuleRef[];
    /** null khi không có quyền sửa test case */
    caseOptions: CaseOptions | null;
}) {
    const t = useT();
    const locale = useLocale();
    const editable = canManage && run.status === 'open';
    const url = `/projects/${project}/run/${project}-R${run.number}/results/${item.id}`;
    const [removing, setRemoving] = useState(false);
    const [outcome, setOutcome] = useState<Outcome | null>(item.result);
    const [draft, setDraft] = useState({
        failed_step: item.failed_step ?? '',
        actual: item.actual ?? '',
        note: item.note ?? '',
    });
    const [steps, setSteps] = useState<StepResults>(item.step_results ?? {});
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    /** Vừa bấm Fail, Blocked, Skipped: đưa con trỏ vào ô ghi lý do. Mở lại mục cũ thì không, để phím J / K còn chạy. */
    const [picked, setPicked] = useState(false);
    const top = useRef<HTMLElement>(null);
    const form = useRef<HTMLFormElement>(null);
    const values = { ...draft, steps };
    /** Phần đã lưu: lúc mở mục, hoặc lần lưu gần nhất */
    const saved = useRef(values);
    // đồng hồ: tính từ lúc mở mục này tới lúc bấm kết quả
    const opened = useRef(Date.now());

    // màn hẹp: chi tiết nằm dưới danh sách, đưa mắt về đầu mục
    useEffect(() => {
        if (window.matchMedia('(max-width: 1023px)').matches) {
            top.current?.scrollIntoView({ block: 'start' });
        }
    }, []);

    const save = (
        result: Outcome | null,
        options: {
            next?: boolean;
            accept?: boolean;
            steps?: StepResults;
        } = {},
    ) => {
        const marks = options.steps ?? steps;
        // nút Lưu, Ctrl+Enter không phát sự kiện submit
        markSubmitted(form.current);
        router.patch(
            url,
            {
                result,
                failed_step: draft.failed_step || null,
                actual: draft.actual || null,
                note: draft.note || null,
                step_results: Object.keys(marks).length ? marks : null,
                ...(result
                    ? {
                          duration: Math.round(
                              (Date.now() - opened.current) / 1000,
                          ),
                      }
                    : {}),
                ...(options.accept ? { accept_secret: true } : {}),
            },
            {
                preserveScroll: true,
                preserveState: true,
                only: ['run', 'results', 'stats', 'item'],
                onStart: () => {
                    setBusy(true);
                    onSaving(true);
                    setErrors({});
                },
                onError: setErrors,
                onSuccess: () => {
                    saved.current = { ...values, steps: marks };

                    if (options.next) {
                        onNextUntested();
                    }
                },
                onFinish: () => {
                    setBusy(false);
                    onSaving(false);
                },
            },
        );
    };

    const choose = (result: Outcome) => {
        setOutcome(result);

        // Pass không cần ghi thêm gì: lưu luôn. Loại khác cần lý do nên chờ gõ xong rồi bấm Lưu.
        if (result === 'pass') {
            // bước từng đánh dấu hỏng không còn hỏng nữa
            const passed = Object.fromEntries(
                Object.entries(steps).filter(([, step]) => step !== 'fail'),
            ) as StepResults;
            setSteps(passed);
            save('pass', { next: item.result === null, steps: passed });
        } else {
            setPicked(true);
        }
    };

    useEffect(() => {
        unsaved.current = () =>
            editable && resultUnsaved(saved.current, values);

        return () => {
            unsaved.current = () => false;
        };
    });

    const latest = useRef({ choose, onMove, busy });
    useEffect(() => {
        latest.current = { choose, onMove, busy };
    });
    useEffect(() => {
        const onKey = (e: KeyboardEvent) => {
            const target = e.target as HTMLElement;

            if (
                latest.current.busy || // đang lưu: bỏ qua phím bấm dồn
                e.repeat ||
                e.ctrlKey ||
                e.metaKey ||
                e.altKey ||
                target.closest(
                    'input, textarea, select, [contenteditable=true], [role=dialog], [role=listbox], [role=combobox], [role=menu]',
                ) ||
                document.querySelector('[role=dialog]')
            ) {
                return;
            }

            const key = e.key.toUpperCase();
            const result = OUTCOMES.find((o) => KEYS[o] === key);

            if (result && editable) {
                e.preventDefault();
                latest.current.choose(result);
            } else if (key === 'J' || key === 'K') {
                // J nằm bên trái K, cùng phía với nút lùi (người dùng yêu cầu 26-12-2026)
                e.preventDefault();
                latest.current.onMove(key === 'J' ? -1 : 1);
            }
        };

        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    }, [editable]);

    const markSteps = (next: StepResults) => {
        setSteps(next);
        const failed = Object.keys(next).filter((no) => next[no] === 'fail');

        if (failed.length > 0) {
            // tích bước hỏng là đã biết Fail ở đâu: điền sẵn, vẫn sửa được
            setOutcome('fail');
            setDraft((d) => ({ ...d, failed_step: failed.join(', ') }));
        }
    };

    const needsForm = outcome !== null && outcome !== 'pass';
    const dirty =
        outcome !== item.result ||
        // Pass không có bước hỏng, actual (server bỏ hai ô này)
        (needsForm &&
            (draft.failed_step !== (item.failed_step ?? '') ||
                draft.actual !== (item.actual ?? ''))) ||
        draft.note !== (item.note ?? '') ||
        JSON.stringify(steps) !== JSON.stringify(item.step_results ?? {});
    const openBugs = item.bugs.filter((b) => !b.closed);

    return (
        <article
            ref={top}
            className="card grid scroll-mt-24 content-start gap-6"
            aria-labelledby="item-title"
            data-test="run-item"
        >
            <header className="grid gap-3">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <span className="flex flex-wrap items-center gap-x-3 gap-y-2">
                        <CopyKey value={item.key}>
                            <Link
                                className="code-chip text-link"
                                href={assetUrl(project, 'test-cases', {
                                    open: item.key,
                                })}
                            >
                                {item.key}
                            </Link>
                        </CopyKey>
                        <OutcomeBadge result={item.result} />
                        <LevelDot level={item.priority} />
                        {item.deprecated && <DeprecatedPill />}
                    </span>
                    <span className="flex flex-wrap gap-2">
                        {workflow && !job && !item.deprecated && (
                            <StartJob
                                project={project}
                                target={{ run: run.number, result: item.id }}
                                name={item.key}
                                help={t('jobs.start_one_help')}
                                label={t(
                                    item.result === null
                                        ? 'jobs.start'
                                        : 'jobs.again_one',
                                )}
                                size="sm"
                                workflow={workflow}
                                test="run-item-ai"
                            />
                        )}
                        {item.edit && caseOptions && (
                            // lưu xong vẫn ở mục đang chấm, nội dung mới hiện ngay
                            <TestCaseDialog
                                project={project}
                                item={{ ...item, ...item.edit }}
                                modules={modules}
                                module={item.edit.module}
                                tags={caseOptions.tags}
                                trigger={
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        data-tip={t('runs.edit_case_help')}
                                        data-test="run-edit-case"
                                    >
                                        <Pencil />
                                        {t('runs.edit_case')}
                                    </Button>
                                }
                            />
                        )}
                        {!item.trashed && (
                            <Button asChild variant="outline" size="sm">
                                <Link
                                    href={assetUrl(project, 'test-cases', {
                                        open: item.key,
                                    })}
                                    data-test="run-open-case"
                                >
                                    <ListChecks />
                                    {t('runs.open_case')}
                                </Link>
                            </Button>
                        )}
                        <Button
                            variant="outline"
                            size="sm"
                            aria-label={t('runs.previous')}
                            data-tip={`${t('runs.previous')} (J)`}
                            onClick={() => onMove(-1)}
                        >
                            <ChevronLeft />
                        </Button>
                        <Button
                            variant="outline"
                            size="sm"
                            aria-label={t('runs.next')}
                            data-tip={`${t('runs.next')} (K)`}
                            data-test="next-item"
                            onClick={() => onMove(1)}
                        >
                            <ChevronRight />
                        </Button>
                    </span>
                </div>
                <h2 id="item-title" className="text-xl">
                    <Markdown inline text={item.title} />
                </h2>
                {item.requirements.length > 0 && (
                    <span className="flex flex-wrap gap-x-3 gap-y-1">
                        {item.requirements.map((id) => (
                            <Link
                                key={id}
                                className="text-link font-mono"
                                href={assetUrl(project, 'requirements', {
                                    open: id,
                                })}
                            >
                                {id}
                            </Link>
                        ))}
                    </span>
                )}
            </header>
            {job && <ItemJob project={project} job={job} />}
            {!job && item.failed_job && (
                <div
                    className="callout callout-amber"
                    data-test="item-job-failed"
                >
                    <TriangleAlert className="i" aria-hidden="true" />
                    <span className="grid gap-1">
                        <strong>{t('jobs.item.failed')}</strong>
                        {item.failed_job.error && (
                            <span>
                                {t(`jobs.error.${item.failed_job.error}`)}
                            </span>
                        )}
                        <Link
                            className="text-link"
                            href={`/projects/${project}/job/${item.failed_job.key}`}
                        >
                            {t('jobs.item.detail', {
                                key: item.failed_job.key,
                            })}
                        </Link>
                    </span>
                </div>
            )}
            {item.changed_since && (
                <div className="callout callout-amber">
                    <TriangleAlert className="i" aria-hidden="true" />
                    <span>{t('runs.changed_since')}</span>
                </div>
            )}
            {!isBlank(item.pre_condition) && (
                <Section label={t('audit.field.pre_condition')}>
                    <Markdown text={item.pre_condition} />
                </Section>
            )}
            {!isBlank(item.test_data) && (
                <Section label={t('audit.field.test_data')}>
                    <Markdown text={item.test_data} />
                </Section>
            )}
            <Steps
                item={item}
                value={steps}
                onChange={markSteps}
                disabled={!editable}
            />

            <section
                className="grid gap-4 border-t border-[var(--border)] pt-5"
                aria-label={t('runs.result')}
            >
                {editable ? (
                    <>
                        <div
                            className="outcomes"
                            role="group"
                            aria-label={t('runs.result')}
                        >
                            {OUTCOMES.map((o) => {
                                const Icon = OUTCOME[o][1];

                                return (
                                    <button
                                        key={o}
                                        type="button"
                                        className={`outcome is-${o}`}
                                        aria-pressed={outcome === o}
                                        aria-keyshortcuts={KEYS[o]}
                                        disabled={busy}
                                        data-test={`outcome-${o}`}
                                        onClick={() => choose(o)}
                                    >
                                        <Icon aria-hidden="true" />
                                        {t(`runs.outcome.${o}`)}
                                        <span
                                            className="kbd"
                                            aria-hidden="true"
                                        >
                                            {KEYS[o]}
                                        </span>
                                    </button>
                                );
                            })}
                        </div>
                        {needsForm && (
                            <form
                                ref={form}
                                noValidate
                                className="grid gap-4"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    save(outcome);
                                }}
                                onKeyDown={(e) => {
                                    if (
                                        e.key === 'Enter' &&
                                        (e.ctrlKey || e.metaKey)
                                    ) {
                                        e.preventDefault();
                                        save(outcome);
                                    }
                                }}
                            >
                                {outcome === 'fail' && (
                                    <>
                                        <div className="field sm:max-w-sm">
                                            <Label htmlFor="i-step">
                                                {t('runs.failed_step')}
                                            </Label>
                                            <Input
                                                id="i-step"
                                                maxLength={255}
                                                value={draft.failed_step}
                                                placeholder="4"
                                                onChange={(e) =>
                                                    setDraft({
                                                        ...draft,
                                                        failed_step:
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                            <InputError
                                                message={errors.failed_step}
                                            />
                                        </div>
                                        <RichText
                                            id="i-actual"
                                            label={t('runs.actual')}
                                            rows={3}
                                            maxLength={20000}
                                            autoFocus={picked}
                                            value={draft.actual}
                                            placeholder={t(
                                                'runs.actual_placeholder',
                                            )}
                                            error={errors.actual}
                                            onChange={(actual) =>
                                                setDraft((d) => ({
                                                    ...d,
                                                    actual,
                                                }))
                                            }
                                        />
                                    </>
                                )}
                                <RichText
                                    key={outcome}
                                    id="i-note"
                                    label={t('runs.note')}
                                    rows={2}
                                    maxLength={20000}
                                    autoFocus={picked && outcome !== 'fail'}
                                    value={draft.note}
                                    placeholder={
                                        outcome === 'fail'
                                            ? undefined
                                            : t('runs.reason_placeholder')
                                    }
                                    error={errors.note}
                                    onChange={(note) =>
                                        setDraft((d) => ({ ...d, note }))
                                    }
                                />
                            </form>
                        )}
                        <SecretWarning
                            message={errors.secret}
                            disabled={busy}
                            onAccept={() => save(outcome, { accept: true })}
                        />
                        {removing && (
                            <ConfirmDialog
                                title={t('runs.remove_case')}
                                description={t('runs.remove_case_help', {
                                    key: item.key,
                                })}
                                confirm={t('runs.remove_case')}
                                onClose={() => setRemoving(false)}
                                onConfirm={() =>
                                    router.delete(url, {
                                        onFinish: () => setRemoving(false),
                                    })
                                }
                            />
                        )}
                        <div className="form-actions">
                            {item.result === null ? (
                                <Button
                                    variant="ghost-danger"
                                    className="mr-auto"
                                    data-test="remove-case"
                                    onClick={() => setRemoving(true)}
                                >
                                    <Trash2 />
                                    {t('runs.remove_case')}
                                </Button>
                            ) : (
                                <Button
                                    variant="ghost"
                                    className="mr-auto"
                                    disabled={busy}
                                    data-test="clear-result"
                                    onClick={() => {
                                        const blank = {
                                            failed_step: '',
                                            actual: '',
                                            note: '',
                                        };
                                        router.patch(
                                            url,
                                            { result: null, note: null },
                                            {
                                                preserveScroll: true,
                                                preserveState: true,
                                                only: [
                                                    'run',
                                                    'results',
                                                    'stats',
                                                    'item',
                                                ],
                                                // đang bỏ kết quả thì chưa sang mục khác; lỗi thì chữ đã ghi còn nguyên
                                                onStart: () => {
                                                    setBusy(true);
                                                    onSaving(true);
                                                },
                                                onError: setErrors,
                                                onSuccess: () => {
                                                    setOutcome(null);
                                                    setSteps({});
                                                    setDraft(blank);
                                                    saved.current = {
                                                        ...blank,
                                                        steps: {},
                                                    };
                                                },
                                                onFinish: () => {
                                                    setBusy(false);
                                                    onSaving(false);
                                                },
                                            },
                                        );
                                    }}
                                >
                                    <RotateCcw />
                                    {t('runs.clear_result')}
                                </Button>
                            )}
                            {(needsForm || (dirty && outcome !== null)) && (
                                <Button
                                    // test case đã đổi sau lần chấm: lưu lại đúng kết quả cũ là đã chạy lại
                                    disabled={
                                        busy || (!dirty && !item.changed_since)
                                    }
                                    data-test="save-result"
                                    onClick={() => save(outcome)}
                                >
                                    {t('runs.save_result')}
                                </Button>
                            )}
                        </div>
                    </>
                ) : (
                    item.result && (
                        <dl className="facts">
                            {item.failed_step && (
                                <div>
                                    <dt>{t('runs.failed_step')}</dt>
                                    <dd>{item.failed_step}</dd>
                                </div>
                            )}
                            {item.actual && (
                                <div className="is-wide">
                                    <dt>{t('runs.actual')}</dt>
                                    <dd>
                                        <Markdown rich text={item.actual} />
                                    </dd>
                                </div>
                            )}
                            {item.note && (
                                <div className="is-wide">
                                    <dt>{t('runs.note')}</dt>
                                    <dd>
                                        <Markdown rich text={item.note} />
                                    </dd>
                                </div>
                            )}
                        </dl>
                    )
                )}
                {item.executed_at && (
                    <p className="flex flex-wrap items-center gap-x-3 gap-y-1 text-[var(--muted)]">
                        {t('runs.executed', {
                            name: item.executed_by ?? '-',
                            time: formatDateTime(item.executed_at, locale),
                        })}
                        {item.duration !== null && (
                            <span data-test="duration">
                                {t('runs.took', {
                                    time: formatDuration(
                                        item.duration,
                                        t,
                                        locale,
                                    ),
                                })}
                            </span>
                        )}
                        {item.source === 'ai' && (
                            <AgentPill agent={item.agent} />
                        )}
                    </p>
                )}
            </section>

            <Evidence
                project={project}
                run={run.number}
                result={item.id}
                items={item.attachments}
                canUpload={canManage}
            />

            {(item.bugs.length > 0 ||
                (item.result === 'fail' && item.can.create_bug)) && (
                <section className="grid gap-3">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <h3 className="text-base font-semibold text-[var(--muted)]">
                            {t('bugs.of_case', { count: item.bugs.length })}
                        </h3>
                        {item.result === 'fail' && item.can.create_bug && (
                            <BugDialog
                                project={project}
                                evidence={item.attachments}
                                members={members}
                                draft={{
                                    title: item.title ?? '',
                                    priority:
                                        item.bug_defaults.priority ?? 'medium',
                                    assignee_id: String(
                                        item.bug_defaults.assignee_id ?? '',
                                    ),
                                    environment: [run.environment, run.device]
                                        .filter(Boolean)
                                        .join(' | '),
                                    build: run.build ?? '',
                                    steps: (item.steps ?? '').replace(
                                        /<br\s*\/?>/gi,
                                        '\n',
                                    ),
                                    expected: (
                                        item.expected_result ?? ''
                                    ).replace(/<br\s*\/?>/gi, '\n'),
                                    actual: item.actual ?? '',
                                    test_result_id: item.id,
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
                    </div>
                    {item.result === 'fail' && openBugs.length > 0 && (
                        <p className="muted">{t('bugs.already_open')}</p>
                    )}
                    <ul className="grid gap-3">
                        {item.bugs.map((bug) => (
                            <li
                                key={bug.id}
                                className="flex flex-wrap items-center gap-x-3 gap-y-2"
                            >
                                <Link
                                    className="text-link font-mono"
                                    href={ticketUrl(project, bug.number)}
                                >
                                    {bug.key}
                                </Link>
                                <TicketStatusPill
                                    status={bug.status}
                                    info={bug.status_info}
                                />
                                <SeverityDot severity={bug.severity} />
                                <span className="min-w-0 basis-full break-words sm:flex-1 sm:basis-0">
                                    {bug.title}
                                </span>
                                {item.can.retest && !bug.closed && (
                                    <RetestDialog
                                        project={project}
                                        number={bug.number}
                                        bugKey={bug.key}
                                        resultId={item.id}
                                        build={run.build}
                                        initial={
                                            item.result === 'fail'
                                                ? 'not_fixed'
                                                : 'fixed'
                                        }
                                        trigger={
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                data-test="retest-bug"
                                            >
                                                {t('bugs.retest_action')}
                                            </Button>
                                        }
                                    />
                                )}
                            </li>
                        ))}
                    </ul>
                </section>
            )}

            {item.history.length > 0 && (
                <CaseHistory
                    project={project}
                    items={item.history}
                    open={item.key}
                />
            )}

            {editable && (
                <div className="field sm:max-w-sm">
                    <Label htmlFor="i-assignee">{t('runs.assignee')}</Label>
                    <Combobox
                        id="i-assignee"
                        searchable
                        value={String(item.assignee?.id ?? '')}
                        placeholder={item.assignee?.name}
                        options={[
                            { value: '', label: t('tickets.unassigned') },
                            ...members.map((m) => personOption(m, t)),
                        ]}
                        onChange={(id) =>
                            router.post(
                                `/projects/${project}/run/${project}-R${run.number}/assign`,
                                {
                                    results: [item.id],
                                    assignee_id: id ? Number(id) : null,
                                },
                                { preserveScroll: true, preserveState: true },
                            )
                        }
                    />
                </div>
            )}
        </article>
    );
}

/** Kết quả của test case ở các lần chạy khác, mới nhất trước */
export function CaseHistory({
    project,
    items,
    open,
}: {
    project: string;
    /** TC ID: mở đúng mục đó trong lần chạy */
    open: string;
    items: RunItem['history'];
}) {
    const t = useT();
    const locale = useLocale();

    return (
        <Section label={t('runs.other_runs')}>
            <ul className="grid gap-2">
                {items.map((h) => (
                    <li
                        key={h.run}
                        className="flex flex-wrap items-center gap-x-3 gap-y-1"
                    >
                        <OutcomeBadge result={h.result} />
                        <Link
                            className="text-link font-mono"
                            href={`/projects/${project}/run/${project}-R${h.run}?open=${open}`}
                        >
                            {h.key}
                        </Link>
                        <span className="min-w-0 break-words">{h.name}</span>
                        <span className="text-[var(--muted)]">
                            {formatDateTime(h.executed_at, locale)}
                        </span>
                    </li>
                ))}
            </ul>
        </Section>
    );
}
