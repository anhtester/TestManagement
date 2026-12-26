import { Form, Head } from '@inertiajs/react';
import { useState } from 'react';
import CaptchaField from '@/components/captcha-field';
import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useT } from '@/lib/i18n';
import { login } from '@/routes';
import { email } from '@/routes/password';

type Props = {
    status?: string;
    /** Site key của reCAPTCHA; null là không bật */
    captcha?: string | null;
};

export default function ForgotPassword({ status, captcha }: Props) {
    const t = useT();
    const [attempt, setAttempt] = useState(0);

    return (
        <>
            <Head title={t('auth.forgot.head')} />

            {status && (
                <Alert variant="success" className="mb-4">
                    <AlertDescription>{status}</AlertDescription>
                </Alert>
            )}

            <Form
                noValidate
                {...email.form()}
                // gửi xong vẫn ở trang này: mã captcha đã dùng, hiện ô mới để gửi lại được
                onFinish={() => setAttempt((n) => n + 1)}
                className="grid gap-5"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="field">
                            <Label htmlFor="email">{t('auth.email')}</Label>
                            <Input
                                id="email"
                                required
                                type="email"
                                name="email"
                                autoComplete="off"
                                autoFocus
                                placeholder="email@example.com"
                                aria-invalid={errors.email ? true : undefined}
                            />
                            <InputError message={errors.email} />
                        </div>

                        <CaptchaField
                            siteKey={captcha}
                            attempt={attempt}
                            error={errors.captcha}
                        />

                        <Button
                            size="lg"
                            className="w-full"
                            disabled={processing}
                            data-test="email-password-reset-link-button"
                        >
                            {processing && <Spinner />}
                            {t('auth.forgot.submit')}
                        </Button>

                        <p className="muted text-center">
                            {t('auth.forgot.return')}{' '}
                            <TextLink href={login()}>
                                {t('auth.login.submit')}
                            </TextLink>
                        </p>
                    </>
                )}
            </Form>
        </>
    );
}

ForgotPassword.layout = {
    back: login(),
    title: 'auth.forgot.title',
    description: 'auth.forgot.description',
};
