import { Head, router, usePoll } from '@inertiajs/react';
import {
    KeyRound,
    MonitorCog,
    Pencil,
    Plus,
    Trash2,
    TriangleAlert,
    Users,
} from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import AgentTabs from '@/components/agents/agent-tabs';
import {
    accountLabel,
    agentName,
    RunnerStatePill,
} from '@/components/agents/pills';
import CodeText from '@/components/code-text';
import ConfirmDialog from '@/components/confirm-dialog';
import CopyBox from '@/components/copy-box';
import GuideLink from '@/components/guide-link';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { ExpiryPill } from '@/components/tokens';
import { Button } from '@/components/ui/button';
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
import ProjectLayout from '@/layouts/project-layout';
import { formatDateTime } from '@/lib/audit';
import { postJson } from '@/lib/http';
import { useLocale, useT } from '@/lib/i18n';
import { RUNNER_MODES } from '@/types/job';
import type { RunnerAgent, RunnerMode, RunnerRow } from '@/types/job';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';

/** TM_RUNNER_TOKEN, hoặc TM_RUNNER_TOKEN_BOOK_API với hệ thống _book-api (cùng quy ước với tm sync) */
const suffix = (namespace: string | null) =>
    namespace
        ? `_${namespace
              .replace(/^_/, '')
              .replace(/[^a-z0-9]+/gi, '_')
              .toUpperCase()}`
        : '';

/** "Claude Code 2.1.339 (gói cá nhân)" */
const agentLine = (agent: RunnerAgent, t: ReturnType<typeof useT>): string => {
    const account = accountLabel(agent);

    return [agentName(agent.id), agent.version, account && `(${t(account)})`]
        .filter(Boolean)
        .join(' ');
};

