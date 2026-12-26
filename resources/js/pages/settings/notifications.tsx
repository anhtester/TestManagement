import { Head, router, useForm } from '@inertiajs/react';
import { Bell, Hash, Info, Mail, Send } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import HScroll from '@/components/h-scroll';
import CodeText from '@/components/code-text';
import ConfirmDialog from '@/components/confirm-dialog';
import ExternalLink from '@/components/external-link';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import SetupGuide from '@/components/setup-guide';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { postJson } from '@/lib/http';
import { useT } from '@/lib/i18n';
import { tableWidth } from '@/lib/utils';

type ChannelName = 'email' | 'telegram' | 'slack';

type Channel = {
    available: boolean;
    on: boolean;
    kinds: string[];
    linked: boolean;
    label: string | null;
};

type Props = {
    kinds: string[];
    enabled: string[];
    channels: Record<ChannelName, Channel>;
    telegramBot: string | null;
};

const ICONS: Record<ChannelName | 'app', LucideIcon> = {
    app: Bell,
    email: Mail,
    telegram: Send,
    slack: Hash,
};

const URL = '/settings/notifications';

/** Gửi thử ngay tới kênh đã nối */
function TestButton({ channel }: { channel: ChannelName }) {
    const t = useT();
    const [busy, setBusy] = useState(false);

    return (
        <Button
            type="button"
            variant="outline"
            size="sm"
            disabled={busy}
            data-test={`test-${channel}`}
            onClick={() =>
                router.post(
                    `${URL}/test`,
                    { channel },
                    {
                        preserveScroll: true,
                        onStart: () => setBusy(true),
                        onFinish: () => setBusy(false),
                    },
                )
            }
        >
            {busy && <Spinner />}
            {t('notify.test.button')}
        </Button>
    );
}

/** Gỡ nơi nhận Telegram / Slack, có hỏi lại */
function UnlinkButton({ channel }: { channel: 'telegram' | 'slack' }) {
    const t = useT();
    const [open, setOpen] = useState(false);

    return (
        <>
            <Button
                type="button"
                variant="ghost-danger"
                size="sm"
                data-test={`unlink-${channel}`}
                onClick={() => setOpen(true)}
            >
                {t('notify.unlink')}
            </Button>
            {open && (
                <ConfirmDialog
                    title={t(`notify.${channel}.unlink_title`)}
                    description={t(`notify.${channel}.unlink_body`)}
                    confirm={t('notify.unlink')}
                    onClose={() => setOpen(false)}
                    onConfirm={() =>
                        router.delete(`${URL}/${channel}`, {
                            preserveScroll: true,
                            onSuccess: () => setOpen(false),
                        })
                    }
                />
            )}
        </>
    );
}

/**
 * Nối Telegram: mở t.me/<bot>?start=<mã>, người dùng bấm Start trong Telegram, trang hỏi lại vài giây một lần tới khi
 * hệ thống nhận được mã.
 */
