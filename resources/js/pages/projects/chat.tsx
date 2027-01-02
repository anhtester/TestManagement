import { Head, Link, router, useForm } from '@inertiajs/react';
import { toast } from 'sonner';
import {
    Ban,
    Bot,
    CircleAlert,
    CircleCheck,
    CircleX,
    Clock,
    CloudDownload,
    ExternalLink,
    GitBranch,
    GitPullRequestArrow,
    LoaderCircle,
    MessageSquarePlus,
    Plus,
    RefreshCw,
    Send,
    Settings2,
    TestTubeDiagonal,
    TriangleAlert,
    Unlink,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent, KeyboardEvent } from 'react';
import CodeText from '@/components/code-text';
import ExternalTextLink from '@/components/external-link';
import ConfirmDialog from '@/components/confirm-dialog';
import { FoldHead, useFold } from '@/components/fold';
import type { Fold } from '@/components/fold';
import GuideLink from '@/components/guide-link';
import InputError from '@/components/input-error';
import Markdown from '@/components/markdown';
import PasswordInput from '@/components/password-input';
import SetupGuide from '@/components/setup-guide';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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
import { githubTokenLink } from '@/lib/ci';
import { useLocale, useT } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';

type Status =
    | 'queued'
    | 'working'
    | 'done'
    | 'failed'
    | 'tests_failed'
    | 'no_reply'
    | 'closed';

type Kind = 'skills' | 'code';

type Setting = {
    id: number;
    kind: Kind;
    repo: string;
    branch: string | null;
    login: string | null;
    token_hint: string;
    updated_at: string | null;
    editor: string | null;
    /** tự đưa bản sửa trên web về repo; null = đang tắt */
    web: {
        pending: number;
        sent_at: string | null;
        checked_at: string | null;
        error: string | null;
    } | null;
};

type ChatItem = {
    id: number;
    title: string;
    issue_number: number;
    repo: string;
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
    kind: Kind;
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
    settings: Setting[];
    chats: ChatItem[];
    chat: Thread | null;
    workflow: string;
};

const STATUS: Record<Status, [pill: string, icon: LucideIcon]> = {
    queued: ['pill-amber', Clock],
    working: ['pill-blue', LoaderCircle],
    done: ['pill-green', CircleCheck],
    failed: ['pill-red', CircleX],
    tests_failed: ['pill-red', TestTubeDiagonal],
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
const SUGGESTIONS: Record<Kind, string[]> = {
    skills: [
        'ai_chat.suggest.write_cases',
        'ai_chat.suggest.review_requirements',
        'ai_chat.suggest.change_request',
        'ai_chat.suggest.bug_report',
    ],
    code: [
        'ai_chat.suggest.fix_bug',
        'ai_chat.suggest.write_script',
        'ai_chat.suggest.fix_test',
    ],
};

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
        let timer: ReturnType<typeof setTimeout>;

        const ask = async () => {
            let next = wait;
            setBusy(true);

            try {
                // tab đang hiện thì thông báo của hội thoại thành đã đọc
                const seen =
                    document.visibilityState === 'visible' ? '?seen=1' : '';
                const res = await fetch(`${base}/${id}/feed${seen}`, {
                    headers: { Accept: 'application/json' },
                    signal: abort.signal,
                });

                if (!res.ok) {
                    throw new Error(res.statusText);
                }

                const fresh = (await res.json()) as Thread;
                setThread(fresh);
                next = POLL[fresh.status];
            } catch {
                if (abort.signal.aborted) {
                    return;
                }

                // mất mạng giây lát: hỏi lại, thưa hơn
                next = next === undefined ? undefined : next * 3;
            } finally {
                setBusy(false);
            }

            // tự hẹn lần sau, kể cả khi lần này không có gì mới; agent xong thì thôi
            if (next !== undefined) {
                timer = setTimeout(() => void ask(), next);
            }
        };

        timer = setTimeout(() => void ask(), turn > 0 ? 0 : (wait ?? 0));

        return () => {
            abort.abort();
            clearTimeout(timer);
        };
    }, [base, id, wait, turn]);

    return {
        thread,
        busy,
        refresh: () => setTurn((n) => n + 1),
    };
}