/** Token mới và hai bước mở runner. Token chỉ hiện một lần nên chỉ đóng được bằng nút. */
function SetupDialog({
    token,
    serverUrl,
    namespace,
    onClose,
}: {
    token: string;
    serverUrl: string;
    namespace: string | null;
    onClose: () => void;
}) {
    const t = useT();

    return (
        <Dialog open>
            <DialogContent className="max-h-[92svh] overflow-y-auto sm:max-w-2xl [&>button]:hidden">
                <DialogTitle>{t('runners.setup_title')}</DialogTitle>
                <DialogDescription className="callout callout-amber">
                    <TriangleAlert className="i flex-none" aria-hidden="true" />
                    <span className="text-[var(--text)]">
                        {t('runners.copy_now')}
                    </span>
                </DialogDescription>
                <div className="grid gap-2">
                    <p>
                        <CodeText text={t('runners.step_env')} />
                    </p>
                    <CopyBox
                        test="runner-env"
                        language="env"
                        text={`TM_URL=${serverUrl}\nTM_RUNNER_TOKEN${suffix(namespace)}=${token}`}
                    />
                </div>
                <div className="grid gap-2">
                    <p>{t('runners.step_run')}</p>
                    <CopyBox
                        language="bash"
                        text={`node scripts/test-management/tm-runner.mjs${namespace ? ` --system ${namespace}` : ''}`}
                    />
                </div>
                <DialogFooter>
                    <Button data-test="runner-done" onClick={onClose}>
                        {t('runners.done')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

/** Tài khoản AI của dự án: Project Manager chọn, người khác chỉ xem đang ở chế độ nào */
function ModeCard({
    project,
    mode,
    editable,
}: {
    project: string;
    mode: RunnerMode;
    editable: boolean;
}) {
    const t = useT();
    const [picked, setPicked] = useState<RunnerMode>(mode);
    const [busy, setBusy] = useState(false);
    const submit = (e: FormEvent) => {
        e.preventDefault();
        router.put(
            `/projects/${project}/jobs/runner-mode`,
            { mode: picked },
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
            },
        );
    };

    return (
        <section className="card grid gap-5" data-tour="runner-mode">
            <Heading
                variant="small"
                title={t('runners.mode')}
                description={t(
                    editable ? 'runners.mode_help' : 'runners.mode_view',
                )}
            />
            {editable ? (
                <form noValidate className="grid gap-5" onSubmit={submit}>
                    <fieldset>
                        <legend className="sr-only">{t('runners.mode')}</legend>
                        <div className="select-cards">
                            {RUNNER_MODES.map((value) => (
                                <label
                                    key={value}
                                    className="select-card flex-[1_1_16rem]"
                                >
                                    <input
                                        type="radio"
                                        name="mode"
                                        value={value}
                                        checked={picked === value}
                                        onChange={() => setPicked(value)}
                                    />
                                    <span>
                                        <span className="select-card__name">
                                            {t(`runners.mode.${value}`)}
                                        </span>
                                        <span className="select-card__meta">
                                            {t(`runners.mode.${value}_help`)}
                                        </span>
                                    </span>
                                </label>
                            ))}
                        </div>
                    </fieldset>
                    <div className="form-actions">
                        <Button
                            type="submit"
                            disabled={busy || picked === mode}
                            data-test="save-runner-mode"
                        >
                            {busy && <Spinner />}
                            {t('common.save')}
                        </Button>
                    </div>
                </form>
            ) : (
                <p data-test="runner-mode">
                    <strong>{t(`runners.mode.${mode}`)}</strong>
                    <span className="muted block">
                        {t(`runners.mode.${mode}_help`)}
                    </span>
                </p>
            )}
        </section>
    );
}

function RunnerForm({
    base,
    mode,
    runner,
    onCreated,
    onClose,
}: {
    base: string;
    mode: RunnerMode;
    runner: RunnerRow | null;
    onCreated: (token: string) => void;
    onClose: () => void;
}) {
    const t = useT();
    const [name, setName] = useState(runner?.name ?? '');
    const [shared, setShared] = useState(runner?.shared ?? mode === 'shared');
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    const create = async () => {
        setBusy(true);

        try {
            const res = await postJson<{ token: string }>(base, {
                name,
                shared,
            });

            if (res.ok) {
                onCreated(res.data.token);
                router.reload({ only: ['runners'] });
            } else {
                setErrors(res.errors);
            }
        } catch {
            setErrors({ name: t('runners.failed') });
        } finally {
            setBusy(false);
        }
    };
    const submit = (e: FormEvent) => {
        e.preventDefault();

        if (runner === null) {
            void create();

            return;
        }

        router.patch(
            `${base}/${runner.id}`,
            { name, shared },
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onError: setErrors,
                onSuccess: onClose,
                onFinish: () => setBusy(false),
            },
        );
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="sm:max-w-xl">
                <DialogTitle>
                    {t(runner ? 'runners.edit' : 'runners.add')}
                </DialogTitle>
                <DialogDescription>{t('runners.help')}</DialogDescription>
                <form noValidate className="grid gap-5" onSubmit={submit}>
                    <div className="field">
                        <Label htmlFor="runner-name">{t('runners.name')}</Label>
                        <Input
                            id="runner-name"
                            required
                            maxLength={100}
                            value={name}
                            placeholder={t('runners.name_placeholder')}
                            onChange={(e) => setName(e.target.value)}
                            aria-invalid={errors.name ? true : undefined}
                        />
                        <InputError message={errors.name} />
                    </div>
                    <fieldset className="field">
                        <legend className="label mb-2">
                            {t('runners.use')}
                        </legend>
                        <div className="select-cards">
                            {[false, true].map((value) => {
                                const key = value ? 'shared' : 'own';

                                return (
                                    <label key={key} className="select-card">
                                        <input
                                            type="radio"
                                            name="shared"
                                            checked={shared === value}
                                            onChange={() => setShared(value)}
                                        />
                                        <span>
                                            <span className="select-card__name">
                                                {t(`runners.use.${key}`)}
                                            </span>
                                            <span className="select-card__meta">
                                                {t(`runners.use.${key}_help`)}
                                            </span>
                                        </span>
                                    </label>
                                );
                            })}
                        </div>
                        {shared !== (mode === 'shared') && mode !== 'any' && (
                            <p className="help">
                                {t(`runners.mode_conflict.${mode}`)}
                            </p>
                        )}
                    </fieldset>
                    <DialogFooter className="gap-2">
                        <Button
                            type="button"
                            variant="neutral"
                            onClick={onClose}
                        >
                            {t('common.cancel')}
                        </Button>
                        <Button
                            type="submit"
                            disabled={busy}
                            data-test="save-runner"
                        >
                            {busy && <Spinner />}
                            {t(runner ? 'common.save' : 'runners.add')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/** Runner của dự án: máy nào đang mở, có agent nào */
export default function Runners({
    project,
    can,
    serverUrl,
    mode,
    runners,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    serverUrl: string;
    mode: RunnerMode;
    runners: RunnerRow[];
}) {
    const t = useT();
    const locale = useLocale();
    const base = `/projects/${project.code}/jobs/runners`;
    const [form, setForm] = useState<RunnerRow | 'new' | null>(null);
    const [token, setToken] = useState<string | null>(null);
    const [asking, setAsking] = useState<{
        kind: 'renew' | 'revoke';
        runner: RunnerRow;
    } | null>(null);
    usePoll(10_000, { only: ['runners'] });

    const confirm = async () => {
        if (asking === null) {
            return;
        }

        const { kind, runner } = asking;
        setAsking(null);

        if (kind === 'revoke') {
            router.delete(`${base}/${runner.id}`, { preserveScroll: true });

            return;
        }

        const res = await postJson<{ token: string }>(
            `${base}/${runner.id}/token`,
            {},
        );

        if (res.ok) {
            setToken(res.data.token);
        }
    };

    return (
        <>
            <Head title={`${t('runners.title')} · ${project.code}`} />
            <ProjectLayout
                project={project}
                can={can}
                action={
                    <Button
                        data-test="add-runner"
                        onClick={() => setForm('new')}
                    >
                        <Plus />
                        {t('runners.add')}
                    </Button>
                }
            >
                <AgentTabs project={project.code} can={can} />
                <ModeCard
                    key={mode}
                    project={project.code}
                    mode={mode}
                    editable={can.update}
                />
                <section className="card grid gap-5">
                    <Heading
                        variant="small"
                        title={t('runners.title')}
                        description={t('runners.help')}
                    />
                    <GuideLink guide="runner" />
                    {runners.length === 0 ? (
                        <div className="empty">
                            <span
                                className="stat__icon tone-indigo"
                                aria-hidden="true"
                            >
                                <MonitorCog />
                            </span>
                            <strong className="text-[var(--text)]">
                                {t('runners.empty')}
                            </strong>
                        </div>
                    ) : (
                        <ul className="grid gap-3">
                            {runners.map((runner) => (
                                <li
                                    key={runner.id}
                                    data-test={`runner-${runner.id}`}
                                    className="grid gap-4 rounded-[12px] border border-[var(--border)] p-4"
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <span className="flex min-w-0 flex-[1_1_15rem] flex-wrap items-center gap-2">
                                            <strong className="[overflow-wrap:anywhere]">
                                                {runner.name}
                                            </strong>
                                            <RunnerStatePill
                                                state={runner.state}
                                            />
                                            <ExpiryPill
                                                at={runner.expires_at}
                                            />
                                            {mode === 'shared' &&
                                                !runner.shared && (
                                                    <span className="pill pill-no-dot pill-amber">
                                                        <TriangleAlert
                                                            className="size-4 shrink-0"
                                                            aria-hidden="true"
                                                        />
                                                        {t('runners.off_mode')}
                                                    </span>
                                                )}
                                            {runner.shared && (
                                                <span className="pill pill-no-dot pill-purple">
                                                    <Users
                                                        className="size-4 shrink-0"
                                                        aria-hidden="true"
                                                    />
                                                    {t('runners.shared')}
                                                </span>
                                            )}
                                        </span>
                                        <span className="flex flex-wrap gap-2">
                                            {runner.can.edit && (
                                                <>
                                                    <Button
                                                        size="sm"
                                                        variant="neutral"
                                                        data-test="edit-runner"
                                                        onClick={() =>
                                                            setForm(runner)
                                                        }
                                                    >
                                                        <Pencil />
                                                        {t('runners.edit')}
                                                    </Button>
                                                    <Button
                                                        size="sm"
                                                        variant="neutral"
                                                        data-test="renew-runner"
                                                        onClick={() =>
                                                            setAsking({
                                                                kind: 'renew',
                                                                runner,
                                                            })
                                                        }
                                                    >
                                                        <KeyRound />
                                                        {t('runners.renew')}
                                                    </Button>
                                                </>
                                            )}
                                            {runner.can.revoke && (
                                                <Button
                                                    size="sm"
                                                    variant="ghost-danger"
                                                    data-test="revoke-runner"
                                                    onClick={() =>
                                                        setAsking({
                                                            kind: 'revoke',
                                                            runner,
                                                        })
                                                    }
                                                >
                                                    <Trash2 />
                                                    {t('runners.revoke')}
                                                </Button>
                                            )}
                                        </span>
                                    </div>
                                    {runner.shared &&
                                        mode !== 'own' &&
                                        runner.agents.some(
                                            (a) => a.auth === 'subscription',
                                        ) && (
                                            <p
                                                className="callout callout-amber"
                                                data-test="shared-subscription"
                                            >
                                                <TriangleAlert
                                                    className="i"
                                                    aria-hidden="true"
                                                />
                                                <span>
                                                    {t(
                                                        'runners.shared_subscription',
                                                    )}
                                                </span>
                                            </p>
                                        )}
                                    <dl className="facts">
                                        <div className="sm:col-span-2">
                                            <dt>{t('runners.agents')}</dt>
                                            <dd>
                                                {runner.state === 'new'
                                                    ? '-'
                                                    : runner.agents.length === 0
                                                      ? t('runners.no_agents')
                                                      : runner.agents.map(
                                                            (a) => (
                                                                <span
                                                                    key={a.id}
                                                                    className="block"
                                                                >
                                                                    {agentLine(
                                                                        a,
                                                                        t,
                                                                    )}
                                                                </span>
                                                            ),
                                                        )}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt>{t('runners.owner')}</dt>
                                            <dd>{runner.owner ?? '-'}</dd>
                                        </div>
                                        <div>
                                            <dt>{t('runners.machine')}</dt>
                                            <dd>
                                                {[runner.host, runner.os]
                                                    .filter(Boolean)
                                                    .join(' · ') || '-'}
                                            </dd>
                                        </div>
                                        {runner.devices.length > 0 && (
                                            <div>
                                                <dt>{t('devices.mobile')}</dt>
                                                <dd>
                                                    {runner.devices.join(', ')}
                                                </dd>
                                            </div>
                                        )}
                                        <div>
                                            <dt>{t('runners.last_seen')}</dt>
                                            <dd>
                                                {formatDateTime(
                                                    runner.last_seen_at,
                                                    locale,
                                                )}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt>{t('runners.expires')}</dt>
                                            <dd>
                                                {formatDateTime(
                                                    runner.expires_at,
                                                    locale,
                                                )}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt>{t('runners.jobs')}</dt>
                                            <dd>{runner.jobs}</dd>
                                        </div>
                                    </dl>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </ProjectLayout>
            {form !== null && (
                <RunnerForm
                    base={base}
                    mode={mode}
                    runner={form === 'new' ? null : form}
                    onCreated={(created) => {
                        setForm(null);
                        setToken(created);
                    }}
                    onClose={() => setForm(null)}
                />
            )}
            {token !== null && (
                <SetupDialog
                    token={token}
                    serverUrl={serverUrl}
                    namespace={project.namespace}
                    onClose={() => setToken(null)}
                />
            )}
            {asking && (
                <ConfirmDialog
                    title={t(`runners.${asking.kind}_title`, {
                        name: asking.runner.name,
                    })}
                    description={t(`runners.${asking.kind}_help`)}
                    confirm={t(`runners.${asking.kind}`)}
                    variant={
                        asking.kind === 'renew' ? 'success' : 'destructive'
                    }
                    onConfirm={() => void confirm()}
                    onClose={() => setAsking(null)}
                />
            )}
        </>
    );
}

Runners.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
