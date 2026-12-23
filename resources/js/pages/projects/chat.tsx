import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    Ban,
    Bot,
    CircleAlert,
    CircleCheck,
    CircleX,
    Clock,
    ExternalLink,
    GitBranch,
    GitPullRequestArrow,
    LoaderCircle,
    MessageSquarePlus,
    RefreshCw,
    Send,
    Settings2,
    TriangleAlert,
    Unlink,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent, KeyboardEvent } from 'react';
import CodeText from '@/components/code-text';
import ExternalTextLink from '@/components/external-link';
import ConfirmDialog from '@/components/confirm-dialog';
import GuideLink from '@/components/guide-link';
import InputError from '@/components/input-error';
import Markdown from '@/components/markdown';
import PasswordInput from '@/components/password-input';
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
import { Textarea } from '@/components/ui/textarea';
import ProjectLayout from '@/layouts/project-layout';
import { formatDateTime } from '@/lib/audit';
import { useLocale, useT } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';

type Status = 'queued' | 'working' | 'done' | 'failed' | 'no_reply' | 'closed';

type Setting = {
    repo: string;
    branch: string | null;
    login: string | null;
    token_hint: string;
    updated_at: string | null;
    editor: string | null;
};

type ChatItem = {
    id: number;
    title: string;
    issue_number: number;
    status: Status;
    user: string | null;
    last_message_at: string | null;
};

type Message = {
    id: number;
    author: string;
    login: string;
    avatar: string | null;
    is_bot: boolean;
    mine: boolean;
    from_web: boolean;
    body: string;
    posted_at: string;
    edited_at: string | null;
};

type Thread = {
    id: number;
    title: string;
    issue_number: number;
    issue_url: string;
    repo: string;
    state: 'open' | 'closed';
    status: Status;
    pr_url: string | null;
    branch_url: string | null;
    user: string | null;
    created_at: string | null;
    synced_at: string | null;
    messages: Message[];
    error: string | null;
};

type Props = {
    project: ProjectSummary;
    can: ProjectAbilities & { configureChat: boolean };
    setting: Setting | null;
    chats: ChatItem[];
    chat: Thread | null;
    workflow: string;
};

const STATUS: Record<Status, [pill: string, icon: LucideIcon]> = {
    queued: ['pill-amber', Clock],
    working: ['pill-blue', LoaderCircle],
    done: ['pill-green', CircleCheck],
    failed: ['pill-red', CircleX],
    no_reply: ['pill-amber', TriangleAlert],
    closed: ['', Ban],
};

/** Agent đang làm thì hỏi dày, đã gửi mà chưa ai nhận thì thưa hơn; xong rồi thì thôi */
const POLL: Partial<Record<Status, number>> = {
    queued: 5000,
    working: 5000,
    no_reply: 20000,
};

/** Gợi ý lệnh cho hội thoại mới (khoá dịch) */
const SUGGESTIONS = [
    'ai_chat.suggest.write_cases',
    'ai_chat.suggest.review_requirements',
    'ai_chat.suggest.change_request',
    'ai_chat.suggest.bug_report',
];

function StatusPill({ status }: { status: Status }) {
    const t = useT();
    const [pill, Icon] = STATUS[status];

    return (
        <span className={`pill pill-no-dot ${pill}`}>
            <Icon
                className={cn(
                    'size-4 shrink-0',
                    status === 'working' && 'motion-safe:animate-spin',
                )}
                aria-hidden="true"
            />
            {t(`ai_chat.status.${status}`)}
        </span>
    );
}

