import { Head, router, useForm } from '@inertiajs/react';
import { Hash, Info, Mail, Send, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import CodeText from '@/components/code-text';
import ConfirmDialog from '@/components/confirm-dialog';
import ExternalLink from '@/components/external-link';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { useT } from '@/lib/i18n';

type Props = {
    email: {
        on: boolean;
        mailer: string;
        host: string | null;
        from: string | null;
        sends: boolean;
    };
    telegram: {
        on: boolean;
        bot: string | null;
        token_hint: string | null;
        linked: number;
    };
    slack: { on: boolean; linked: number };
};

const URL = '/admin/notifications';

/** Quản trị → Kênh thông báo: bật / tắt email, Telegram, Slack cho cả hệ thống */
export default function NotificationChannels({
    email,
    telegram,
    slack,
}: Props) {
    const t = useT();
    const form = useForm({
        email: email.on,
        telegram: telegram.on,
        slack: slack.on,
        telegram_token: '',
    });
    const [testing, setTesting] = useState(false);
    const [removing, setRemoving] = useState(false);

    return (
        <>
            <Head title={t('nav.notify_channels')} />
            <div className="p-4 md:p-6">
                <Heading
                    title={t('nav.notify_channels')}
                    description={t('notify.admin.description')}
                />
                <form
                    noValidate
                    className="grid gap-5"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.put(URL, {
                            preserveScroll: true,
                            onSuccess: () => form.reset('telegram_token'),
                        });
                    }}
                >
                    <div className="callout callout-blue">
                        <Info className="i" aria-hidden="true" />
                        <span>{t('notify.admin.help')}</span>
                    </div>

                    <section
                        className="card grid gap-4"
                        data-test="admin-email"
                    >
                        <div className="notify-channel__head">
                            <Mail className="i" aria-hidden="true" />
                            <h2 className="font-semibold">
                                {t('notify.channel.email')}
                            </h2>
                        </div>
                        <Switch
                            checked={form.data.email}
                            data-test="switch-email"
                            label={t('notify.admin.email_switch')}
                            onChange={(on) => form.setData('email', on)}
                        />
                        <dl className="notify-facts">
                            <dt>{t('notify.admin.mailer')}</dt>
                            <dd>
                                <span className="code-chip">
                                    {email.mailer}
                                </span>
                                {email.host && (
                                    <span className="code-chip">
                                        {email.host}
                                    </span>
                                )}
                            </dd>
                            <dt>{t('notify.admin.from')}</dt>
                            <dd>
                                <span className="code-chip">
                                    {email.from ?? '—'}
                                </span>
                            </dd>
                        </dl>
                        {!email.sends && (
                            <div className="callout callout-amber">
                                <TriangleAlert
                                    className="i"
                                    aria-hidden="true"
                                />
                                <span>
                                    <CodeText
                                        text={t('notify.admin.mail_log', {
                                            mailer: email.mailer,
                                        })}
                                    />
                                </span>
                            </div>
                        )}
                        <div>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={testing}
                                data-test="test-email"
                                onClick={() =>
                                    router.post(
                                        `${URL}/test-email`,
                                        {},
                                        {
                                            preserveScroll: true,
                                            onStart: () => setTesting(true),
                                            onFinish: () => setTesting(false),
                                        },
                                    )
                                }
                            >
                                {testing && <Spinner />}
                                {t('notify.admin.test_email')}
                            </Button>
                        </div>
                    </section>

                    <section
                        className="card grid gap-4"
                        data-test="admin-telegram"
                    >
                        <div className="notify-channel__head">
                            <Send className="i" aria-hidden="true" />
                            <h2 className="font-semibold">
                                {t('notify.channel.telegram')}
                            </h2>
                            {telegram.bot && (
                                <span className="pill pill-green">
                                    @{telegram.bot}
                                </span>
                            )}
                        </div>
                        <Switch
                            checked={form.data.telegram}
                            data-test="switch-telegram"
                            label={t('notify.admin.telegram_switch')}
                            onChange={(on) => form.setData('telegram', on)}
                        />
                        <div className="grid max-w-2xl gap-2">
                            <Label htmlFor="telegram-token">
                                {t('notify.admin.telegram_token')}
                            </Label>
                            <PasswordInput
                                id="telegram-token"
                                autoComplete="off"
                                spellCheck={false}
                                value={form.data.telegram_token}
                                data-test="telegram-token"
                                onChange={(e) =>
                                    form.setData(
                                        'telegram_token',
                                        e.target.value,
                                    )
                                }
                            />
                            {telegram.token_hint && (
                                <span className="help">
                                    {t('notify.admin.token_keep', {
                                        hint: telegram.token_hint,
                                    })}
                                </span>
                            )}
                            <span className="help">
                                <CodeText
                                    text={t('notify.admin.telegram_help')}
                                />{' '}
                                <ExternalLink
                                    href="https://t.me/BotFather"
                                    test="link-botfather"
                                >
                                    {t('link.botfather')}
                                </ExternalLink>
                            </span>
                            <InputError message={form.errors.telegram_token} />
                        </div>
                        {telegram.bot && (
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <span className="text-[var(--muted)]">
                                    {t('notify.admin.linked_users', {
                                        count: String(telegram.linked),
                                    })}
                                </span>
                                <Button
                                    type="button"
                                    variant="ghost-danger"
                                    size="sm"
                                    data-test="remove-telegram"
                                    onClick={() => setRemoving(true)}
                                >
                                    {t('notify.admin.remove_bot')}
                                </Button>
                            </div>
                        )}
                    </section>

                    <section
                        className="card grid gap-4"
                        data-test="admin-slack"
                    >
                        <div className="notify-channel__head">
                            <Hash className="i" aria-hidden="true" />
                            <h2 className="font-semibold">
                                {t('notify.channel.slack')}
                            </h2>
                        </div>
                        <Switch
                            checked={form.data.slack}
                            data-test="switch-slack"
                            label={t('notify.admin.slack_switch')}
                            onChange={(on) => form.setData('slack', on)}
                        />
                        <span className="text-[var(--muted)]">
                            {t('notify.admin.slack_help')}{' '}
                            {t('notify.admin.linked_users', {
                                count: String(slack.linked),
                            })}
                        </span>
                    </section>

                    <div className="form-actions">
                        <Button
                            disabled={form.processing || !form.isDirty}
                            data-test="save-channels"
                        >
                            {form.processing && <Spinner />}
                            {t('common.save')}
                        </Button>
                    </div>
                </form>
            </div>
            {removing && (
                <ConfirmDialog
                    title={t('notify.admin.remove_bot_title')}
                    description={t('notify.admin.remove_bot_body', {
                        count: String(telegram.linked),
                    })}
                    confirm={t('notify.admin.remove_bot')}
                    onClose={() => setRemoving(false)}
                    onConfirm={() =>
                        router.delete(`${URL}/telegram`, {
                            preserveScroll: true,
                            onSuccess: () => setRemoving(false),
                        })
                    }
                />
            )}
        </>
    );
}

NotificationChannels.layout = {
    breadcrumbs: [{ title: 'nav.notify_channels', href: URL }],
};
