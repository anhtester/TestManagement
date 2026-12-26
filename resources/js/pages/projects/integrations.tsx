import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Bot,
    Cable,
    ChevronRight,
    CloudDownload,
    Info,
    KeyRound,
    MonitorCog,
    RefreshCw,
    Settings2,
    TriangleAlert,
    Unlink,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import CodeText from '@/components/code-text';
import ConfirmDialog from '@/components/confirm-dialog';
import ExternalLink from '@/components/external-link';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import {
    TRACKER_NAMES,
    TrackerLogo,
    TRACKERS,
} from '@/components/service-meta';
import type { TrackerName } from '@/components/service-meta';
import SetupGuide from '@/components/setup-guide';
import TextLink from '@/components/text-link';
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
import { Switch } from '@/components/ui/switch';
import ProjectLayout from '@/layouts/project-layout';
import { formatDateTime } from '@/lib/audit';
import { CI_TOKEN_LINK, githubTokenLink } from '@/lib/ci';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';

type Tracker = {
    provider: TrackerName;
    base_url: string | null;
    target: string;
    account: string | null;
    token_hint: string;
    login: string | null;
    is_active: boolean;
    push_bugs: boolean;
    import_issues: boolean;
    import_filter: string | null;
    bug_type: string | null;
    /** mã lỗi của lần đồng bộ gần nhất, chữ ở integrations.error.* */
    error: string | null;
    url: string;
    links: number;
    failed: number;
    editor: string | null;
    checked_at: string | null;
    updated_at: string | null;
};

type Others = {
    ci: { name: string; target: string; ok: boolean } | null;
    chat: number;
    tokens: number;
    runners: number;
};

const TOKEN_LINK: Record<TrackerName, string> = {
    jira: 'https://id.atlassian.com/manage-profile/security/api-tokens',
    gitlab: CI_TOKEN_LINK.gitlab,
    github: githubTokenLink('issues=write'),
};

const PLACEHOLDER: Record<TrackerName, { target: string; token: string }> = {
    jira: { target: 'CRM', token: 'ATATT…' },
    gitlab: { target: 'group/project', token: 'glpat-…' },
    github: { target: 'owner/repo', token: 'github_pat_…' },
};

export default function Integrations({
    project,
    can,
    trackers,
    others,
    cron,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    trackers: Record<TrackerName, Tracker | null>;
    others: Others;
    /** Máy chủ có cron: đồng bộ cả lúc không ai mở hệ thống */
    cron: boolean;
}) {
    const t = useT();
    const isAdmin = Boolean(usePage().props.auth.user?.is_admin);
    const [editing, setEditing] = useState<TrackerName | null>(null);
    const base = `/projects/${project.code}`;
    const syncing = TRACKERS.some((name) => trackers[name]?.is_active);

    return (
        <>
            <Head
                title={`${t('projects.tab.integrations')} · ${project.code}`}
            />
            <ProjectLayout project={project} can={can}>
                {syncing && !cron && (
                    <p className="callout callout-blue">
                        <Info className="i" aria-hidden="true" />
                        <span>
                            {t('integrations.browser_only')}{' '}
                            {isAdmin && (
                                <TextLink href="/admin/background">
                                    {t('automation.github.all_day')}
                                </TextLink>
                            )}
                        </span>
                    </p>
                )}
                <section
                    className="card grid gap-5"
                    data-tour="integrations-trackers"
                >
                    <header className="grid gap-2">
                        <h2 className="text-xl">{t('integrations.title')}</h2>
                        <p className="muted">{t('integrations.lead')}</p>
                    </header>
                    <div className="notify-channels">
                        {TRACKERS.map((name) => (
                            <TrackerCard
                                key={name}
                                name={name}
                                base={`${base}/integrations/${name}`}
                                tracker={trackers[name]}
                                onEdit={() => setEditing(name)}
                            />
                        ))}
                    </div>
                    <div className="grid gap-2">
                        <h3 className="text-base font-semibold">
                            {t('integrations.how')}
                        </h3>
                        <ul className="grid list-disc gap-2 pl-6">
                            {(['push', 'pull', 'text'] as const).map((k) => (
                                <li key={k}>{t(`integrations.how.${k}`)}</li>
                            ))}
                        </ul>
                    </div>
                </section>
                <OthersCard base={base} others={others} />
            </ProjectLayout>
            {editing && (
                <TrackerDialog
                    name={editing}
                    url={`${base}/integrations/${editing}`}
                    tracker={trackers[editing]}
                    onClose={() => setEditing(null)}
                />
            )}
        </>
    );
}

