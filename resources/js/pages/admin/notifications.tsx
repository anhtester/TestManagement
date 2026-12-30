import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Hash, Info, Mail, Send, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import CodeText from '@/components/code-text';
import ConfirmDialog from '@/components/confirm-dialog';
import ExternalLink from '@/components/external-link';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import SetupGuide from '@/components/setup-guide';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { useT } from '@/lib/i18n';

type MailServer = {
    host: string | null;
    port: number | null;
    encryption: 'tls' | 'ssl';
    username: string | null;
    from: string | null;
    from_name: string | null;
    has_password: boolean;
};

type Props = {
    email: {
        on: boolean;
        mailer: string;
        host: string | null;
        from: string | null;
        sends: boolean;
        server: MailServer;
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

const MAIL_FIELDS = [
    'mail_host',
    'mail_port',
    'mail_encryption',
    'mail_username',
    'mail_password',
    'mail_from',
    'mail_from_name',
] as const;

/** Giá trị form theo dữ liệu đang lưu; mật khẩu, token luôn để trống */
function values({ email, telegram, slack }: Props) {
    return {
        email: email.on,
        telegram: telegram.on,
        slack: slack.on,
        telegram_token: '',
        mail_host: email.server.host ?? '',
        mail_port: email.server.port ? String(email.server.port) : '',
        mail_encryption: email.server.encryption,
        mail_username: email.server.username ?? '',
        mail_password: '',
        mail_from: email.server.from ?? '',
        mail_from_name: email.server.from_name ?? '',
    };
}

/** Quản trị → Kênh thông báo: bật / tắt email, Telegram, Slack cho cả hệ thống */
export default function NotificationChannels(props: Props) {
    const { email, telegram, slack } = props;
    const t = useT();
    const form = useForm(values(props));
    // tài khoản mẫu dùng tên miền không có hộp thư thật: để trống cho Admin tự nhập
    const own = usePage().props.auth.user.email;
    const test = useForm({
        test_to: /@(.*\.)?example\.(com|net|org)$|\.test$/i.test(own)
            ? ''
            : own,
    });
    const [removing, setRemoving] = useState(false);
    const [removingMail, setRemovingMail] = useState(false);
    const saved = values(props);
    const mailDirty = MAIL_FIELDS.some((key) => form.data[key] !== saved[key]);

    // lưu hay gỡ xong thì form theo đúng dữ liệu máy chủ trả về (cổng mặc định, mật khẩu để trống)
    const sync = (next: Props) => {
        form.setDefaults(values(next));
        form.setData(values(next));
    };

    const field = (
        key: (typeof MAIL_FIELDS)[number],
        label: string,
        extra: React.ComponentProps<typeof Input> = {},
    ) => (
        <div className="field">
            <Label htmlFor={key}>{label}</Label>
            <Input
                id={key}
                data-test={key}
                autoComplete="off"
                spellCheck={false}
                value={form.data[key]}
                onChange={(e) => form.setData(key, e.target.value)}
                {...extra}
            />
            <InputError message={form.errors[key]} />
        </div>
    );

    return (
        <>
            <Head title={t('nav.notify_channels')} />
            <div className="p-4 md:p-6">
                <Heading
                    title={t('nav.notify_channels')}
                    description={t('notify.admin.description')}
                />
                {/* form riêng, ô và nút nối vào bằng thuộc tính form: Enter ở ô này là gửi thử, không phải Lưu */}
                <form
                    id="mail-test"
                    noValidate
                    data-no-guard
                    onSubmit={(e) => {
                        e.preventDefault();

                        if (!mailDirty) {
                            test.post(`${URL}/test-email`, {
                                preserveScroll: true,
                            });
                        }
                    }}
                />
                <form
                    noValidate
                    className="grid gap-5"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.put(URL, {
                            preserveScroll: true,
                            onSuccess: (page) =>
                                sync(page.props as unknown as Props),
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
                            <h2 className="text-xl">
                                {t('notify.channel.email')}
                            </h2>
                            <SetupGuide name="mail" />
                        </div>
                        <Switch
                            checked={form.data.email}
                            data-test="switch-email"
                            label={t('notify.admin.email_switch')}
                            onChange={(on) => form.setData('email', on)}
                        />
                        <div
                            className="grid max-w-4xl gap-4"
                            data-tour="notify-mail"
                        >
                            <h3>{t('notify.admin.server_title')}</h3>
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
                            {email.sends && !email.server.host && (
                                <span className="help">
                                    <CodeText
                                        text={t('notify.admin.from_env', {
                                            mailer: [email.mailer, email.host]
                                                .filter(Boolean)
                                                .join(' · '),
                                        })}
                                    />
                                </span>
                            )}
                            <div className="grid gap-4 md:grid-cols-2">
                                {field(
                                    'mail_host',
                                    t('notify.admin.mail_host'),
                                    {
                                        placeholder: 'smtp.gmail.com',
                                    },
                                )}
                                <div className="grid items-start gap-4 min-[480px]:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]">
                                    {field(
                                        'mail_port',
                                        t('notify.admin.mail_port'),
                                        {
                                            inputMode: 'numeric',
                                            placeholder:
                                                form.data.mail_encryption ===
                                                'ssl'
                                                    ? '465'
                                                    : '587',
                                        },
                                    )}
                                    <div className="field">
                                        <Label htmlFor="mail_encryption">
                                            {t('notify.admin.mail_encryption')}
                                        </Label>
                                        <Select
                                            value={form.data.mail_encryption}
                                            onValueChange={(v) =>
                                                form.setData(
                                                    'mail_encryption',
                                                    v as 'tls' | 'ssl',
                                                )
                                            }
                                        >
                                            <SelectTrigger
                                                id="mail_encryption"
                                                data-test="mail_encryption"
                                                className="w-full"
                                            >
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="tls">
                                                    {t('notify.admin.mail_tls')}
                                                </SelectItem>
                                                <SelectItem value="ssl">
                                                    {t('notify.admin.mail_ssl')}
                                                </SelectItem>
                                            </SelectContent>
                                        </Select>
                                        <InputError
                                            message={
                                                form.errors.mail_encryption
                                            }
                                        />
                                    </div>
                                </div>
                                {field(
                                    'mail_username',
                                    t('notify.admin.mail_username'),
                                    { placeholder: 'ten@congty.vn' },
                                )}
                                <div className="field">
                                    <Label htmlFor="mail_password">
                                        {t('notify.admin.mail_password')}
                                    </Label>
                                    {/* new-password: trình duyệt không tự điền mật khẩu đăng nhập của Admin */}
                                    <PasswordInput
                                        id="mail_password"
                                        data-test="mail_password"
                                        autoComplete="new-password"
                                        spellCheck={false}
                                        value={form.data.mail_password}
                                        onChange={(e) =>
                                            form.setData(
                                                'mail_password',
                                                e.target.value,
                                            )
                                        }
                                    />
                                    {email.server.has_password && (
                                        <span className="help">
                                            {t('notify.admin.password_keep')}
                                        </span>
                                    )}
                                    <InputError
                                        message={form.errors.mail_password}
                                    />
                                </div>
                                {field(
                                    'mail_from',
                                    t('notify.admin.mail_from'),
                                    {
                                        type: 'email',
                                        placeholder: email.from ?? '',
                                    },
                                )}
                                {field(
                                    'mail_from_name',
                                    t('notify.admin.mail_from_name'),
                                )}
                            </div>
                            <span className="help">
                                <CodeText text={t('notify.admin.mail_gmail')} />{' '}
                                <ExternalLink
                                    href="https://myaccount.google.com/apppasswords"
                                    test="link-app-password"
                                >
                                    {t('link.google_app_password')}
                                </ExternalLink>
                            </span>
                        </div>
                        <div className="field max-w-xl">
                            <Label htmlFor="test_to">
                                {t('notify.admin.test_to')}
                            </Label>
                            <div className="flex flex-wrap gap-2">
                                <Input
                                    id="test_to"
                                    form="mail-test"
                                    type="email"
                                    required
                                    data-no-guard
                                    data-test="test_to"
                                    autoComplete="email"
                                    spellCheck={false}
                                    className="min-w-0 flex-[1_1_240px]"
                                    placeholder="ban@congty.vn"
                                    value={test.data.test_to}
                                    onChange={(e) =>
                                        test.setData('test_to', e.target.value)
                                    }
                                />
                                <Button
                                    type="submit"
                                    form="mail-test"
                                    variant="outline"
                                    disabled={test.processing || mailDirty}
                                    data-test="test-email"
                                >
                                    {test.processing && <Spinner />}
                                    {t('notify.admin.test_email')}
                                </Button>
                            </div>
                            <InputError message={test.errors.test_to} />
                            {mailDirty && (
                                <span className="help">
                                    {t('notify.admin.test_unsaved')}
                                </span>
                            )}
                        </div>
                        {email.server.host && (
                            <Button
                                type="button"
                                variant="ghost-danger"
                                size="sm"
                                className="justify-self-end"
                                data-test="remove-mail"
                                onClick={() => setRemovingMail(true)}
                            >
                                {t('notify.admin.remove_mail')}
                            </Button>
                        )}
                    </section>

                    <section
                        className="card grid gap-4"
                        data-test="admin-telegram"
                    >
                        <div className="notify-channel__head">
                            <Send className="i" aria-hidden="true" />
                            <h2 className="text-xl">
                                {t('notify.channel.telegram')}
                            </h2>
                            {telegram.bot && (
                                <span className="pill pill-green">
                                    @{telegram.bot}
                                </span>
                            )}
                            <SetupGuide name="telegram" />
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
                                autoComplete="new-password"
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
                            <h2 className="text-xl">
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
            {removingMail && (
                <ConfirmDialog
                    title={t('notify.admin.remove_mail_title')}
                    description={t('notify.admin.remove_mail_body')}
                    confirm={t('notify.admin.remove_mail')}
                    onClose={() => setRemovingMail(false)}
                    onConfirm={() =>
                        router.delete(`${URL}/mail`, {
                            preserveScroll: true,
                            onSuccess: (page) => {
                                sync(page.props as unknown as Props);
                                setRemovingMail(false);
                            },
                        })
                    }
                />
            )}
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
                            onSuccess: (page) => {
                                sync(page.props as unknown as Props);
                                setRemoving(false);
                            },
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
