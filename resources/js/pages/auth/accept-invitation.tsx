import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useT } from '@/lib/i18n';
import { minLength } from '@/lib/password';
import { login } from '@/routes';

/** Người được Admin mời tự đặt mật khẩu lần đầu (link có hạn 48 giờ, dùng một lần). */
export default function AcceptInvitation({
    token,
    valid,
    name,
    email,
    passwordRules,
}: {
    token: string;
    valid: boolean;
    name: string | null;
    email: string | null;
    passwordRules: string;
}) {
    const t = useT();

    if (!valid) {
        return (
            <>
                <Head title={t('invite.head')} />
                <Alert variant="warning" className="mb-4">
                    <AlertDescription>{t('invite.invalid')}</AlertDescription>
                </Alert>
                <p className="text-center">
                    <TextLink href={login()}>{t('auth.login.submit')}</TextLink>
                </p>
            </>
        );
    }

    return (
        <>
            <Head title={t('invite.head')} />
            <Form
                noValidate
                action={`/invitation/${token}`}
                method="post"
                resetOnError
                className="grid gap-5"
            >
                {({ processing, errors }) => (
                    <>
                        <p className="muted">
                            {t('invite.welcome', { name: name ?? '' })}
                        </p>
                        <div className="field">
                            <Label htmlFor="email">{t('auth.email')}</Label>
                            <Input
                                id="email"
                                type="email"
                                value={email ?? ''}
                                autoComplete="username"
                                readOnly
                            />
                        </div>
                        <div className="field">
                            <Label htmlFor="password">
                                {t('auth.new_password')}
                            </Label>
                            <PasswordInput
                                id="password"
                                aria-describedby="password-help"
                                name="password"
                                required
                                autoFocus
                                autoComplete="new-password"
                                passwordrules={passwordRules}
                                aria-invalid={
                                    errors.password ? true : undefined
                                }
                            />
                            <p id="password-help" className="help">
                                {t('password.hint', {
                                    min: minLength(passwordRules),
                                })}
                            </p>
                            <InputError message={errors.password} />
                        </div>
                        <div className="field">
                            <Label htmlFor="password_confirmation">
                                {t('auth.password_confirmation')}
                            </Label>
                            <PasswordInput
                                id="password_confirmation"
                                name="password_confirmation"
                                required
                                autoComplete="new-password"
                                passwordrules={passwordRules}
                            />
                        </div>
                        <Button
                            type="submit"
                            size="lg"
                            className="w-full"
                            disabled={processing}
                            data-test="accept-invitation"
                        >
                            {processing && <Spinner />}
                            {t('invite.submit')}
                        </Button>
                    </>
                )}
            </Form>
        </>
    );
}

AcceptInvitation.layout = {
    title: 'invite.title',
    description: 'invite.description',
};
