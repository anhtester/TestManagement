import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    CircleAlert,
    CircleCheck,
    CircleMinus,
    CircleX,
    CloudDownload,
    GitBranch,
    Info,
    RefreshCw,
    Settings2,
    TriangleAlert,
    Unlink,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { ProviderLogo } from '@/components/sso-buttons';
import CodeText from '@/components/code-text';
import ColumnMenu from '@/components/column-menu';
import ConfirmDialog from '@/components/confirm-dialog';
import DataTable from '@/components/data-table';
import ExternalLink from '@/components/external-link';
import InputError from '@/components/input-error';
import Pager from '@/components/pager';
import type { Paginated } from '@/components/pager';
import PasswordInput from '@/components/password-input';
import SubTabs from '@/components/sub-tabs';
import TextLink from '@/components/text-link';
import SetupGuide from '@/components/setup-guide';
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
import { useColumns } from '@/hooks/use-columns';
import ProjectLayout from '@/layouts/project-layout';
import { formatDateTime } from '@/lib/audit';
import { CI_TOKEN_LINK, useCiText } from '@/lib/ci';
import type { CiProvider } from '@/lib/ci';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import { automationPages } from '@/lib/project-tabs';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';

type Source = {
    provider: CiProvider;
    /** GitLab tự dựng; null là gitlab.com */
    base_url: string | null;
    repo: string;
    branch: string | null;
    workflow: string | null;
    artifact: string | null;
    with_report: boolean;
    is_active: boolean;
    /** mã lỗi của lần hỏi gần nhất, chữ ở automation.<nơi chạy>.error.* */
    error: string | null;
    token_hint: string;
    login: string | null;
    editor: string | null;
    url: string;
    checked_at: string | null;
    updated_at: string | null;
};

type Status = 'imported' | 'exists' | 'skipped' | 'failed';

/** Một lượt chạy trên CI đã xét */
type Fetch = {
    id: number;
    title: string;
    branch: string | null;
    conclusion: string | null;
    url: string;
    attempt: number;
    status: Status;
    reason: string | null;
    message: string | null;
    kept: number;
    dropped: number;
    /** CRM-A12, null nếu không lấy được hoặc lần chạy đã xoá */
    run: string | null;
    ran_at: string;
};

const STATUS: Record<Status, [string, LucideIcon]> = {
    imported: ['pill-green', CircleCheck],
    exists: ['pill-blue', CircleCheck],
    skipped: ['', CircleMinus],
    failed: ['pill-red', CircleX],
};

export default function AutomationGitHub({
    project,
    can,
    source,
    fetches,
    cron,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    source: Source | null;
    fetches: Paginated<Fetch> | null;
    /** Máy chủ có cron: lấy cả lúc không ai mở hệ thống */
    cron: boolean;
}) {
    const t = useT();
    const isAdmin = Boolean(usePage().props.auth.user?.is_admin);
    const base = `/projects/${project.code}/automation`;

    return (
        <>
            <Head title={`${t('automation.github.tab')} · ${project.code}`} />
            <ProjectLayout project={project} can={can}>
                <SubTabs
                    pages={automationPages(project.code)}
                    label={t('automation.nav')}
                />
                {source?.is_active && !cron && (
                    <p className="callout callout-blue">
                        <Info className="i" aria-hidden="true" />
                        <span>
                            {t('automation.github.browser_only')}{' '}
                            {isAdmin && (
                                <TextLink href="/admin/background">
                                    {t('automation.github.all_day')}
                                </TextLink>
                            )}
                        </span>
                    </p>
                )}
                {source ? (
                    <Connection base={base} source={source} can={can} />
                ) : (
                    <Connect base={base} canUpdate={can.update} />
                )}
                {source && fetches && (
                    <Fetches
                        base={base}
                        code={project.code}
                        provider={source.provider}
                        fetches={fetches}
                    />
                )}
            </ProjectLayout>
        </>
    );
}

