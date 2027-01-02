import { Link, router, useForm } from '@inertiajs/react';
import {
    BadgeCheck,
    Ban,
    FlaskConical,
    Pencil,
    TriangleAlert,
} from 'lucide-react';
import { useState } from 'react';
import StartJob from '@/components/agents/start-job';
import { assetUrl, Fact } from '@/components/asset-browser';
import { PlatformLabel, platformIcon } from '@/components/asset-pills';
import RichText from '@/components/editor/rich-text';
import InputError from '@/components/input-error';
import Markdown from '@/components/markdown';
import ReasonDialog from '@/components/reason-dialog';
import { RetestDialog } from '@/components/runs/bug-forms';
import { SeverityDot, severityIcon } from '@/components/runs/pills';
import { AttachmentList } from '@/components/tickets/attachments';
import { CandidatePicker } from '@/components/tickets/picker';
import SecretWarning from '@/components/tickets/secret-warning';
import { ticketUrl } from '@/components/tickets/ticket-card';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import { DatePicker } from '@/components/ui/date-picker';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { editMarks } from '@/lib/changed-fields';
import type { Seen } from '@/lib/changed-fields';
import { formatDate, useLocale, useT } from '@/lib/i18n';
import { daysFromToday } from '@/lib/iso-date';
import { RESOLUTIONS, SEVERITIES } from '@/types/run';
import type { BugInfo, RetestResult } from '@/types/run';
import type { TicketDetail } from '@/types/ticket';

const RETEST_TONE: Record<RetestResult, string> = {
    fixed: 'pill-green',
    not_fixed: 'pill-red',
    partial: 'pill-amber',
    cannot_verify: '',
};

const TEXTS = ['steps', 'expected', 'actual'] as const;