/** Một nơi quản lý issue: chưa nối thì nút Nối, nối rồi thì trạng thái, đồng bộ ngay, cấu hình */
function TrackerCard({
    name,
    base,
    tracker,
    onEdit,
}: {
    name: TrackerName;
    base: string;
    tracker: Tracker | null;
    onEdit: () => void;
}) {
    const t = useT();
    const locale = useLocale();
    const [busy, setBusy] = useState(false);
    const label = TRACKER_NAMES[name];
    const send = (method: 'post' | 'patch', url: string, data = {}) =>
        router[method](url, data, {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
        });
    const state = !tracker
        ? null
        : !tracker.is_active
          ? (['', 'inactive'] as const)
          : tracker.error
            ? (['pill-red', 'broken'] as const)
            : (['pill-green', 'active'] as const);

    return (
        <div className="notify-channel" data-test={`tracker-${name}`}>
            <div className="notify-channel__head">
                <TrackerLogo name={name} />
                <h3>
                    {name === 'jira'
                        ? label
                        : t('integrations.issues_of', { name: label })}
                </h3>
                <span className={`pill ${state?.[0] ?? ''}`}>
                    {t(`integrations.${state?.[1] ?? 'not_connected'}`)}
                </span>
            </div>
            {tracker ? (
                <>
                    <span className="font-semibold [overflow-wrap:anywhere]">
                        <ExternalLink href={tracker.url} test={`open-${name}`}>
                            {tracker.target}
                        </ExternalLink>
                    </span>
                    <ul className="grid gap-1 text-[var(--muted)]">
                        <li>
                            {t(
                                tracker.push_bugs
                                    ? 'integrations.push_on'
                                    : 'integrations.push_off',
                            )}
                        </li>
                        <li>
                            {t(
                                tracker.import_issues
                                    ? 'integrations.import_on'
                                    : 'integrations.import_off',
                            )}
                        </li>
                        <li>
                            {t('integrations.links', {
                                count: formatNumber(tracker.links, locale),
                            })}
                        </li>
                        <li>
                            {tracker.checked_at
                                ? t('integrations.checked', {
                                      time: formatDateTime(
                                          tracker.checked_at,
                                          locale,
                                      ),
                                  })
                                : t('integrations.never')}
                        </li>
                    </ul>
                    {tracker.error && (
                        <p
                            className="callout callout-red"
                            role="alert"
                            data-test={`tracker-error-${name}`}
                        >
                            <TriangleAlert className="i" aria-hidden="true" />
                            <span>
                                <CodeText
                                    text={t(
                                        `integrations.error.${tracker.error}`,
                                        { name: label },
                                    )}
                                />
                            </span>
                        </p>
                    )}
                    {tracker.failed > 0 && (
                        <p className="callout callout-amber">
                            <TriangleAlert className="i" aria-hidden="true" />
                            <span>
                                {t('integrations.failed_links', {
                                    count: formatNumber(tracker.failed, locale),
                                })}
                            </span>
                        </p>
                    )}
                    <Switch
                        checked={tracker.is_active}
                        disabled={busy}
                        label={t('integrations.switch')}
                        className="justify-self-start"
                        data-test={`tracker-active-${name}`}
                        onChange={(is_active) =>
                            send('patch', base, { is_active })
                        }
                    />
                    <div className="form-actions mt-auto">
                        <Button
                            variant="neutral"
                            size="sm"
                            onClick={onEdit}
                            data-test={`tracker-settings-${name}`}
                        >
                            <Settings2 />
                            {t('integrations.settings')}
                        </Button>
                        <Button
                            variant="outline"
                            size="sm"
                            disabled={busy || !tracker.is_active}
                            onClick={() => send('post', `${base}/sync`)}
                            data-test={`tracker-sync-${name}`}
                        >
                            {busy ? <Spinner /> : <RefreshCw />}
                            {t('integrations.sync_now')}
                        </Button>
                    </div>
                </>
            ) : (
                <>
                    <p className="muted">{t(`integrations.${name}.about`)}</p>
                    <div className="form-actions mt-auto">
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={onEdit}
                            data-test={`tracker-connect-${name}`}
                        >
                            <Cable />
                            {t('integrations.connect', { name: label })}
                        </Button>
                    </div>
                </>
            )}
        </div>
    );
}