/** Nối lần đầu: chọn nơi chạy CI, hướng dẫn từng bước rồi tới form */
function Connect({ base, canUpdate }: { base: string; canUpdate: boolean }) {
    const t = useT();
    const [provider, setProvider] = useState<CiProvider>('github');
    const ci = useCiText(provider);

    return (
        <section className="card grid gap-5" data-tour="github-connect">
            {canUpdate && (
                <div
                    className="seg justify-self-start"
                    role="group"
                    aria-label={t('automation.source.pick')}
                >
                    {(['github', 'gitlab'] as const).map((p) => (
                        <button
                            key={p}
                            type="button"
                            aria-pressed={provider === p}
                            data-test={`ci-${p}`}
                            onClick={() => setProvider(p)}
                        >
                            <ProviderLogo provider={p} />
                            {t(`automation.source.${p}`)}
                        </button>
                    ))}
                </div>
            )}
            <header className="grid gap-2">
                <h2 className="text-xl">{ci('title')}</h2>
                <p className="muted">
                    <CodeText text={ci('lead')} />
                </p>
            </header>
            {canUpdate ? (
                <>
                    <ol className="chat-steps">
                        {(['artifact', 'report', 'token'] as const).map(
                            (step) => (
                                <li key={step}>
                                    <span>
                                        <CodeText text={ci(`step.${step}`)} />{' '}
                                        {step === 'token' && (
                                            <ExternalLink
                                                href={CI_TOKEN_LINK[provider]}
                                            >
                                                {t(`link.${provider}_token`)}
                                            </ExternalLink>
                                        )}
                                    </span>
                                </li>
                            ),
                        )}
                    </ol>
                    <SourceForm
                        key={provider}
                        base={base}
                        source={null}
                        provider={provider}
                    />
                </>
            ) : (
                <p className="callout callout-blue">
                    <CircleAlert className="i" aria-hidden="true" />
                    <span>{t('automation.github.ask_manager')}</span>
                </p>
            )}
        </section>
    );
}

/** Repo đang nối: trạng thái, lần hỏi gần nhất, tạm dừng, lấy ngay */
function Connection({
    base,
    source,
    can,
}: {
    base: string;
    source: Source;
    can: ProjectAbilities;
}) {
    const t = useT();
    const ci = useCiText(source.provider);
    const locale = useLocale();
    const [editing, setEditing] = useState(false);
    const [busy, setBusy] = useState(false);
    const send = (method: 'post' | 'patch', url: string, data = {}) =>
        router[method](url, data, {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
        });

    return (
        <section className="card grid gap-5" data-tour="github-status">
            <div className="flex flex-wrap items-start justify-between gap-4">
                <div className="grid gap-2">
                    <h2 className="flex items-center gap-2 text-xl [overflow-wrap:anywhere]">
                        <ProviderLogo provider={source.provider} />
                        <ExternalLink href={source.url} test="github-repo">
                            {source.repo}
                        </ExternalLink>
                    </h2>
                    <p className="flex flex-wrap gap-x-5 gap-y-1 text-[var(--muted)]">
                        <span className="inline-flex items-center gap-2">
                            <GitBranch
                                className="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            {source.branch ??
                                t('automation.github.all_branches')}
                        </span>
                        <span>{source.workflow ?? ci('all_workflows')}</span>
                        <span>
                            {source.checked_at
                                ? ci('checked', {
                                      time: formatDateTime(
                                          source.checked_at,
                                          locale,
                                      ),
                                  })
                                : ci('never')}
                        </span>
                    </p>
                </div>
                <Switch
                    checked={source.is_active}
                    disabled={!can.update || busy}
                    label={t('automation.github.active')}
                    data-test="github-active"
                    onChange={(is_active) =>
                        send('patch', `${base}/github`, { is_active })
                    }
                />
            </div>
            {source.error && (
                <p
                    className="callout callout-red"
                    role="alert"
                    data-test="github-error"
                >
                    <TriangleAlert className="i" aria-hidden="true" />
                    <span>
                        <CodeText text={ci(`error.${source.error}`)} />
                    </span>
                </p>
            )}
            {(can.update || can.manageRuns) && (
                <div className="form-actions">
                    {can.update && (
                        <Button
                            variant="neutral"
                            onClick={() => setEditing(true)}
                            data-test="github-settings"
                        >
                            <Settings2 />
                            {t('automation.github.settings')}
                        </Button>
                    )}
                    {can.manageRuns && (
                        <Button
                            disabled={busy}
                            onClick={() => send('post', `${base}/github/fetch`)}
                            data-test="github-fetch"
                        >
                            {busy ? <Spinner /> : <RefreshCw />}
                            {t('automation.github.fetch_now')}
                        </Button>
                    )}
                </div>
            )}
            {editing && (
                <SettingsDialog
                    base={base}
                    source={source}
                    onClose={() => setEditing(false)}
                />
            )}
        </section>
    );
}

