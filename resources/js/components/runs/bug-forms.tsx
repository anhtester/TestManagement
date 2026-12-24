import { useForm } from '@inertiajs/react';
import { Paperclip } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { severityIcon } from '@/components/runs/pills';
import { levelIcon } from '@/components/asset-pills';
import RichText from '@/components/editor/rich-text';
import InputError from '@/components/input-error';
import SecretWarning from '@/components/tickets/secret-warning';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { useT } from '@/lib/i18n';
import { personOption } from '@/lib/people';
import { RETEST_RESULTS, SEVERITIES } from '@/types/run';
import type { RetestResult, Severity } from '@/types/run';
import { PRIORITIES } from '@/types/ticket';
import type { Member } from '@/types/ticket';

export type BugDraft = {
    title: string;
    severity: Severity | '';
    priority: string;
    assignee_id: string;
    environment: string;
    build: string;
    steps: string;
    expected: string;
    actual: string;
    test_result_id: number | null;
    /** Bug từ kết quả automation: không có kết quả chạy tay, chỉ nối về test case */
    test_case_id?: number | null;
    /** Chép ảnh, video của kết quả automation này sang bug */
    automation_result_id?: number;
    platform?: string | null;
};

function BugForm({
    project,
    draft,
    members,
    onDone,
}: {
    project: string;
    draft: Partial<BugDraft>;
    members: Member[];
    onDone: () => void;
}) {
    const t = useT();
    const form = useForm<BugDraft>({
        title: '',
        severity: 'major',
        priority: 'medium',
        assignee_id: '',
        environment: '',
        build: '',
        steps: '',
        expected: '',
        actual: '',
        test_result_id: null,
        ...draft,
    });
    const errors = form.errors as Record<string, string | undefined>;
    const submit = (accept = false) => {
        form.transform((data) => ({
            ...Object.fromEntries(
                Object.entries(data).map(([k, v]) => [k, v === '' ? null : v]),
            ),
            assignee_id: data.assignee_id ? Number(data.assignee_id) : null,
            type: 'bug',
            stay: true,
            ...(accept ? { accept_secret: true } : {}),
        }));
        form.post(`/projects/${project}/tickets`, {
            preserveScroll: true,
            onSuccess: onDone,
        });
    };
    const area = (name: 'steps' | 'expected' | 'actual', rows: number) => (
        <RichText
            id={`b-${name}`}
            label={t(`bugs.${name}`)}
            rows={rows}
            maxLength={20000}
            value={form.data[name]}
            error={errors[name]}
            onChange={(value) => form.setData(name, value)}
        />
    );

    return (
        <form
            noValidate
            className="grid gap-5"
            onSubmit={(e) => {
                e.preventDefault();
                submit();
            }}
        >
            <div className="form-split">
                <div className="grid content-start gap-5">
                    <div className="field">
                        <Label htmlFor="b-title">
                            {t('audit.field.title')}
                        </Label>
                        <Textarea
                            id="b-title"
                            rows={1}
                            autosize
                            required
                            maxLength={500}
                            value={form.data.title}
                            aria-invalid={errors.title ? true : undefined}
                            onChange={(e) =>
                                form.setData(
                                    'title',
                                    e.target.value.replace(/\n+/g, ' '),
                                )
                            }
                        />
                        <InputError message={errors.title} />
                    </div>
                    {area('steps', 6)}
                    {area('expected', 3)}
                    {area('actual', 3)}
                </div>
                <div className="form-split__side">
                    <div className="field">
                        <Label htmlFor="b-severity">Severity</Label>
                        <Combobox
                            id="b-severity"
                            value={form.data.severity}
                            options={SEVERITIES.map((value) => ({
                                value,
                                label: t(`bugs.severity.${value}`),
                                icon: severityIcon(value),
                            }))}
                            onChange={(value) =>
                                form.setData('severity', value as Severity)
                            }
                        />
                    </div>
                    <div className="field">
                        <Label htmlFor="b-priority">
                            {t('audit.field.priority')}
                        </Label>
                        <Combobox
                            id="b-priority"
                            value={form.data.priority}
                            options={PRIORITIES.map((value) => ({
                                value,
                                label: t(`assets.level.${value}`),
                                icon: levelIcon(value),
                            }))}
                            onChange={(value) =>
                                form.setData('priority', value)
                            }
                        />
                    </div>
                    <div className="field">
                        <Label htmlFor="b-assignee">
                            {t('audit.field.assignee_id')}
                        </Label>
                        <Combobox
                            id="b-assignee"
                            searchable
                            value={form.data.assignee_id}
                            options={[
                                { value: '', label: t('tickets.unassigned') },
                                ...members.map((m) => personOption(m, t)),
                            ]}
                            onChange={(value) =>
                                form.setData('assignee_id', value)
                            }
                        />
                    </div>
                    {(['environment', 'build'] as const).map((name) => (
                        <div className="field" key={name}>
                            <Label htmlFor={`b-${name}`}>
                                {t(`bugs.${name}`)}
                            </Label>
                            <Textarea
                                rows={1}
                                autosize
                                id={`b-${name}`}
                                maxLength={name === 'build' ? 255 : 500}
                                value={form.data[name]}
                                onChange={(e) =>
                                    form.setData(
                                        name,
                                        e.target.value.replace(/\n+/g, ' '),
                                    )
                                }
                            />
                            <InputError message={errors[name]} />
                        </div>
                    ))}
                </div>
            </div>
            <SecretWarning
                message={errors.secret}
                disabled={form.processing}
                onAccept={() => submit(true)}
            />
            <DialogFooter className="dialog-foot gap-2">
                <Button type="button" variant="neutral" onClick={onDone}>
                    {t('common.cancel')}
                </Button>
                <Button disabled={form.processing} data-test="save-bug">
                    {form.processing && <Spinner />}
                    {t('bugs.create')}
                </Button>
            </DialogFooter>
        </form>
    );
}