function TrackerDialog({
    name,
    url,
    tracker,
    onClose,
}: {
    name: TrackerName;
    url: string;
    tracker: Tracker | null;
    onClose: () => void;
}) {
    const t = useT();
    const locale = useLocale();
    const label = TRACKER_NAMES[name];
    const [removing, setRemoving] = useState(false);
    const form = useForm({
        base_url: tracker?.base_url ?? '',
        target: tracker?.target ?? '',
        account: tracker?.account ?? '',
        token: '',
        push_bugs: tracker?.push_bugs ?? true,
        import_issues: tracker?.import_issues ?? false,
        import_filter: tracker?.import_filter ?? '',
        bug_type: tracker?.bug_type ?? '',
    });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put(url, { preserveScroll: true, onSuccess: onClose });
    };
    const text = (
        field: 'base_url' | 'target' | 'account' | 'import_filter' | 'bug_type',
        key: string,
        placeholder: string,
    ) => (
        <div className="field">
            <Label htmlFor={`tracker-${field}`}>
                {t(`integrations.${key}`)}
            </Label>
            <Input
                id={`tracker-${field}`}
                required={field === 'target'}
                type={field === 'account' ? 'email' : 'text'}
                value={form.data[field]}
                onChange={(e) => form.setData(field, e.target.value)}
                placeholder={placeholder}
                aria-invalid={form.errors[field] ? true : undefined}
                autoComplete="off"
                spellCheck={false}
            />
            <p className="help">
                <CodeText text={t(`integrations.${key}_help`)} />
            </p>
            <InputError message={form.errors[field]} />
        </div>
    );

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent
                className="sm:max-w-3xl"
                onInteractOutside={(e) => e.preventDefault()}
            >
                <DialogTitle>
                    {t('integrations.connect', { name: label })}
                </DialogTitle>
                <DialogDescription>
                    {tracker?.editor
                        ? t('integrations.settings_by', {
                              name: tracker.editor,
                              time: formatDateTime(tracker.updated_at, locale),
                          })
                        : t(`integrations.${name}.about`)}
                </DialogDescription>
                <form
                    noValidate
                    onSubmit={submit}
                    className="grid gap-5"
                    data-test="tracker-form"
                >
                    <p className="callout callout-blue">
                        <KeyRound className="i" aria-hidden="true" />
                        <span>
                            <CodeText
                                text={t(`integrations.step.${name}.token`)}
                            />{' '}
                            <ExternalLink href={TOKEN_LINK[name]}>
                                {t(`link.${name}_token`)}
                            </ExternalLink>
                        </span>
                    </p>
                    <div className="grid gap-5 md:grid-cols-2">
                        {name !== 'github' &&
                            text(
                                'base_url',
                                `base_url.${name}`,
                                name === 'jira'
                                    ? 'https://company.atlassian.net'
                                    : 'https://gitlab.com',
                            )}
                        {text(
                            'target',
                            `target.${name}`,
                            PLACEHOLDER[name].target,
                        )}
                        {name === 'jira' &&
                            text('account', 'account', 'name@company.com')}
                        <div className="field">
                            <div className="guide-head">
                                <Label htmlFor="tracker-token">
                                    {t('integrations.token')}
                                </Label>
                                <SetupGuide
                                    name={`${name}_token`}
                                    href={TOKEN_LINK[name]}
                                    need={`${name}_issues`}
                                />
                            </div>
                            <PasswordInput
                                id="tracker-token"
                                required={!tracker}
                                value={form.data.token}
                                onChange={(e) =>
                                    form.setData('token', e.target.value)
                                }
                                placeholder={PLACEHOLDER[name].token}
                                aria-invalid={
                                    form.errors.token ? true : undefined
                                }
                                autoComplete="new-password"
                            />
                            <p className="help">
                                {tracker
                                    ? t('integrations.token_keep', {
                                          hint: tracker.token_hint,
                                      })
                                    : t('integrations.token_help')}
                            </p>
                            <InputError message={form.errors.token} />
                        </div>
                    </div>
                    <div className="field">
                        <Switch
                            checked={form.data.push_bugs}
                            label={t('integrations.push_bugs')}
                            className="justify-self-start"
                            data-test="tracker-push"
                            onChange={(on) => form.setData('push_bugs', on)}
                        />
                        <p className="help">
                            {t('integrations.push_bugs_help')}
                        </p>
                    </div>
                    {name === 'jira' && text('bug_type', 'bug_type', 'Bug')}
                    <div className="field">
                        <Switch
                            checked={form.data.import_issues}
                            label={t('integrations.import_issues')}
                            className="justify-self-start"
                            data-test="tracker-import"
                            onChange={(on) => form.setData('import_issues', on)}
                        />
                        <p className="help">
                            {t('integrations.import_issues_help')}
                        </p>
                    </div>
                    {form.data.import_issues &&
                        text(
                            'import_filter',
                            name === 'jira' ? 'filter.jira' : 'filter.git',
                            name === 'jira' ? 'issuetype = Bug' : 'bug, qa',
                        )}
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
                            disabled={form.processing}
                            data-test="tracker-save"
                        >
                            {form.processing ? (
                                <Spinner />
                            ) : (
                                !tracker && <Cable />
                            )}
                            {tracker
                                ? t('common.save')
                                : t('integrations.connect', { name: label })}
                        </Button>
                    </DialogFooter>
                </form>
                {tracker && (
                    <DialogFooter className="!justify-start border-t border-[var(--border)] pt-4">
                        <Button
                            variant="ghost-danger"
                            onClick={() => setRemoving(true)}
                            data-test="tracker-disconnect"
                        >
                            <Unlink />
                            {t('integrations.disconnect')}
                        </Button>
                    </DialogFooter>
                )}
                {removing && tracker && (
                    <ConfirmDialog
                        title={t('integrations.disconnect')}
                        description={t('integrations.disconnect_text', {
                            name: label,
                            target: tracker.target,
                        })}
                        confirm={t('integrations.disconnect')}
                        onClose={() => setRemoving(false)}
                        onConfirm={() =>
                            router.delete(url, {
                                preserveScroll: true,
                                onFinish: () => {
                                    setRemoving(false);
                                    onClose();
                                },
                            })
                        }
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}

/** Lối vào các kết nối có trang riêng */
function OthersCard({ base, others }: { base: string; others: Others }) {
    const t = useT();
    const locale = useLocale();
    const count = (n: number) =>
        n > 0
            ? t('integrations.other.count', { count: formatNumber(n, locale) })
            : null;
    const items: [string, string, LucideIcon, string | null, boolean][] = [
        [
            'ci',
            '/automation/github',
            CloudDownload,
            others.ci && `${others.ci.name} · ${others.ci.target}`,
            others.ci?.ok ?? true,
        ],
        [
            'chat',
            '/chat',
            Bot,
            others.chat > 0 ? t('integrations.other.on') : null,
            true,
        ],
        ['tokens', '/tokens', KeyRound, count(others.tokens), true],
        ['runners', '/jobs/runners', MonitorCog, count(others.runners), true],
    ];

    return (
        <section className="card grid gap-5" data-tour="integrations-others">
            <h2 className="text-xl">{t('integrations.others')}</h2>
            <div className="notify-channels">
                {items.map(([key, path, Icon, state, ok]) => (
                    <Link
                        key={key}
                        href={`${base}${path}`}
                        className="notify-channel stat--link"
                        data-test={`other-${key}`}
                    >
                        <span className="notify-channel__head">
                            <Icon className="i" aria-hidden="true" />
                            <strong className="font-semibold">
                                {t(`integrations.other.${key}`)}
                            </strong>
                            <ChevronRight
                                className="i ml-auto"
                                aria-hidden="true"
                            />
                        </span>
                        <span className="text-[var(--muted)]">
                            {t(`integrations.other.${key}_text`)}
                        </span>
                        <span className="mt-auto">
                            <span
                                className={`pill ${state ? (ok ? 'pill-green' : 'pill-red') : ''}`}
                            >
                                {state ?? t('integrations.not_connected')}
                            </span>
                        </span>
                    </Link>
                ))}
            </div>
        </section>
    );
}

Integrations.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