function EditBug({
    url,
    bug,
    seen,
    onDone,
}: {
    url: string;
    bug: BugInfo;
    seen: Seen;
    onDone: () => void;
}) {
    const t = useT();
    // giá trị lúc mở form: chỉ gửi ô đã sửa, không ghi đè ô người khác vừa đổi
    const [initial] = useState({
        steps: bug.steps ?? '',
        expected: bug.expected ?? '',
        actual: bug.actual ?? '',
        environment: bug.environment ?? '',
        build: bug.build ?? '',
        found_on: bug.found_on ?? '',
        platform: (bug.platform ?? '') as string,
    });
    const [marks] = useState(seen);
    const form = useForm(initial);
    const errors = form.errors as Record<string, string | undefined>;
    const submit = (accept = false) => {
        form.transform((data) => ({
            ...Object.fromEntries(
                Object.entries(data)
                    .filter(
                        ([k, v]) => v !== initial[k as keyof typeof initial],
                    )
                    .map(([k, v]) => [k, v || null]),
            ),
            ...editMarks(initial, data, marks),
            ...(accept ? { accept_secret: true } : {}),
        }));
        if (form.isDirty) {
            form.patch(url, { preserveScroll: true, onSuccess: onDone });
        } else {
            onDone();
        }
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
            {TEXTS.map((name) => (
                <RichText
                    key={name}
                    id={`bug-${name}`}
                    label={t(`bugs.${name}`)}
                    rows={name === 'steps' ? 6 : 3}
                    maxLength={20000}
                    value={form.data[name]}
                    error={errors[name]}
                    onChange={(value) => form.setData(name, value)}
                />
            ))}
            <div className="grid gap-5 sm:grid-cols-2">
                {(['environment', 'build'] as const).map((name) => (
                    <div className="field" key={name}>
                        <Label htmlFor={`bug-${name}`}>
                            {t(`bugs.${name}`)}
                        </Label>
                        <Textarea
                            rows={1}
                            autosize
                            id={`bug-${name}`}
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
                <div className="field">
                    <Label htmlFor="bug-platform">
                        {t('audit.field.platform')}
                    </Label>
                    <Combobox
                        id="bug-platform"
                        value={form.data.platform}
                        options={[
                            { value: '', label: '-' },
                            ...['web', 'mobile', 'api'].map((value) => ({
                                value,
                                label: t(`assets.platform.${value}`),
                                icon: platformIcon(value),
                            })),
                        ]}
                        onChange={(value) => form.setData('platform', value)}
                    />
                </div>
                <div className="field">
                    <Label htmlFor="bug-found">{t('bugs.found_on')}</Label>
                    <DatePicker
                        id="bug-found"
                        max={daysFromToday(0)}
                        value={form.data.found_on}
                        onChange={(value) => form.setData('found_on', value)}
                    />
                </div>
            </div>
            <InputError message={errors.form} />
            <SecretWarning
                message={errors.secret}
                disabled={form.processing}
                onAccept={() => submit(true)}
            />
            <div className="form-actions">
                <Button type="button" variant="neutral" onClick={onDone}>
                    {t('common.cancel')}
                </Button>
                <Button disabled={form.processing} data-test="save-bug-info">
                    {t('common.save')}
                </Button>
            </div>
        </form>
    );
}

/** Phần riêng của ticket Bug: tái hiện, mong đợi, thực tế, nơi phát hiện, evidence gốc, lịch sử retest */
export default function BugBlock({
    project,
    ticket,
    bug,
    canRunJobs,
}: {
    project: string;
    ticket: TicketDetail;
    bug: BugInfo;
    canRunJobs: boolean;
}) {
    const t = useT();
    const locale = useLocale();
    const [editing, setEditing] = useState(false);
    const [rejecting, setRejecting] = useState(false);
    const url = ticketUrl(project, ticket.number);
    const edit = ticket.can.edit;
    const save = (data: Record<string, string | number | null>) =>
        router.patch(url, data, { preserveScroll: true, preserveState: true });

    return (
        <>
            {ticket.unconfirmed && (
                <div className="callout callout-amber">
                    <TriangleAlert className="i" aria-hidden="true" />
                    <span className="flex-1">{t('bugs.unconfirmed_help')}</span>
                    {bug.can_reject && (
                        <Button
                            variant="neutral"
                            size="sm"
                            className="flex-none"
                            data-test="reject-bug"
                            onClick={() => setRejecting(true)}
                        >
                            <Ban />
                            {t('bugs.reject')}
                        </Button>
                    )}
                    {edit && (
                        <Button
                            variant="success"
                            size="sm"
                            className="flex-none"
                            data-test="confirm-bug"
                            onClick={() =>
                                router.post(
                                    `${url}/confirm`,
                                    {},
                                    { preserveScroll: true },
                                )
                            }
                        >
                            <BadgeCheck />
                            {t('bugs.confirm')}
                        </Button>
                    )}
                </div>
            )}
            {rejecting && (
                <ReasonDialog
                    title={t('bugs.reject_title')}
                    description={t('bugs.reject_help')}
                    label={t('bugs.reject_reason')}
                    confirm={t('bugs.reject')}
                    field="reason"
                    required
                    url={`${url}/reject`}
                    onClose={() => setRejecting(false)}
                />
            )}
            <section className="grid gap-5" data-test="bug">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h3 className="text-base font-semibold text-[var(--muted)]">
                        {t('bugs.info')}
                    </h3>
                    {edit && !editing && (
                        <Button
                            variant="outline"
                            size="sm"
                            data-test="edit-bug"
                            onClick={() => setEditing(true)}
                        >
                            <Pencil />
                            {t('tickets.edit')}
                        </Button>
                    )}
                </div>
                <div className="grid gap-5 sm:grid-cols-2">
                    <div className="field">
                        <Label htmlFor="bug-severity">Severity</Label>
                        {edit ? (
                            <Combobox
                                id="bug-severity"
                                value={bug.severity ?? ''}
                                options={[
                                    { value: '', label: '-' },
                                    ...SEVERITIES.map((value) => ({
                                        value,
                                        label: t(`bugs.severity.${value}`),
                                        icon: severityIcon(value),
                                    })),
                                ]}
                                onChange={(value) =>
                                    save({ severity: value || null })
                                }
                            />
                        ) : (
                            <SeverityDot severity={bug.severity} />
                        )}
                    </div>
                    <div className="field">
                        <Label htmlFor="bug-resolution">
                            {t('bugs.resolution')}
                        </Label>
                        {bug.can_resolve ? (
                            <Combobox
                                id="bug-resolution"
                                value={bug.resolution ?? ''}
                                options={[
                                    {
                                        value: '',
                                        label: t('bugs.no_resolution'),
                                    },
                                    ...RESOLUTIONS.map((value) => ({
                                        value,
                                        label: t(`bugs.resolution.${value}`),
                                    })),
                                ]}
                                onChange={(value) =>
                                    save({ resolution: value || null })
                                }
                            />
                        ) : (
                            <span>
                                {t(
                                    bug.resolution
                                        ? `bugs.resolution.${bug.resolution}`
                                        : 'bugs.no_resolution',
                                )}
                            </span>
                        )}
                    </div>
                </div>
                {editing ? (
                    <EditBug
                        url={url}
                        bug={bug}
                        seen={ticket.seen}
                        onDone={() => setEditing(false)}
                    />
                ) : (
                    <>
                        {TEXTS.map((name) => (
                            <div key={name} className="grid gap-1">
                                <span className="font-semibold">
                                    {t(`bugs.${name}`)}
                                </span>
                                <Markdown rich text={bug[name]} />
                            </div>
                        ))}
                        <dl className="facts">
                            <Fact label="Test case">
                                <span className="grid justify-items-start gap-2">
                                    {bug.test_case ? (
                                        <Link
                                            className="text-link font-mono"
                                            href={assetUrl(
                                                project,
                                                'test-cases',
                                                { open: bug.test_case.key },
                                            )}
                                        >
                                            {bug.test_case.key}
                                        </Link>
                                    ) : (
                                        '-'
                                    )}
                                    {edit && !bug.test_case && (
                                        <CandidatePicker
                                            project={project}
                                            kind="test_case"
                                            placeholder={t(
                                                'assets.search_test_cases',
                                            )}
                                            onPick={(c) =>
                                                save({ test_case_id: c.id })
                                            }
                                            trigger={
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                >
                                                    {t('tickets.attach_case')}
                                                </Button>
                                            }
                                        />
                                    )}
                                </span>
                            </Fact>
                            {(bug.test_case?.requirements.length ?? 0) > 0 && (
                                <Fact label="Requirement">
                                    {bug.test_case?.requirements.map((id) => (
                                        <Link
                                            key={id}
                                            className="text-link block font-mono"
                                            href={assetUrl(
                                                project,
                                                'requirements',
                                                { open: id },
                                            )}
                                        >
                                            {id}
                                        </Link>
                                    ))}
                                </Fact>
                            )}
                            {bug.run && (
                                <Fact label={t('audit.type.test_run')}>
                                    <Link
                                        className="text-link font-mono"
                                        href={`/projects/${project}/run/${project}-R${bug.run.number}${bug.test_case ? `?open=${bug.test_case.key}` : ''}`}
                                    >
                                        {bug.run.key}
                                    </Link>
                                </Fact>
                            )}
                            {bug.platform && (
                                <Fact label={t('audit.field.platform')}>
                                    <PlatformLabel platform={bug.platform} />
                                </Fact>
                            )}
                            {bug.found_on && (
                                <Fact label={t('bugs.found_on')}>
                                    {formatDate(bug.found_on, locale)}
                                </Fact>
                            )}
                            {bug.build && (
                                <Fact label={t('bugs.build')} wide>
                                    <Markdown inline text={bug.build} />
                                </Fact>
                            )}
                            {bug.environment && (
                                <Fact label={t('bugs.environment')} wide>
                                    <Markdown inline text={bug.environment} />
                                </Fact>
                            )}
                            {bug.confirmed_by && (
                                <Fact label={t('bugs.confirmed_by')}>
                                    {bug.confirmed_by}
                                </Fact>
                            )}
                        </dl>
                    </>
                )}
                {bug.evidence.length > 0 && (
                    <div className="grid gap-2">
                        <span className="font-semibold">
                            {t('runs.evidence', {
                                count: bug.evidence.length,
                            })}
                        </span>
                        <AttachmentList
                            project={project}
                            items={bug.evidence}
                        />
                    </div>
                )}
            </section>
            {(bug.retests.length > 0 || bug.can_retest) && (
                <section className="grid gap-3">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <h3 className="text-base font-semibold text-[var(--muted)]">
                            {t('bugs.retests', { count: bug.retests.length })}
                        </h3>
                        <span className="ml-auto flex flex-wrap gap-2">
                            {canRunJobs && bug.can_retest && (
                                <StartJob
                                    project={project}
                                    target={{ bug: ticket.number }}
                                    name={ticket.key}
                                    help={t('jobs.start_bug_help')}
                                    label={t('jobs.retest')}
                                    variant="outline"
                                    size="sm"
                                    workflow="retest-fixed-bugs"
                                />
                            )}
                            {bug.can_retest && (
                                <RetestDialog
                                    project={project}
                                    number={ticket.number}
                                    bugKey={ticket.key}
                                    trigger={
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            data-test="add-retest"
                                        >
                                            <FlaskConical />
                                            {t('bugs.retest_action')}
                                        </Button>
                                    }
                                />
                            )}
                        </span>
                    </div>
                    <ul className="grid gap-3">
                        {bug.retests.map((r) => (
                            <li
                                key={r.id}
                                className="grid gap-1 border-l-2 border-[var(--border-strong)] pl-4"
                            >
                                <span className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                    <span
                                        className={`pill pill-no-dot ${RETEST_TONE[r.result]}`}
                                    >
                                        {t(`bugs.retest.${r.result}`)}
                                    </span>
                                    <span>{formatDate(r.date, locale)}</span>
                                    <span className="text-[var(--muted)]">
                                        {r.agent
                                            ? t('tickets.by_agent', {
                                                  agent: r.agent,
                                              })
                                            : r.by}
                                    </span>
                                    {r.run && (
                                        <Link
                                            className="text-link font-mono"
                                            href={`/projects/${project}/run/${project}-R${r.run.number}${bug.test_case ? `?open=${bug.test_case.key}` : ''}`}
                                        >
                                            {r.run.key}
                                        </Link>
                                    )}
                                </span>
                                {r.build && (
                                    <span className="text-[var(--muted)]">
                                        {t('bugs.build')}: {r.build}
                                    </span>
                                )}
                                {r.note && <Markdown rich text={r.note} />}
                            </li>
                        ))}
                    </ul>
                </section>
            )}
        </>
    );
}
