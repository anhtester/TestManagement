import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useT } from '@/lib/i18n';
import { minLength } from '@/lib/password';
import { login } from '@/routes';
import { update } from '@/routes/password';

type Props = {
    token: string;
    email: string;
    passwordRules: string;
};

export default function ResetPassword({ token, email, passwordRules }: Props) {
    const t = useT();

    return (
        <>
            <Head title={t('auth.reset.head')} />

            <Form
                noValidate
                {...update.form()}
                transform={(data) => ({ ...data, token, email })}
                resetOnSuccess={['password', 'password_confirmation']}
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
                                autoComplete="email"
                                value={email}
                                readOnly
                            />
                            <InputError message={errors.email} />
                        </div>

                        <div className="field">
                            <Label htmlFor="password">
                                {t('auth.new_password')}
                            </Label>
                            <PasswordInput
                                id="password"
                                aria-describedby="password-help"
                                required
                                name="password"
                                autoComplete="new-password"
                                autoFocus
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
                                required
                                name="password_confirmation"
                                autoComplete="new-password"
                                passwordrules={passwordRules}
                                aria-invalid={
                                    errors.password_confirmation
                                        ? true
                                        : undefined
                                }
                            />
                            <InputError
                                message={errors.password_confirmation}
                            />
                        </div>

                        <Button
                            type="submit"
                            size="lg"
                            className="w-full"
                            disabled={processing}
                            data-test="reset-password-button"
                        >
                            {processing && <Spinner />}
                            {t('auth.reset.submit')}
                        </Button>
                    </>
                )}
            </Form>
        </>
    );
}

ResetPassword.layout = {
    back: login(),
    title: 'auth.reset.title',
    description: 'auth.reset.description',
};