/** Mở bug từ kết quả Fail: tự điền test case, lần chạy, bước, expected, actual; evidence đi theo kết quả */
export function BugDialog({
    trigger,
    evidence,
    ...props
}: {
    project: string;
    draft: Partial<BugDraft>;
    members: Member[];
    /** File sẽ theo sang bug: hiện ra để người tạo biết đã đủ chưa */
    evidence: { id: number; name: string }[];
    trigger: ReactNode;
}) {
    const t = useT();
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <DialogContent
                className="max-h-[92svh] overflow-y-auto sm:max-w-6xl"
                onInteractOutside={(e) => e.preventDefault()}
            >
                <DialogTitle>{t('bugs.create')}</DialogTitle>
                <DialogDescription>{t('bugs.create_help')}</DialogDescription>
                <div
                    className="flex flex-wrap items-center gap-2"
                    data-test="bug-evidence"
                >
                    <Paperclip
                        className="size-[var(--icon-sm)] text-[var(--muted)]"
                        aria-hidden="true"
                    />
                    {evidence.length === 0 ? (
                        <span className="muted">{t('bugs.no_evidence')}</span>
                    ) : (
                        <>
                            <span className="muted">
                                {t('runs.evidence', {
                                    count: evidence.length,
                                })}
                            </span>
                            {evidence.map((a) => (
                                <span
                                    key={a.id}
                                    className="tag [overflow-wrap:anywhere]"
                                >
                                    {a.name}
                                </span>
                            ))}
                        </>
                    )}
                </div>
                <BugForm {...props} onDone={() => setOpen(false)} />
            </DialogContent>
        </Dialog>
    );
}

function RetestForm({
    project,
    number,
    resultId,
    build,
    initial,
    onDone,
}: {
    project: string;
    number: number;
    resultId?: number;
    build?: string | null;
    initial?: RetestResult;
    onDone: () => void;
}) {
    const t = useT();
    const form = useForm({
        result: initial ?? ('fixed' as RetestResult),
        build: build ?? '',
        note: '',
    });
    const errors = form.errors as Record<string, string | undefined>;
    const submit = (accept = false) => {
        form.transform((data) => ({
            ...data,
            build: data.build || null,
            note: data.note || null,
            test_result_id: resultId ?? null,
            ...(accept ? { accept_secret: true } : {}),
        }));
        form.post(`/projects/${project}/ticket/${project}-${number}/retests`, {
            preserveScroll: true,
            onSuccess: onDone,
        });
    };

    return (
        <form
            noValidate
            className="grid gap-5"
            onSubmit={(e) => {
                e.preventDefault();
                submit();
            }}
        >
            <fieldset className="grid gap-3">
                <legend className="label mb-2">
                    {t('bugs.retest_result')}
                </legend>
                {RETEST_RESULTS.map((value) => (
                    <label key={value} className="check-card">
                        <input
                            type="radio"
                            className="tick"
                            name="retest"
                            value={value}
                            checked={form.data.result === value}
                            data-test={`retest-${value}`}
                            onChange={() => form.setData('result', value)}
                        />
                        <span className="grid gap-0.5">
                            <strong className="font-semibold">
                                {t(`bugs.retest.${value}`)}
                            </strong>
                            <span className="text-[var(--muted)]">
                                {t(`bugs.retest.${value}_help`)}
                            </span>
                        </span>
                    </label>
                ))}
            </fieldset>
            <div className="field">
                <Label htmlFor="r-build">{t('bugs.build')}</Label>
                <Input
                    id="r-build"
                    maxLength={255}
                    value={form.data.build}
                    onChange={(e) => form.setData('build', e.target.value)}
                />
                <InputError message={errors.build} />
            </div>
            <RichText
                id="r-note"
                label={t('runs.note')}
                rows={3}
                maxLength={20000}
                value={form.data.note}
                error={errors.note}
                onChange={(value) => form.setData('note', value)}
            />
            <SecretWarning
                message={errors.secret}
                disabled={form.processing}
                onAccept={() => submit(true)}
            />
            <DialogFooter className="gap-2">
                <Button type="button" variant="neutral" onClick={onDone}>
                    {t('common.cancel')}
                </Button>
                <Button disabled={form.processing} data-test="save-retest">
                    {form.processing && <Spinner />}
                    {t('common.save')}
                </Button>
            </DialogFooter>
        </form>
    );
}

/** Ghi kết quả retest của một bug */
export function RetestDialog({
    bugKey,
    trigger,
    ...props
}: {
    bugKey: string;
    project: string;
    number: number;
    resultId?: number;
    build?: string | null;
    initial?: RetestResult;
    trigger: ReactNode;
}) {
    const t = useT();
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <DialogContent className="max-h-[92svh] overflow-y-auto sm:max-w-3xl">
                <DialogTitle>
                    {t('bugs.retest_of', { key: bugKey })}
                </DialogTitle>
                <DialogDescription>{t('bugs.retest_help')}</DialogDescription>
                <RetestForm {...props} onDone={() => setOpen(false)} />
            </DialogContent>
        </Dialog>
    );
}
