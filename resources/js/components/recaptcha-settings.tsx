import { router, useForm } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import { useEffect, useState } from 'react';
import CodeText from '@/components/code-text';
import ConfirmDialog from '@/components/confirm-dialog';
import ExternalLink from '@/components/external-link';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import Recaptcha, { openedDirectly } from '@/components/recaptcha';
import SetupGuide from '@/components/setup-guide';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { useT } from '@/lib/i18n';
import { SETUP_GUIDES } from '@/lib/setup-guides';

export type RecaptchaConfig = {
    on: boolean;
    site_key: string | null;
    secret_hint: string | null;
    /** RECAPTCHA_OFF trong .env đang tắt */
    forced_off: boolean;
};

const URL = '/admin/sso/recaptcha';
const EMPTY = { on: false, site_key: '', secret: '', captcha: '' };

/** Thẻ reCAPTCHA ở Quản trị → Đăng nhập SSO: có nút Lưu riêng, không dính tới form của các nhà cung cấp */
export default function RecaptchaSettings({
    config,
}: {
    config: RecaptchaConfig;
}) {
    const t = useT();
    const form = useForm({
        ...EMPTY,
        on: config.on,
        site_key: config.site_key ?? '',
    });
    const [testing, setTesting] = useState('');
    const [attempt, setAttempt] = useState(0);
    const [removing, setRemoving] = useState(false);
    const { on, site_key: siteKey, secret, captcha } = form.data;
    // bật lần đầu hay đổi khoá: phải tick thử, khoá sai mà bật là không ai đăng nhập bằng mật khẩu được
    const mustTest =
        on &&
        (!config.on || siteKey !== (config.site_key ?? '') || secret !== '');
    const ready = siteKey !== '' && (secret !== '' || config.secret_hint);
    const setKey = (key: 'site_key' | 'secret', value: string) => {
        form.setData({ ...form.data, [key]: value.trim(), captcha: '' });
        setTesting('');
    };

    // vào bằng menu thì CSP còn của trang trước, chưa cho script của Google: tải lại ngay, trước khi có gì để mất
    useEffect(() => {
        if (!openedDirectly()) {
            location.reload();
        }
    }, []);

    return (
        <>
            <form
                noValidate
                className="card sso-provider mt-5"
                data-tour="sso-recaptcha"
                data-test="admin-recaptcha"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.put(URL, {
                        preserveScroll: true,
                        onSuccess: () => {
                            const next = { ...EMPTY, on, site_key: siteKey };
                            form.setDefaults(next);
                            form.setData(next);
                            setTesting('');
                        },
                        onError: () => setAttempt((n) => n + 1),
                    });
                }}
            >
                <div className="notify-channel__head">
                    <ShieldCheck className="i" aria-hidden="true" />
                    <h2 className="text-xl">reCAPTCHA</h2>
                    {config.on && !config.forced_off && (
                        <span className="pill pill-green">
                            {t('sso.admin.active')}
                        </span>
                    )}
                    <SetupGuide name="recaptcha" />
                </div>
                <span className="help">
                    <CodeText text={t('recaptcha.help')} />{' '}
                    <ExternalLink href={SETUP_GUIDES.recaptcha.href}>
                        {t('recaptcha.link')}
                    </ExternalLink>
                </span>
                {config.forced_off && (
                    <div className="callout callout-amber">
                        <span>
                            <CodeText text={t('recaptcha.forced_off')} />
                        </span>
                    </div>
                )}
                <Switch
                    checked={on}
                    data-test="switch-recaptcha"
                    label={t('recaptcha.switch')}
                    onChange={(value) => form.setData('on', value)}
                />
                <div className="field max-w-2xl">
                    <Label htmlFor="recaptcha-site-key">
                        {t('recaptcha.site_key')}
                    </Label>
                    <Input
                        id="recaptcha-site-key"
                        autoComplete="off"
                        spellCheck={false}
                        value={siteKey}
                        aria-invalid={form.errors.site_key ? true : undefined}
                        onChange={(e) => setKey('site_key', e.target.value)}
                    />
                    <InputError message={form.errors.site_key} />
                </div>
                <div className="field max-w-2xl">
                    <Label htmlFor="recaptcha-secret">
                        {t('recaptcha.secret')}
                    </Label>
                    <PasswordInput
                        id="recaptcha-secret"
                        autoComplete="new-password"
                        spellCheck={false}
                        value={secret}
                        aria-invalid={form.errors.secret ? true : undefined}
                        onChange={(e) => setKey('secret', e.target.value)}
                    />
                    <span className="help">
                        {config.secret_hint
                            ? t('sso.admin.secret_keep', {
                                  hint: config.secret_hint,
                              })
                            : t('sso.admin.secret_help')}
                    </span>
                    <InputError message={form.errors.secret} />
                </div>
                {mustTest && ready && (
                    <div className="field max-w-2xl">
                        <span className="help">{t('recaptcha.test_help')}</span>
                        {testing === siteKey ? (
                            <Recaptcha
                                siteKey={siteKey}
                                attempt={attempt}
                                onToken={(token) =>
                                    form.setData('captcha', token)
                                }
                            />
                        ) : (
                            <span>
                                <Button
                                    variant="outline"
                                    data-test="recaptcha-try"
                                    onClick={() => setTesting(siteKey)}
                                >
                                    {t('recaptcha.try')}
                                </Button>
                            </span>
                        )}
                    </div>
                )}
                <InputError message={form.errors.captcha} />
                <div className="form-actions">
                    {(config.site_key || config.secret_hint) && (
                        <Button
                            variant="ghost-danger"
                            className="mr-auto"
                            data-test="recaptcha-remove"
                            onClick={() => setRemoving(true)}
                        >
                            {t('sso.admin.forget')}
                        </Button>
                    )}
                    <Button
                        type="submit"
                        disabled={
                            form.processing ||
                            !form.isDirty ||
                            Boolean(mustTest && ready && !captcha)
                        }
                        data-test="save-recaptcha"
                    >
                        {form.processing && <Spinner />}
                        {t('common.save')}
                    </Button>
                </div>
            </form>
            {removing && (
                <ConfirmDialog
                    title={t('recaptcha.remove_title')}
                    description={t('recaptcha.remove_body')}
                    confirm={t('sso.admin.forget')}
                    onClose={() => setRemoving(false)}
                    onConfirm={() =>
                        router.delete(URL, {
                            preserveScroll: true,
                            onSuccess: () => {
                                form.setDefaults(EMPTY);
                                form.setData(EMPTY);
                                setRemoving(false);
                            },
                        })
                    }
                />
            )}
        </>
    );
}