/** Hỏi server định kỳ khi agent chưa xong; server đọc GitHub rồi trả bản sao mới */
function useThread(base: string, initial: Thread | null) {
    const [thread, setThread] = useState(initial);
    const [busy, setBusy] = useState(false);
    const [turn, setTurn] = useState(0);

    // đổi hội thoại hoặc vừa gửi tin: lấy bản server vừa render
    useEffect(() => setThread(initial), [initial]);

    const wait = thread ? POLL[thread.status] : undefined;
    const id = thread?.id;

    useEffect(() => {
        if (id === undefined || (wait === undefined && turn === 0)) {
            return;
        }

        const abort = new AbortController();
        const timer = setTimeout(
            async () => {
                setBusy(true);

                try {
                    // tab đang hiện thì thông báo của hội thoại thành đã đọc
                    const seen =
                        document.visibilityState === 'visible' ? '?seen=1' : '';
                    const res = await fetch(`${base}/${id}/feed${seen}`, {
                        headers: { Accept: 'application/json' },
                        signal: abort.signal,
                    });

                    if (res.ok) {
                        setThread((await res.json()) as Thread);
                    }
                } catch {
                    // mất mạng giây lát: lần hỏi sau thử lại
                } finally {
                    setBusy(false);
                }
            },
            turn > 0 ? 0 : (wait ?? 0),
        );

        return () => {
            abort.abort();
            clearTimeout(timer);
        };
    }, [base, id, wait, turn, thread?.synced_at]);

    return {
        thread,
        busy,
        refresh: () => setTurn((n) => n + 1),
    };
}

export default function Chat({
    project,
    can,
    setting,
    chats,
    chat,
    workflow,
}: Props) {
    const t = useT();
    const base = `/projects/${project.code}/chat`;
    const [configuring, setConfiguring] = useState(false);
    const { thread, busy, refresh } = useThread(base, chat);

    const action =
        setting && can.chatAi && chat ? (
            <Button asChild>
                <Link href={base} data-test="chat-new">
                    <MessageSquarePlus />
                    {t('ai_chat.new')}
                </Link>
            </Button>
        ) : undefined;

    return (
        <>
            <Head
                title={
                    thread
                        ? `#${thread.issue_number} ${thread.title}`
                        : t('projects.tab.chat')
                }
            />
            <ProjectLayout project={project} can={can} action={action}>
                {setting === null ? (
                    <Connect
                        base={base}
                        canConfigure={can.configureChat}
                        workflow={workflow}
                    />
                ) : (
                    <>
                        <Connection
                            setting={setting}
                            canConfigure={can.configureChat}
                            onEdit={() => setConfiguring(true)}
                        />
                        <div className="chat" data-tour="chat-layout">
                            <ChatList
                                base={base}
                                chats={chats}
                                current={thread?.id ?? null}
                                live={thread}
                            />
                            {thread ? (
                                <ThreadView
                                    base={base}
                                    thread={thread}
                                    busy={busy}
                                    canSend={can.chatAi}
                                    workflow={workflow}
                                    onRefresh={refresh}
                                />
                            ) : (
                                <NewChat base={base} canSend={can.chatAi} />
                            )}
                        </div>
                    </>
                )}
                {configuring && setting && (
                    <SettingsDialog
                        base={base}
                        setting={setting}
                        onClose={() => setConfiguring(false)}
                    />
                )}
            </ProjectLayout>
        </>
    );
}

/** Chưa nối repo: ba bước, và form cho người quản lý dự án */
function Connect({
    base,
    canConfigure,
    workflow,
}: {
    base: string;
    canConfigure: boolean;
    workflow: string;
}) {
    const t = useT();

    return (
        <section className="card grid gap-5" data-tour="chat-connect">
            <div className="grid gap-2">
                <h2 className="text-xl font-semibold">
                    {t('ai_chat.connect_title')}
                </h2>
                <p className="text-[var(--muted)]">
                    <CodeText text={t('ai_chat.connect_lead')} />
                </p>
            </div>
            <ol className="chat-steps">
                {['repo', 'workflow', 'secrets', 'token'].map((step) => (
                    <li key={step}>
                        <CodeText
                            text={t(`ai_chat.step.${step}`, { workflow })}
                        />
                        {step === 'token' && (
                            <>
                                {' '}
                                <ExternalTextLink
                                    href="https://github.com/settings/personal-access-tokens/new"
                                    test="link-github-token"
                                >
                                    {t('link.github_token')}
                                </ExternalTextLink>
                            </>
                        )}
                    </li>
                ))}
            </ol>
            <GuideLink guide="chat" />
            {canConfigure ? (
                <SettingsForm base={base} setting={null} />
            ) : (
                <p className="callout callout-blue">
                    <CircleAlert className="i" aria-hidden="true" />
                    <span>{t('ai_chat.ask_manager')}</span>
                </p>
            )}
        </section>
    );
}