function TelegramConnect({ bot }: { bot: string | null }) {
    const t = useT();
    const [state, setState] = useState<
        { step: 'idle' } | { step: 'wait'; url: string; until: number }
    >({ step: 'idle' });
    const [error, setError] = useState<string | null>(null);
    const timer = useRef<number | null>(null);

    useEffect(() => {
        if (state.step !== 'wait') {
            return;
        }

        const tick = async () => {
            if (Date.now() > state.until) {
                setState({ step: 'idle' });
                setError(t('notify.telegram.expired'));

                return;
            }

            // mất mạng một lúc thì hỏi lại lần sau, không dừng hẳn
            const res = await postJson<{
                data: { linked: boolean; error?: string };
            }>(`${URL}/telegram/check`, {}).catch(() => null);

            if (res?.ok && res.data.data.linked) {
                setState({ step: 'idle' });
                toast.success(t('notify.telegram.linked'));
                router.reload({ only: ['channels'] });

                return;
            }

            if (res?.ok && res.data.data.error) {
                setError(res.data.data.error);
            }

            timer.current = window.setTimeout(tick, 3000);
        };

        timer.current = window.setTimeout(tick, 3000);

        return () => {
            if (timer.current) {
                window.clearTimeout(timer.current);
            }
        };
    }, [state, t]);

    const start = async () => {
        setError(null);
        const res = await postJson<{
            data: { url: string; expires_at: string };
        }>(`${URL}/telegram`, {});

        if (!res.ok) {
            setError(Object.values(res.errors)[0] ?? t('notify.error.failed'));

            return;
        }

        window.open(res.data.data.url, '_blank', 'noopener');
        setState({
            step: 'wait',
            url: res.data.data.url,
            until: new Date(res.data.data.expires_at).getTime(),
        });
    };

    if (state.step === 'wait') {
        return (
            <div className="grid gap-2" data-test="telegram-waiting">
                <p className="flex items-center gap-2">
                    <Spinner />
                    <CodeText
                        text={t('notify.telegram.waiting', {
                            bot: `@${bot ?? ''}`,
                        })}
                    />
                </p>
                <div className="flex flex-wrap gap-2">
                    <Button variant="outline" size="sm" asChild>
                        <a href={state.url} target="_blank" rel="noreferrer">
                            {t('notify.telegram.open')}
                        </a>
                    </Button>
                    <Button
                        type="button"
                        variant="neutral"
                        size="sm"
                        onClick={() => setState({ step: 'idle' })}
                    >
                        {t('common.cancel')}
                    </Button>
                </div>
                <InputError message={error ?? undefined} />
            </div>
        );
    }

    return (
        <div className="grid gap-2">
            <div>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    data-test="link-telegram"
                    onClick={start}
                >
                    <Send />
                    {t('notify.telegram.link')}
                </Button>
            </div>
            <span className="text-[var(--muted)]">
                <CodeText
                    text={t('notify.telegram.link_help', {
                        bot: `@${bot ?? ''}`,
                    })}
                />
            </span>
            <InputError message={error ?? undefined} />
        </div>
    );
}

/** Nối Slack bằng Incoming Webhook: hệ thống gửi thử một tin trước khi lưu */
function SlackConnect() {
    const t = useT();
    const form = useForm({ webhook: '' });
    // nằm trong form lớn của trang: không dùng <form> lồng nhau, Enter và nút tự gửi
    const save = () =>
        form.put(`${URL}/slack`, {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });

    return (
        <div className="grid gap-2">
            <div className="guide-head">
                <Label htmlFor="slack-webhook">
                    {t('notify.slack.webhook')}
                </Label>
                <SetupGuide name="slack" />
            </div>
            <div className="flex flex-wrap gap-2">
                <Input
                    id="slack-webhook"
                    className="min-w-0 flex-1 basis-60"
                    value={form.data.webhook}
                    autoComplete="off"
                    spellCheck={false}
                    data-test="slack-webhook"
                    onChange={(e) => form.setData('webhook', e.target.value)}
                    onKeyDown={(e) => {
                        if (e.key === 'Enter') {
                            e.preventDefault();
                            save();
                        }
                    }}
                />
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={save}
                    disabled={form.processing || form.data.webhook === ''}
                    data-test="save-slack"
                >
                    {form.processing && <Spinner />}
                    {t('notify.slack.save')}
                </Button>
            </div>
            <span className="help">
                <CodeText text={t('notify.slack.webhook_help')} />{' '}
                <ExternalLink
                    href="https://api.slack.com/apps"
                    test="link-slack"
                >
                    {t('link.slack_apps')}
                </ExternalLink>
            </span>
            <InputError message={form.errors.webhook} />
        </div>
    );
}