/** Các lượt chạy đã xét: lấy vào lần chạy nào, hoặc vì sao bỏ qua */
function Fetches({
    base,
    code,
    provider,
    fetches,
}: {
    base: string;
    code: string;
    provider: CiProvider;
    fetches: Paginated<Fetch>;
}) {
    const t = useT();
    const locale = useLocale();
    const ci = useCiText(provider);
    const columns = useColumns<Fetch>('automation-github', [
        {
            id: 'run',
            sort: true,
            label: t('automation.github.run'),
            cell: (f) => (
                <span className="grid gap-1 [overflow-wrap:anywhere]">
                    <span>
                        <ExternalLink href={f.url}>{f.title}</ExternalLink>
                    </span>
                    <span className="flex flex-wrap gap-x-4 gap-y-1 text-[var(--muted)]">
                        {f.branch && (
                            <span className="inline-flex items-center gap-2">
                                <GitBranch
                                    className="size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                {f.branch}
                            </span>
                        )}
                        {f.attempt > 1 && (
                            <span>
                                {t('automation.github.attempt', {
                                    count: f.attempt,
                                })}
                            </span>
                        )}
                    </span>
                </span>
            ),
        },
        {
            id: 'result',
            sort: true,
            label: t('automation.github.result'),
            cell: (f) => {
                const [tone, Icon] = STATUS[f.status];

                return (
                    <span className="grid justify-items-start gap-1">
                        <span className={`pill pill-no-dot ${tone}`}>
                            <Icon className="i" aria-hidden="true" />
                            {t(`automation.github.status.${f.status}`)}
                        </span>
                        {f.status === 'imported' && (
                            <span>
                                {t(
                                    f.dropped > 0
                                        ? 'automation.github.counts_other'
                                        : 'automation.github.counts',
                                    {
                                        kept: formatNumber(f.kept, locale),
                                        dropped: formatNumber(
                                            f.dropped,
                                            locale,
                                        ),
                                    },
                                )}
                            </span>
                        )}
                        {f.reason && (
                            <span>
                                <CodeText
                                    text={ci(`reason.${f.reason}`, { code })}
                                />
                            </span>
                        )}
                        {f.message && (
                            <span className="[overflow-wrap:anywhere] text-[var(--muted)]">
                                {f.message}
                            </span>
                        )}
                    </span>
                );
            },
        },
        {
            id: 'into',
            label: t('automation.github.into'),
            cell: (f) =>
                f.run ? (
                    <Link className="code-chip" href={`${base}/${f.run}`}>
                        {f.run}
                    </Link>
                ) : (
                    '—'
                ),
        },
        {
            id: 'date',
            sort: true,
            sortFirst: 'desc',
            label: t('runs.date'),
            className: 'whitespace-nowrap',
            cell: (f) => formatDateTime(f.ran_at, locale),
        },
    ]);

    return (
        <section className="card grid gap-4" data-tour="github-history">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2 className="text-xl">{t('automation.github.history')}</h2>
                <ColumnMenu columns={columns} />
            </div>
            {fetches.data.length === 0 ? (
                <div className="empty">
                    {t('automation.github.history_empty')}
                </div>
            ) : (
                <DataTable
                    columns={columns}
                    rows={fetches.data}
                    minWidth={900}
                />
            )}
            <Pager page={fetches} />
        </section>
    );
}