/** Dải thông tin repo đang nối */
function Connection({
    setting,
    canConfigure,
    onEdit,
}: {
    setting: Setting;
    canConfigure: boolean;
    onEdit: () => void;
}) {
    const t = useT();

    return (
        <div className="chat-repo" data-test="chat-repo">
            <GitBranch className="size-5 shrink-0" aria-hidden="true" />
            <span className="min-w-0 break-words">
                <CodeText
                    text={t('ai_chat.connected_to', {
                        repo: setting.repo,
                        login: setting.login ?? '—',
                    })}
                />
            </span>
            {canConfigure && (
                <Button
                    variant="neutral"
                    size="sm"
                    className="ml-auto"
                    onClick={onEdit}
                    data-test="chat-settings"
                >
                    <Settings2 />
                    {t('ai_chat.settings')}
                </Button>
            )}
        </div>
    );
}

function ChatList({
    base,
    chats,
    current,
    live,
}: {
    base: string;
    chats: ChatItem[];
    current: number | null;
    live: Thread | null;
}) {
    const t = useT();
    const locale = useLocale();

    return (
        <nav className="chat-list" aria-label={t('ai_chat.list')}>
            {chats.length === 0 ? (
                <p className="chat-list__empty">{t('ai_chat.list_empty')}</p>
            ) : (
                <ul>
                    {chats.map((c) => {
                        // hội thoại đang mở: trạng thái theo bản vừa hỏi, không chờ tải lại trang
                        const status =
                            live && live.id === c.id ? live.status : c.status;

                        return (
                            <li key={c.id}>
                                <Link
                                    href={`${base}/${c.id}`}
                                    className="chat-list__item"
                                    aria-current={
                                        c.id === current ? 'page' : undefined
                                    }
                                    preserveScroll
                                >
                                    <span className="chat-list__title">
                                        {c.title}
                                    </span>
                                    <span className="chat-list__meta">
                                        <StatusPill status={status} />
                                        <span>#{c.issue_number}</span>
                                        {c.user && <span>{c.user}</span>}
                                        <time
                                            dateTime={c.last_message_at ?? ''}
                                        >
                                            {formatDateTime(
                                                c.last_message_at,
                                                locale,
                                            )}
                                        </time>
                                    </span>
                                </Link>
                            </li>
                        );
                    })}
                </ul>
            )}
        </nav>
    );
}