export default function NotificationSettings({
    kinds,
    enabled,
    channels,
    telegramBot,
}: Props) {
    const t = useT();
    const external = (Object.keys(channels) as ChannelName[]).filter(
        (c) => channels[c].available,
    );
    const { data, setData, put, processing, isDirty } = useForm({
        enabled,
        channels: Object.fromEntries(
            external.map((c) => [
                c,
                { on: channels[c].on, kinds: channels[c].kinds },
            ]),
        ) as Record<ChannelName, { on: boolean; kinds: string[] }>,
    });

    // cột của bảng: trong app luôn có; kênh ngoài chỉ khi Admin đã bật
    const columns: (ChannelName | 'app')[] = ['app', ...external];
    const usable = (c: ChannelName | 'app') =>
        c === 'app' || (channels[c].linked && data.channels[c].on);
    const picked = (c: ChannelName | 'app') =>
        c === 'app' ? data.enabled : data.channels[c].kinds;
    const pick = (c: ChannelName | 'app', list: string[]) =>
        c === 'app'
            ? setData('enabled', list)
            : setData('channels', {
                  ...data.channels,
                  [c]: { ...data.channels[c], kinds: list },
              });
    const toggle = (c: ChannelName | 'app', kind: string, on: boolean) =>
        pick(
            c,
            on ? [...picked(c), kind] : picked(c).filter((k) => k !== kind),
        );

    return (
        <>
            <Head title={t('settings.nav.notifications')} />
            <form
                noValidate
                className="grid gap-5"
                onSubmit={(e) => {
                    e.preventDefault();
                    put(URL, { preserveScroll: true });
                }}
            >
                <section
                    className="card grid gap-4"
                    data-tour="notify-channels"
                >
                    <Heading
                        variant="small"
                        title={t('notify.channels.title')}
                        description={t('notify.channels.description')}
                    />
                    <div className="notify-channels">
                        <div className="notify-channel">
                            <div className="notify-channel__head">
                                <Bell className="i" aria-hidden="true" />
                                <strong>{t('notify.channel.app')}</strong>
                                <span className="pill pill-green">
                                    {t('notify.always_on')}
                                </span>
                            </div>
                            <span className="text-[var(--muted)]">
                                {t('notify.app_help')}
                            </span>
                        </div>
                        {(['email', 'telegram', 'slack'] as ChannelName[]).map(
                            (c) => {
                                const ch = channels[c];
                                const Icon = ICONS[c];

                                return (
                                    <div
                                        key={c}
                                        className="notify-channel"
                                        data-test={`channel-${c}`}
                                    >
                                        <div className="notify-channel__head">
                                            <Icon
                                                className="i"
                                                aria-hidden="true"
                                            />
                                            <strong>
                                                {t(`notify.channel.${c}`)}
                                            </strong>
                                            {ch.available && ch.linked && (
                                                <span className="pill pill-green">
                                                    {t(
                                                        c === 'email'
                                                            ? 'notify.verified'
                                                            : 'notify.linked',
                                                    )}
                                                </span>
                                            )}
                                        </div>
                                        {!ch.available ? (
                                            <span className="text-[var(--muted)]">
                                                {t('notify.unavailable')}
                                            </span>
                                        ) : ch.linked ? (
                                            <>
                                                <span className="code-chip w-fit">
                                                    {ch.label}
                                                </span>
                                                <Switch
                                                    checked={
                                                        data.channels[c].on
                                                    }
                                                    data-test={`switch-${c}`}
                                                    label={t(
                                                        `notify.${c}.switch`,
                                                    )}
                                                    onChange={(on) =>
                                                        setData('channels', {
                                                            ...data.channels,
                                                            [c]: {
                                                                ...data
                                                                    .channels[
                                                                    c
                                                                ],
                                                                on,
                                                            },
                                                        })
                                                    }
                                                />
                                                <div className="flex flex-wrap gap-2">
                                                    <TestButton channel={c} />
                                                    {c !== 'email' && (
                                                        <UnlinkButton
                                                            channel={c}
                                                        />
                                                    )}
                                                </div>
                                            </>
                                        ) : c === 'telegram' ? (
                                            <TelegramConnect
                                                bot={telegramBot}
                                            />
                                        ) : c === 'slack' ? (
                                            <SlackConnect />
                                        ) : (
                                            <span className="text-[var(--muted)]">
                                                {t('notify.email.unverified')}
                                            </span>
                                        )}
                                    </div>
                                );
                            },
                        )}
                    </div>
                </section>

                <section className="card grid gap-4" data-tour="notify-kinds">
                    <Heading
                        variant="small"
                        title={t('notify.kinds.title')}
                        description={t('notify.kinds.description')}
                    />
                    {external.some((c) => !usable(c)) && (
                        <div className="callout callout-blue">
                            <Info className="i" aria-hidden="true" />
                            <span>{t('notify.kinds.off_help')}</span>
                        </div>
                    )}
                    <HScroll className="table-wrap">
                        <table
                            className="table"
                            style={{
                                minWidth: tableWidth(
                                    320 + columns.length * 120,
                                ),
                            }}
                        >
                            <thead>
                                <tr>
                                    <th scope="col">
                                        {t('notify.kinds.kind')}
                                    </th>
                                    {columns.map((c) => {
                                        const all =
                                            picked(c).length === kinds.length;
                                        const some =
                                            picked(c).length > 0 && !all;

                                        return (
                                            <th
                                                key={c}
                                                scope="col"
                                                className="text-center"
                                            >
                                                <label className="check notify-col">
                                                    <Checkbox
                                                        checked={
                                                            some
                                                                ? 'indeterminate'
                                                                : all
                                                        }
                                                        disabled={!usable(c)}
                                                        data-test={`all-${c}`}
                                                        aria-label={t(
                                                            'notify.kinds.all',
                                                            {
                                                                channel: t(
                                                                    `notify.channel.${c}`,
                                                                ),
                                                            },
                                                        )}
                                                        onCheckedChange={() =>
                                                            pick(
                                                                c,
                                                                all
                                                                    ? []
                                                                    : kinds,
                                                            )
                                                        }
                                                    />
                                                    <span>
                                                        {t(
                                                            `notify.channel.${c}`,
                                                        )}
                                                    </span>
                                                </label>
                                            </th>
                                        );
                                    })}
                                </tr>
                            </thead>
                            <tbody>
                                {kinds.map((kind) => (
                                    <tr key={kind}>
                                        <td>
                                            <span className="grid gap-0.5">
                                                <strong className="font-semibold">
                                                    {t(
                                                        `settings.notifications.${kind}`,
                                                    )}
                                                </strong>
                                                <span className="text-[var(--muted)]">
                                                    {t(
                                                        `settings.notifications.${kind}_help`,
                                                    )}
                                                </span>
                                            </span>
                                        </td>
                                        {columns.map((c) => (
                                            <td key={c} className="text-center">
                                                <Checkbox
                                                    checked={picked(c).includes(
                                                        kind,
                                                    )}
                                                    disabled={!usable(c)}
                                                    data-test={`notify-${c}-${kind}`}
                                                    aria-label={`${t(`settings.notifications.${kind}`)} · ${t(`notify.channel.${c}`)}`}
                                                    onCheckedChange={(on) =>
                                                        toggle(
                                                            c,
                                                            kind,
                                                            on === true,
                                                        )
                                                    }
                                                />
                                            </td>
                                        ))}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </HScroll>
                    <div className="form-actions">
                        <Button
                            disabled={processing || !isDirty}
                            data-test="save-notifications"
                        >
                            {processing && <Spinner />}
                            {t('common.save')}
                        </Button>
                    </div>
                </section>
            </form>
        </>
    );
}

NotificationSettings.layout = {
    breadcrumbs: [
        {
            title: 'settings.nav.notifications',
            href: '/settings/notifications',
        },
    ],
};