export default function Chat({
    project,
    can,
    settings,
    chats,
    chat,
    workflow,
}: Props) {
    const t = useT();
    const base = `/projects/${project.code}/chat`;
    /** repo đang sửa, hoặc loại repo đang thêm */
    const [configuring, setConfiguring] = useState<Setting | Kind | null>(null);
    const fold = useFold('chat-list');
    const { thread, busy, refresh } = useThread(base, chat);

    const action =
        settings.length > 0 && can.chatAi && chat ? (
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
                {settings.length === 0 ? (
                    <Connect
                        base={base}
                        canConfigure={can.configureChat}
                        workflow={workflow}
                    />
                ) : (
                    <>
                        <Connections
                            base={base}
                            settings={settings}
                            canConfigure={can.configureChat}
                            onEdit={setConfiguring}
                        />
                        <div
                            className={cn('chat', fold.folded && 'is-folded')}
                            data-tour="chat-layout"
                        >
                            <ChatList
                                base={base}
                                chats={chats}
                                showRepo={settings.length > 1}
                                current={thread?.id ?? null}
                                live={thread}
                                fold={fold}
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
                                <NewChat
                                    base={base}
                                    settings={settings}
                                    canSend={can.chatAi}
                                />
                            )}
                        </div>
                    </>
                )}
                {configuring && (
                    <SettingsDialog
                        base={base}
                        setting={
                            typeof configuring === 'string' ? null : configuring
                        }
                        kind={
                            typeof configuring === 'string'
                                ? configuring
                                : configuring.kind
                        }
                        onClose={() => setConfiguring(null)}
                    />
                )}
            </ProjectLayout>
        </>
    );
}

/** Chưa nối repo: chọn loại repo, các bước, và form cho người quản lý dự án */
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
    const [kind, setKind] = useState<'skills' | 'code'>('skills');
    const own = kind === 'code' ? '_code' : '';

    return (
        <section className="card grid gap-5" data-tour="chat-connect">
            <div className="grid content-start gap-2">
                <span className="label" id="chat-kind">
                    {t('ai_chat.kind_label')}
                </span>
                <div
                    className="seg justify-self-start"
                    role="group"
                    aria-labelledby="chat-kind"
                >
                    {(['skills', 'code'] as const).map((k) => (
                        <button
                            key={k}
                            type="button"
                            aria-pressed={kind === k}
                            onClick={() => setKind(k)}
                            data-test={`chat-kind-${k}`}
                        >
                            {t(`ai_chat.kind.${k}`)}
                        </button>
                    ))}
                </div>
            </div>
            <div className="grid gap-2">
                <h2 className="text-xl">{t(`ai_chat.connect_title${own}`)}</h2>
                <p className="text-[var(--muted)]">
                    <CodeText text={t(`ai_chat.connect_lead${own}`)} />
                </p>
            </div>
            <ol className="chat-steps">
                {['repo', 'workflow', 'secrets', 'token'].map((step) => (
                    <li key={step}>
                        <CodeText
                            text={t(
                                `ai_chat.step.${step}${step === 'token' ? '' : own}`,
                                { workflow },
                            )}
                        />
                        {step === 'token' && (
                            <>
                                {' '}
                                <ExternalTextLink
                                    href={githubTokenLink(
                                        'issues=write&contents=read',
                                    )}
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
                <SettingsForm
                    key={kind}
                    base={base}
                    setting={null}
                    kind={kind}
                />
            ) : (
                <p className="callout callout-blue">
                    <CircleAlert className="i" aria-hidden="true" />
                    <span>{t('ai_chat.ask_manager')}</span>
                </p>
            )}
        </section>
    );
}

/** Các repo đang nối, mỗi repo một dòng */
function Connections({
    base,
    settings,
    canConfigure,
    onEdit,
}: {
    base: string;
    settings: Setting[];
    canConfigure: boolean;
    onEdit: (target: Setting | Kind) => void;
}) {
    const t = useT();
    const locale = useLocale();
    const [syncing, setSyncing] = useState(false);
    const hasSkills = settings.some((s) => s.kind === 'skills');

    return (
        <div className="chat-repos">
            {settings.map((s) => (
                <div key={s.id} className="chat-repo" data-test="chat-repo">
                    <GitBranch className="size-5 shrink-0" aria-hidden="true" />
                    <div className="chat-repo__text">
                        <span>
                            <CodeText
                                text={t('ai_chat.connected_kind', {
                                    kind: t(`ai_chat.kind.${s.kind}`),
                                    repo: s.repo,
                                    login: s.login ?? '-',
                                })}
                            />
                        </span>
                        {s.web && (
                            <span
                                className={
                                    s.web.error ? 'text-[var(--fail)]' : ''
                                }
                                data-test="chat-web-sync"
                            >
                                {t(
                                    s.web.pending > 0
                                        ? 'ai_chat.web.pending'
                                        : 'ai_chat.web.idle',
                                    { count: s.web.pending },
                                )}{' '}
                                {s.web.error ? (
                                    <CodeText
                                        text={t(
                                            `ai_chat.web.error.${s.web.error}`,
                                        )}
                                    />
                                ) : (
                                    s.web.pending > 0 &&
                                    s.web.sent_at &&
                                    t('ai_chat.web.sent', {
                                        time: formatDateTime(
                                            s.web.sent_at,
                                            locale,
                                        ),
                                    })
                                )}
                            </span>
                        )}
                    </div>
                    {canConfigure && (
                        <div className="chat-repo__actions">
                            {s.web && (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={syncing}
                                    onClick={() =>
                                        router.post(
                                            `${base}/settings/${s.id}/sync`,
                                            {},
                                            {
                                                preserveScroll: true,
                                                onStart: () => setSyncing(true),
                                                onFinish: () =>
                                                    setSyncing(false),
                                            },
                                        )
                                    }
                                    data-test="chat-sync-now"
                                >
                                    {syncing ? <Spinner /> : <CloudDownload />}
                                    {t('ai_chat.web.now')}
                                </Button>
                            )}
                            <Button
                                variant="neutral"
                                size="sm"
                                onClick={() => onEdit(s)}
                                data-test={`chat-settings-${s.kind}`}
                            >
                                <Settings2 />
                                {t('ai_chat.settings')}
                            </Button>
                        </div>
                    )}
                </div>
            ))}
            {canConfigure && (
                <div className="flex flex-wrap gap-2">
                    {!hasSkills && (
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => onEdit('skills')}
                        >
                            <Plus />
                            {t('ai_chat.add_skills')}
                        </Button>
                    )}
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => onEdit('code')}
                        data-test="chat-add-code"
                    >
                        <Plus />
                        {t('ai_chat.add_code')}
                    </Button>
                </div>
            )}
        </div>
    );
}

