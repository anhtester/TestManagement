import { Form, Head } from '@inertiajs/react';
import { useRef, useState } from 'react';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import type { Props as ManagePasskeysProps } from '@/components/manage-passkeys';
import ManageSso from '@/components/manage-sso';
import type { SsoProps } from '@/components/manage-sso';
import ManagePasskeys from '@/components/manage-passkeys';
import type { Props as ManageTwoFactorProps } from '@/components/manage-two-factor';
import ManageTwoFactor from '@/components/manage-two-factor';
import PasswordGenerator, {
    PasswordStrength,
} from '@/components/password-generator';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useT } from '@/lib/i18n';
import { edit } from '@/routes/security';

// oxfmt-ignore
type Props = {
    passwordRules: string;
} & ManagePasskeysProps &
    ManageTwoFactorProps &
    SsoProps;

export default function Security(props: Props) {
    const t = useT();
    const passwordInput = useRef<HTMLInputElement>(null);
    const currentPasswordInput = useRef<HTMLInputElement>(null);
    const [password, setPassword] = useState('');
    const [confirmation, setConfirmation] = useState('');
    const [visible, setVisible] = useState(false);
    const clear = () => {
        setPassword('');
        setConfirmation('');
        setVisible(false);
    };

    return (
        <>
            <Head title={t('settings.security.title')} />

            <section className="card grid gap-5">
                <Heading
                    variant="small"
                    title={t('settings.security.password_title')}
                    description={t('settings.security.password_description')}
                />

                <Form
                    noValidate
                    {...SecurityController.update.form()}
                    options={{ preserveScroll: true }}
                    resetOnError={['current_password']}
                    resetOnSuccess
                    onSuccess={clear}
                    onError={(errors) => {
                        // chỉ sai mật khẩu hiện tại thì giữ mật khẩu mới vừa tạo, khỏi phải làm lại
                        if (errors.password) {
                            clear();
                            passwordInput.current?.focus();
                        }

                        if (errors.current_password) {
                            currentPasswordInput.current?.focus();
                        }
                    }}
                    className="grid gap-5"
                >
                    {({ errors, processing, recentlySuccessful }) => (
                        <>
                            <div className="field">
                                <Label htmlFor="current_password">
                                    {t('settings.security.current_password')}
                                </Label>
                                <PasswordInput
                                    id="current_password"
                                    required
                                    ref={currentPasswordInput}
                                    name="current_password"
                                    autoComplete="current-password"
                                    aria-invalid={
                                        errors.current_password
                                            ? true
                                            : undefined
                                    }
                                />
                                <InputError message={errors.current_password} />
                            </div>

                            <div className="field">
                                <Label htmlFor="password">
                                    {t('auth.new_password')}
                                </Label>
                                <PasswordInput
                                    id="password"
                                    required
                                    ref={passwordInput}
                                    name="password"
                                    value={password}
                                    onChange={(e) =>
                                        setPassword(e.target.value)
                                    }
                                    visible={visible}
                                    onVisibleChange={setVisible}
                                    autoComplete="new-password"
                                    passwordrules={props.passwordRules}
                                    aria-invalid={
                                        errors.password ? true : undefined
                                    }
                                />
                                <InputError message={errors.password} />
                                <PasswordStrength
                                    value={password}
                                    rules={props.passwordRules}
                                />
                                <PasswordGenerator
                                    value={password}
                                    rules={props.passwordRules}
                                    onGenerate={(value) => {
                                        setPassword(value);
                                        setConfirmation(value);
                                        setVisible(true);
                                    }}
                                />
                            </div>

                            <div className="field">
                                <Label htmlFor="password_confirmation">
                                    {t('auth.password_confirmation')}
                                </Label>
                                <PasswordInput
                                    id="password_confirmation"
                                    required
                                    name="password_confirmation"
                                    value={confirmation}
                                    onChange={(e) =>
                                        setConfirmation(e.target.value)
                                    }
                                    autoComplete="new-password"
                                    passwordrules={props.passwordRules}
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

                            <div className="form-actions">
                                {recentlySuccessful && (
                                    <span className="muted" role="status">
                                        {t('common.saved')}
                                    </span>
                                )}
                                <Button
                                    disabled={processing}
                                    data-test="update-password-button"
                                >
                                    {processing && <Spinner />}
                                    {t('common.save')}
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </section>

            <ManageTwoFactor
                canManageTwoFactor={props.canManageTwoFactor}
                requiresConfirmation={props.requiresConfirmation}
                twoFactorEnabled={props.twoFactorEnabled}
            />

            <ManagePasskeys
                canManagePasskeys={props.canManagePasskeys}
                passkeys={props.passkeys}
            />

            <ManageSso sso={props.sso} />
        </>
    );
}

Security.layout = {
    breadcrumbs: [
        {
            title: 'settings.security.title',
            href: edit(),
        },
    ],
};