function SourceForm({
    base,
    source,
    provider,
    onDone,
    onCancel,
}: {
    base: string;
    source: Source | null;
    provider: CiProvider;
    onDone?: () => void;
    onCancel?: () => void;
}) {
    const t = useT();
    const ci = useCiText(provider);
    const form = useForm({
        provider,
        base_url: source?.base_url ?? '',
        repo: source?.repo ?? '',
        token: '',
        branch: source?.branch ?? '',
        workflow: source?.workflow ?? '',
        artifact: source?.artifact ?? '',
        with_report: source?.with_report ?? true,
    });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put(`${base}/github`, {
            preserveScroll: true,
            onSuccess: () => {
                form.reset('token');
                onDone?.();
            },
        });
    };
    const text = (
        name: 'base_url' | 'repo' | 'branch' | 'workflow' | 'artifact',
        placeholder: string,
        className = '',
    ) => (
        <div className={`field ${className}`}>
            <Label htmlFor={`github-${name}`}>{ci(name)}</Label>
            <Input
                id={`github-${name}`}
                required={name === 'repo'}
                value={form.data[name]}
                onChange={(e) => form.setData(name, e.target.value)}
                placeholder={placeholder}
                aria-invalid={form.errors[name] ? true : undefined}
                autoComplete="off"
            />
            <p className="help">
                <CodeText text={ci(`${name}_help`)} />
            </p>
            <InputError message={form.errors[name]} />
        </div>
    );

    return (
        <form
            noValidate
            onSubmit={submit}
            className="grid gap-5"
            data-test="github-form"
        >
            <div className="grid gap-5 md:grid-cols-2">
                {provider === 'gitlab' &&
                    text('base_url', 'https://gitlab.com', 'md:col-span-2')}
                {text(
                    'repo',
                    provider === 'gitlab' ? 'group/project' : 'owner/repo',
                    'md:col-span-2',
                )}
                <div className="field md:col-span-2">
                    <div className="guide-head">
                        <Label htmlFor="github-token">{ci('token')}</Label>
                        <SetupGuide
                            name={`${provider}_token`}
                            href={CI_TOKEN_LINK[provider]}
                            need={`${provider}_ci`}
                        />
                    </div>
                    <PasswordInput
                        id="github-token"
                        required={!source}
                        value={form.data.token}
                        onChange={(e) => form.setData('token', e.target.value)}
                        placeholder={
                            provider === 'gitlab' ? 'glpat-…' : 'github_pat_…'
                        }
                        aria-invalid={form.errors.token ? true : undefined}
                        autoComplete="new-password"
                    />
                    <p className="help">
                        <CodeText
                            text={
                                source
                                    ? t('automation.github.token_keep', {
                                          hint: source.token_hint,
                                      })
                                    : ci('token_help')
                            }
                        />
                        {source && (
                            <>
                                {'. '}
                                <ExternalLink href={CI_TOKEN_LINK[provider]}>
                                    {t(`link.${provider}_token`)}
                                </ExternalLink>
                            </>
                        )}
                    </p>
                    <InputError message={form.errors.token} />
                </div>
                {text('branch', 'main')}
                {provider === 'github' && text('workflow', 'playwright.yml')}
                {text(
                    'artifact',
                    provider === 'gitlab' ? 'e2e' : 'allure-results',
                )}
                <div className="field">
                    <Switch
                        checked={form.data.with_report}
                        label={t('automation.github.with_report')}
                        onChange={(on) => form.setData('with_report', on)}
                        className="justify-self-start"
                    />
                    <p className="help">
                        {t('automation.github.with_report_help')}
                    </p>
                </div>
            </div>
            <div className="form-actions">
                {onCancel && (
                    <Button type="button" variant="neutral" onClick={onCancel}>
                        {t('common.cancel')}
                    </Button>
                )}
                <Button
                    type="submit"
                    disabled={form.processing}
                    data-test="github-save"
                >
                    {form.processing ? (
                        <Spinner />
                    ) : (
                        !source && <CloudDownload />
                    )}
                    {t(source ? 'common.save' : 'automation.github.connect')}
                </Button>
            </div>
        </form>
    );
}

function SettingsDialog({
    base,
    source,
    onClose,
}: {
    base: string;
    source: Source;
    onClose: () => void;
}) {
    const t = useT();
    const ci = useCiText(source.provider);
    const locale = useLocale();
    const [removing, setRemoving] = useState(false);

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="sm:max-w-3xl">
                <DialogTitle>{t('automation.github.settings')}</DialogTitle>
                <DialogDescription>
                    {source.editor
                        ? t('automation.github.settings_by', {
                              name: source.editor,
                              time: formatDateTime(source.updated_at, locale),
                          })
                        : ci('title')}
                </DialogDescription>
                <SourceForm
                    base={base}
                    source={source}
                    provider={source.provider}
                    onDone={onClose}
                    onCancel={onClose}
                />
                <DialogFooter className="!justify-start border-t border-[var(--border)] pt-4">
                    <Button
                        variant="ghost-danger"
                        onClick={() => setRemoving(true)}
                        data-test="github-disconnect"
                    >
                        <Unlink />
                        {t('automation.github.disconnect')}
                    </Button>
                </DialogFooter>
                {removing && (
                    <ConfirmDialog
                        title={t('automation.github.disconnect')}
                        description={t('automation.github.disconnect_text', {
                            repo: source.repo,
                        })}
                        confirm={t('automation.github.disconnect')}
                        onConfirm={() =>
                            router.delete(`${base}/github`, {
                                preserveScroll: true,
                                onFinish: () => {
                                    setRemoving(false);
                                    onClose();
                                },
                            })
                        }
                        onClose={() => setRemoving(false)}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}

AutomationGitHub.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