function ChatList({
    base,
    chats,
    showRepo,
    current,
    live,
    fold,
}: {
    base: string;
    chats: ChatItem[];
    /** nhiều repo thì mỗi hội thoại ghi tên repo */
    showRepo: boolean;
    current: number | null;
    live: Thread | null;
    fold: Fold;
}) {
    const t = useT();
    const locale = useLocale();

    return (
        <nav className="chat-list fold" aria-label={t('ai_chat.list')}>
            <FoldHead fold={fold} name={t('ai_chat.list')} title />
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
                                        <span>
                                            {showRepo &&
                                                `${c.repo.split('/').pop()} `}
                                            #{c.issue_number}
                                        </span>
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
    extra,
    autoFocus = false,
    test,
}: {
    url: string;
    placeholder: string;
    hint: string;
    /** Gợi ý vừa bấm; n đổi mỗi lần bấm để bấm lại cùng gợi ý vẫn điền lại */
    fill?: { text: string; n: number };
    /** gửi kèm nội dung, ví dụ repo nhận việc */
    extra?: Record<string, number>;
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

        form.transform((data) => ({ ...data, ...extra }));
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

function NewChat({
    base,
    settings,
    canSend,
}: {
    base: string;
    settings: Setting[];
    canSend: boolean;
}) {
    const t = useT();
    const [target, setTarget] = useState(settings[0].id);
    // repo vừa bị gỡ thì về repo đầu tiên
    const repo = settings.find((s) => s.id === target) ?? settings[0];
    const code = repo.kind === 'code';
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
                <h2 className="text-xl">{t('ai_chat.new_title')}</h2>
                <p className="text-[var(--muted)]">
                    <CodeText
                        text={t(
                            code ? 'ai_chat.new_lead_code' : 'ai_chat.new_lead',
                        )}
                    />
                </p>
            </div>
            {settings.length > 1 && (
                <div
                    className="chat-suggest items-center"
                    role="group"
                    aria-label={t('ai_chat.pick_repo')}
                >
                    <span>{t('ai_chat.pick_repo')}</span>
                    {settings.map((s) => (
                        <button
                            key={s.id}
                            type="button"
                            className="chip"
                            aria-pressed={s.id === repo.id}
                            onClick={() => setTarget(s.id)}
                            data-test={`chat-target-${s.kind}`}
                        >
                            {s.repo}
                        </button>
                    ))}
                </div>
            )}
            <div className="chat-suggest" aria-label={t('ai_chat.suggestions')}>
                {SUGGESTIONS[repo.kind].map((key) => (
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
                extra={{ repo_id: repo.id }}
                placeholder={t(
                    code
                        ? 'ai_chat.new_placeholder_code'
                        : 'ai_chat.new_placeholder',
                )}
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

    const code = thread.kind === 'code';
    const callout = {
        queued: ['callout-blue', Clock, 'ai_chat.hint.queued'],
        working: [
            'callout-blue',
            LoaderCircle,
            code ? 'ai_chat.hint.working_code' : 'ai_chat.hint.working',
        ],
        no_reply: ['callout-amber', TriangleAlert, 'ai_chat.hint.no_reply'],
        failed: ['callout-red', CircleX, 'ai_chat.hint.failed'],
        tests_failed: [
            'callout-red',
            TestTubeDiagonal,
            'ai_chat.hint.tests_failed',
        ],
        done: [
            'callout-green',
            CircleCheck,
            code ? 'ai_chat.hint.done_code' : 'ai_chat.hint.done',
        ],
        closed: null,
    }[thread.status] as [string, LucideIcon, string] | null;
    const CalloutIcon = callout?.[1];

    return (
        <section className="chat-main" aria-labelledby="chat-title">
            <header className="chat-head">
                <div className="chat-head__title">
                    <h2 id="chat-title" className="text-xl">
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
                                {!m.is_bot
                                    ? m.author
                                    : m.login === 'github-actions[bot]'
                                      ? t('ai_chat.actions')
                                      : t('ai_chat.agent')}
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
                                onError: (e) =>
                                    toast.error(Object.values(e)[0]),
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
    kind,
    onDone,
    onCancel,
}: {
    base: string;
    setting: Setting | null;
    kind: Kind;
    onDone?: () => void;
    onCancel?: () => void;
}) {
    const t = useT();
    const form = useForm({
        repo: setting?.repo ?? '',
        branch: setting?.branch ?? '',
        token: '',
        // nối mới thì bật sẵn: làm việc cùng AI thì web và repo phải khớp nhau
        sync_web: kind === 'skills' && (setting ? setting.web !== null : true),
    });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((data) => ({ ...data, id: setting?.id ?? null, kind }));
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
                        required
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
                <div className="guide-head">
                    <Label htmlFor="chat-token">{t('ai_chat.token')}</Label>
                    <SetupGuide
                        name="github_token"
                        href={githubTokenLink('issues=write&contents=read')}
                        need="github_chat"
                    />
                </div>
                <PasswordInput
                    id="chat-token"
                    required={!setting}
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
            {kind === 'skills' && (
                <div className="grid gap-1">
                    <label className="check">
                        <Checkbox
                            checked={form.data.sync_web}
                            onCheckedChange={(on) =>
                                form.setData('sync_web', on === true)
                            }
                            data-test="chat-sync-web"
                        />
                        <span>{t('ai_chat.sync_web')}</span>
                    </label>
                    <p className="help">
                        <CodeText text={t('ai_chat.sync_web_help')} />
                    </p>
                </div>
            )}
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
    kind,
    onClose,
}: {
    base: string;
    /** null = nối repo mới */
    setting: Setting | null;
    kind: Kind;
    onClose: () => void;
}) {
    const t = useT();
    const locale = useLocale();
    const [removing, setRemoving] = useState(false);

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="sm:max-w-2xl">
                <DialogTitle>
                    {t(
                        setting
                            ? 'ai_chat.settings'
                            : kind === 'code'
                              ? 'ai_chat.add_code'
                              : 'ai_chat.add_skills',
                    )}
                </DialogTitle>
                <DialogDescription>
                    {setting?.editor
                        ? t('ai_chat.settings_by', {
                              name: setting.editor,
                              time: formatDateTime(setting.updated_at, locale),
                          })
                        : t(
                              kind === 'code'
                                  ? 'ai_chat.add_code_lead'
                                  : 'ai_chat.connect_title',
                          )}
                </DialogDescription>
                {!setting && <GuideLink guide="chat" />}
                <SettingsForm
                    base={base}
                    setting={setting}
                    kind={kind}
                    onDone={onClose}
                    onCancel={onClose}
                />
                {setting && (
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
                )}
                {setting && removing && (
                    <ConfirmDialog
                        title={t('ai_chat.disconnect')}
                        description={t('ai_chat.disconnect_text', {
                            repo: setting.repo,
                        })}
                        confirm={t('ai_chat.disconnect')}
                        onConfirm={() =>
                            router.delete(`${base}/settings/${setting.id}`, {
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
