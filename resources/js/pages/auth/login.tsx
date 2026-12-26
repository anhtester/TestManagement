import { Form, Head, usePage } from '@inertiajs/react';
import { CircleAlert } from 'lucide-react';
import { useState } from 'react';
import CodeText from '@/components/code-text';
import InputError from '@/components/input-error';
import PasskeyVerify from '@/components/passkey-verify';
import PasswordInput from '@/components/password-input';
import Recaptcha from '@/components/recaptcha';
import SsoButtons from '@/components/sso-buttons';
import type { SsoProvider } from '@/components/sso-buttons';
import TextLink from '@/components/text-link';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useT } from '@/lib/i18n';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

type Props = {
    status?: string;
    canResetPassword: boolean;
    sso?: SsoProvider[];
    /** Site key của reCAPTCHA; null là không bật */
    captcha?: string | null;
};

export default function Login({
    status,
    canResetPassword,
    sso = [],
    captcha,
}: Props) {
    const t = useT();
    const [token, setToken] = useState('');
    const [attempt, setAttempt] = useState(0);
    // đăng nhập Google / GitHub bị từ chối: server trả lý do ở errors.sso (không thuộc ô nào của form)
    const ssoError = usePage<{ errors?: Record<string, string> }>().props.errors
        ?.sso;

    return (
        <>
            <Head title={t('auth.login.head')} />

            {ssoError && (
                <Alert
                    variant="destructive"
                    className="mb-4"
                    data-test="sso-error"
                >
                    <CircleAlert className="i" aria-hidden="true" />
                    <AlertDescription>
                        <CodeText text={ssoError} />
                    </AlertDescription>
                </Alert>
            )}

            {status && (
                <Alert variant="success" className="mb-4">
                    <AlertDescription>{status}</AlertDescription>
                </Alert>
            )}

            <SsoButtons providers={sso} />

            <PasskeyVerify />

            <Form
                noValidate
                {...store.form()}
                resetOnSuccess={['password']}
                onError={() => setAttempt((n) => n + 1)}
                className="grid gap-5"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="field">
                            <Label htmlFor="email">{t('auth.email')}</Label>
                            <Input
                                id="email"
                                type="email"
                                name="email"
                                required
                                autoFocus
                                autoComplete="email"
                                placeholder="email@example.com"
                                aria-invalid={errors.email ? true : undefined}
                            />
                            <InputError message={errors.email} />
                        </div>

                        <div className="field">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <Label htmlFor="password">
                                    {t('auth.password')}
                                </Label>
                                {canResetPassword && (
                                    <TextLink href={request()}>
                                        {t('auth.forgot_link')}
                                    </TextLink>
                                )}
                            </div>
                            <PasswordInput
                                id="password"
                                name="password"
                                required
                                autoComplete="current-password"
                                aria-invalid={
                                    errors.password ? true : undefined
                                }
                            />
                            <InputError message={errors.password} />
                        </div>

                        <label className="check" htmlFor="remember">
                            <Checkbox id="remember" name="remember" />
                            <span>{t('auth.remember')}</span>
                        </label>

                        {captcha && (
                            <div className="grid gap-2">
                                <Recaptcha
                                    siteKey={captcha}
                                    attempt={attempt}
                                    onToken={setToken}
                                />
                                <input
                                    type="hidden"
                                    name="captcha"
                                    value={token}
                                />
                                <InputError message={errors.captcha} />
                            </div>
                        )}

                        <Button
                            type="submit"
                            size="lg"
                            className="w-full"
                            disabled={processing}
                            data-test="login-button"
                        >
                            {processing && <Spinner />}
                            {t('auth.login.submit')}
                        </Button>
                    </>
                )}
            </Form>
        </>
    );
}

Login.layout = {
    title: 'auth.login.title',
    description: 'auth.login.description',
};