/** Ô soạn lệnh: Ctrl / ⌘ + Enter để gửi */
function Composer({
    url,
    placeholder,
    hint,
    fill,
    autoFocus = false,
    test,
}: {
    url: string;
    placeholder: string;
    hint: string;
    /** Gợi ý vừa bấm; n đổi mỗi lần bấm để bấm lại cùng gợi ý vẫn điền lại */
    fill?: { text: string; n: number };
    autoFocus?: boolean;
    test: string;
}) {
    const t = useT();
    const form = useForm({ body: '' });

    // bấm gợi ý: điền vào ô, rồi (sau khi ô đã nhận chữ mới) đặt con trỏ vào chỗ "…" đầu tiên để gõ tiếp
    const caret = useRef(false);

    useEffect(() => {
        if (fill) {
            caret.current = true;
            form.setData('body', fill.text);
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [fill?.n]);

    useEffect(() => {
        if (!caret.current) {
            return;
        }

        caret.current = false;
        // Textarea giữ ref riêng để tự giãn, nên tìm theo id
        const el = document.getElementById(test) as HTMLTextAreaElement | null;
        const at = form.data.body.indexOf('…');

        if (el) {
            el.focus();
            el.setSelectionRange(
                at < 0 ? el.value.length : at,
                at < 0 ? el.value.length : at + 1,
            );
        }
    }, [form.data.body, test]);

    const submit = (e?: FormEvent) => {
        e?.preventDefault();

        if (form.data.body.trim() === '' || form.processing) {
            return;
        }

        form.post(url, {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    };

    const keys = (e: KeyboardEvent<HTMLTextAreaElement>) => {
        if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) {
            submit();
        }
    };

    return (
        <form noValidate onSubmit={submit} className="chat-composer">
            <Label htmlFor={test} className="sr-only">
                {placeholder}
            </Label>
            <Textarea
                id={test}
                autosize
                rows={3}
                value={form.data.body}
                onChange={(e) => form.setData('body', e.target.value)}
                onKeyDown={keys}
                placeholder={placeholder}
                autoFocus={autoFocus}
                aria-invalid={form.errors.body ? true : undefined}
                data-test={test}
            />
            <InputError message={form.errors.body} />
            <div className="chat-composer__foot">
                <span className="help">
                    <CodeText text={hint} />
                </span>
                <Button
                    type="submit"
                    disabled={form.processing || form.data.body.trim() === ''}
                    data-test={`${test}-send`}
                >
                    {form.processing ? <Spinner /> : <Send />}
                    {t('ai_chat.send')}
                </Button>
            </div>
        </form>
    );
}

function NewChat({ base, canSend }: { base: string; canSend: boolean }) {
    const t = useT();
    const [pick, setPick] = useState<{ text: string; n: number }>();

    if (!canSend) {
        return (
            <section className="chat-main chat-main--empty">
                <p className="callout callout-blue">
                    <CircleAlert className="i" aria-hidden="true" />
                    <span>{t('ai_chat.no_permission')}</span>
                </p>
            </section>
        );
    }

    return (
        <section className="chat-main chat-main--new" data-tour="chat-composer">
            <div className="grid gap-2">
                <h2 className="text-xl font-semibold">
                    {t('ai_chat.new_title')}
                </h2>
                <p className="text-[var(--muted)]">
                    <CodeText text={t('ai_chat.new_lead')} />
                </p>
            </div>
            <div className="chat-suggest" aria-label={t('ai_chat.suggestions')}>
                {SUGGESTIONS.map((key) => (
                    <button
                        key={key}
                        type="button"
                        className="chip"
                        onClick={() =>
                            setPick((now) => ({
                                text: t(`${key}.prompt`),
                                n: (now?.n ?? 0) + 1,
                            }))
                        }
                    >
                        {t(`${key}.label`)}
                    </button>
                ))}
            </div>
            <Composer
                url={base}
                fill={pick}
                placeholder={t('ai_chat.new_placeholder')}
                hint={t('ai_chat.new_hint')}
                autoFocus
                test="chat-new-body"
            />
        </section>
    );
}

function ThreadView({
    base,
    thread,
    busy,
    canSend,
    workflow,
    onRefresh,
}: {
    base: string;
    thread: Thread;
    busy: boolean;
    canSend: boolean;
    workflow: string;
    onRefresh: () => void;
}) {
    const t = useT();
    const locale = useLocale();
    const [closing, setClosing] = useState(false);
    const end = useRef<HTMLDivElement>(null);
    const count = thread.messages.length;

    // tin mới tới: cuộn khung tin xuống cuối
    useEffect(() => {
        end.current?.scrollIntoView({ block: 'nearest' });
    }, [count]);

    const callout = {
        queued: ['callout-blue', Clock, 'ai_chat.hint.queued'],
        working: ['callout-blue', LoaderCircle, 'ai_chat.hint.working'],
        no_reply: ['callout-amber', TriangleAlert, 'ai_chat.hint.no_reply'],
        failed: ['callout-red', CircleX, 'ai_chat.hint.failed'],
        done: ['callout-green', CircleCheck, 'ai_chat.hint.done'],
        closed: null,
    }[thread.status] as [string, LucideIcon, string] | null;
    const CalloutIcon = callout?.[1];

    return (
        <section className="chat-main" aria-labelledby="chat-title">
            <header className="chat-head">
                <div className="chat-head__title">
                    <h2 id="chat-title" className="text-xl font-semibold">
                        {thread.title}
                    </h2>
                    <span aria-live="polite">
                        <StatusPill status={thread.status} />
                    </span>
                </div>
                <div className="chat-head__actions">
                    <Button variant="outline" size="sm" asChild>
                        <a
                            href={thread.issue_url}
                            target="_blank"
                            rel="noreferrer"
                            data-test="chat-issue"
                        >
                            <ExternalLink />
                            {t('ai_chat.open_issue', {
                                number: thread.issue_number,
                            })}
                        </a>
                    </Button>
                    {thread.branch_url && (
                        <Button variant="outline" size="sm" asChild>
                            <a
                                href={thread.branch_url}
                                target="_blank"
                                rel="noreferrer"
                            >
                                <GitBranch />
                                {t('ai_chat.open_branch')}
                            </a>
                        </Button>
                    )}
                    {thread.pr_url && (
                        <Button variant="outline" size="sm" asChild>
                            <a
                                href={thread.pr_url}
                                target="_blank"
                                rel="noreferrer"
                                data-test="chat-pr"
                            >
                                <GitPullRequestArrow />
                                {t(
                                    thread.pr_url.includes('/compare/')
                                        ? 'ai_chat.create_pr'
                                        : 'ai_chat.open_pr',
                                )}
                            </a>
                        </Button>
                    )}
                    <Button
                        variant="neutral"
                        size="sm"
                        onClick={onRefresh}
                        disabled={busy}
                        data-tip={t('ai_chat.refresh')}
                        aria-label={t('ai_chat.refresh')}
                    >
                        {busy ? <Spinner /> : <RefreshCw />}
                    </Button>
                    {canSend && thread.state === 'open' && (
                        <Button
                            variant="neutral"
                            size="sm"
                            onClick={() => setClosing(true)}
                            data-test="chat-close"
                        >
                            <CircleCheck />
                            {t('ai_chat.close')}
                        </Button>
                    )}
                </div>
            </header>

            {thread.error && (
                <p className="callout callout-amber" role="alert">
                    <TriangleAlert className="i" aria-hidden="true" />
                    <span>
                        <CodeText text={t(`ai_chat.error.${thread.error}`)} />
                    </span>
                </p>
            )}

            <ol className="chat-thread" data-test="chat-thread">
                {thread.messages.map((m) => (
                    <li
                        key={m.id}
                        className={cn(
                            'chat-msg',
                            m.is_bot && 'chat-msg--bot',
                            m.mine && 'chat-msg--mine',
                        )}
                    >
                        <div className="chat-msg__head">
                            {m.is_bot ? (
                                <span className="chat-msg__avatar chat-msg__avatar--bot">
                                    <Bot aria-hidden="true" />
                                </span>
                            ) : m.avatar ? (
                                <img
                                    src={m.avatar}
                                    alt=""
                                    className="chat-msg__avatar"
                                />
                            ) : (
                                <span
                                    className="chat-msg__avatar"
                                    aria-hidden="true"
                                >
                                    {m.author.slice(0, 1).toUpperCase()}
                                </span>
                            )}
                            <strong>
                                {m.is_bot ? t('ai_chat.agent') : m.author}
                            </strong>
                            {!m.from_web && !m.is_bot && (
                                <span className="pill pill-no-dot">
                                    {t('ai_chat.on_github')}
                                </span>
                            )}
                            <time
                                className="text-[var(--muted)]"
                                dateTime={m.posted_at}
                            >
                                {formatDateTime(m.posted_at, locale)}
                            </time>
                            {m.edited_at && m.is_bot && (
                                <span className="text-[var(--muted)]">
                                    {t('ai_chat.updated_at', {
                                        time: formatDateTime(
                                            m.edited_at,
                                            locale,
                                        ),
                                    })}
                                </span>
                            )}
                        </div>
                        <Markdown
                            text={m.body}
                            rich
                            className="chat-msg__body"
                        />
                    </li>
                ))}
            </ol>
            <div ref={end} />

            {callout && CalloutIcon && (
                <p className={`callout ${callout[0]}`}>
                    <CalloutIcon
                        className={cn(
                            'i',
                            thread.status === 'working' &&
                                'motion-safe:animate-spin',
                        )}
                        aria-hidden="true"
                    />
                    <span>
                        <CodeText text={t(callout[2], { workflow })} />
                    </span>
                </p>
            )}

            {canSend && thread.state === 'open' && (
                <Composer
                    url={`${base}/${thread.id}/messages`}
                    placeholder={t('ai_chat.reply_placeholder')}
                    hint={t('ai_chat.reply_hint', {
                        number: thread.issue_number,
                    })}
                    test="chat-reply"
                />
            )}

            {closing && (
                <ConfirmDialog
                    title={t('ai_chat.close_title')}
                    description={t('ai_chat.close_text', {
                        number: thread.issue_number,
                    })}
                    confirm={t('ai_chat.close')}
                    variant="success"
                    onConfirm={() =>
                        router.post(
                            `${base}/${thread.id}/close`,
                            {},
                            {
                                preserveScroll: true,
                                onFinish: () => setClosing(false),
                            },
                        )
                    }
                    onClose={() => setClosing(false)}
                />
            )}
        </section>
    );
}

function SettingsForm({
    base,
    setting,
    onDone,
    onCancel,
}: {
    base: string;
    setting: Setting | null;
    onDone?: () => void;
    onCancel?: () => void;
}) {
    const t = useT();
    const form = useForm({
        repo: setting?.repo ?? '',
        branch: setting?.branch ?? '',
        token: '',
    });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put(`${base}/settings`, {
            preserveScroll: true,
            onSuccess: () => {
                form.reset('token');
                onDone?.();
            },
        });
    };

    return (
        <form
            noValidate
            onSubmit={submit}
            className="grid gap-5"
            data-test="chat-settings-form"
        >
            <div className="grid gap-5 md:grid-cols-2">
                <div className="field">
                    <Label htmlFor="chat-repo">{t('ai_chat.repo')}</Label>
                    <Input
                        id="chat-repo"
                        value={form.data.repo}
                        onChange={(e) => form.setData('repo', e.target.value)}
                        placeholder="owner/repo"
                        aria-invalid={form.errors.repo ? true : undefined}
                        autoComplete="off"
                    />
                    <p className="help">{t('ai_chat.repo_help')}</p>
                    <InputError message={form.errors.repo} />
                </div>
                <div className="field">
                    <Label htmlFor="chat-branch">{t('ai_chat.branch')}</Label>
                    <Input
                        id="chat-branch"
                        value={form.data.branch}
                        onChange={(e) => form.setData('branch', e.target.value)}
                        placeholder="main"
                        aria-invalid={form.errors.branch ? true : undefined}
                        autoComplete="off"
                    />
                    <p className="help">{t('ai_chat.branch_help')}</p>
                    <InputError message={form.errors.branch} />
                </div>
            </div>
            <div className="field">
                <Label htmlFor="chat-token">{t('ai_chat.token')}</Label>
                <PasswordInput
                    id="chat-token"
                    value={form.data.token}
                    onChange={(e) => form.setData('token', e.target.value)}
                    placeholder={
                        setting
                            ? t('ai_chat.token_keep', {
                                  hint: setting.token_hint,
                              })
                            : 'github_pat_…'
                    }
                    aria-invalid={form.errors.token ? true : undefined}
                    autoComplete="new-password"
                />
                <p className="help">
                    <CodeText text={t('ai_chat.token_help')} />
                </p>
                <InputError message={form.errors.token} />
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
                    data-test="chat-connect"
                >
                    {form.processing && <Spinner />}
                    {t(setting ? 'common.save' : 'ai_chat.connect')}
                </Button>
            </div>
        </form>
    );
}

function SettingsDialog({
    base,
    setting,
    onClose,
}: {
    base: string;
    setting: Setting;
    onClose: () => void;
}) {
    const t = useT();
    const locale = useLocale();
    const [removing, setRemoving] = useState(false);

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="sm:max-w-2xl">
                <DialogTitle>{t('ai_chat.settings')}</DialogTitle>
                <DialogDescription>
                    {setting.editor
                        ? t('ai_chat.settings_by', {
                              name: setting.editor,
                              time: formatDateTime(setting.updated_at, locale),
                          })
                        : t('ai_chat.connect_title')}
                </DialogDescription>
                <SettingsForm
                    base={base}
                    setting={setting}
                    onDone={onClose}
                    onCancel={onClose}
                />
                <DialogFooter className="!justify-start border-t border-[var(--border)] pt-4">
                    <Button
                        variant="ghost-danger"
                        onClick={() => setRemoving(true)}
                        data-test="chat-disconnect"
                    >
                        <Unlink />
                        {t('ai_chat.disconnect')}
                    </Button>
                </DialogFooter>
                {removing && (
                    <ConfirmDialog
                        title={t('ai_chat.disconnect')}
                        description={t('ai_chat.disconnect_text', {
                            repo: setting.repo,
                        })}
                        confirm={t('ai_chat.disconnect')}
                        onConfirm={() =>
                            router.delete(`${base}/settings`, {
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
