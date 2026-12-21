import { Form, Head, setLayoutProps } from '@inertiajs/react';
import { REGEXP_ONLY_DIGITS } from 'input-otp';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { OTP_MAX_LENGTH } from '@/hooks/use-two-factor-auth';
import { useT } from '@/lib/i18n';
import { login } from '@/routes';
import { store } from '@/routes/two-factor/login';

export default function TwoFactorChallenge() {
    const t = useT();
    const [showRecoveryInput, setShowRecoveryInput] = useState<boolean>(false);
    const [code, setCode] = useState<string>('');

    // title / description là khoá dịch, AuthLayout dịch theo ngôn ngữ hiện tại
    setLayoutProps(
        showRecoveryInput
            ? {
                  back: login(),
                  title: 'auth.two_factor.recovery_title',
                  description: 'auth.two_factor.recovery_description',
              }
            : {
                  back: login(),
                  title: 'auth.two_factor.code_title',
                  description: 'auth.two_factor.code_description',
              },
    );

    const toggleRecoveryMode = (clearErrors: () => void): void => {
        setShowRecoveryInput(!showRecoveryInput);
        clearErrors();
        setCode('');
    };

    return (
        <>
            <Head title={t('auth.two_factor.head')} />

            <Form
                noValidate
                {...store.form()}
                className="grid gap-5"
                resetOnError
                resetOnSuccess={!showRecoveryInput}
                // mã sai: xoá ô mã để gõ lại ngay
                onError={() => setCode('')}
            >
                {({ errors, processing, clearErrors }) => (
                    <>
                        {showRecoveryInput ? (
                            <div className="field">
                                <Input
                                    name="recovery_code"
                                    type="text"
                                    aria-label={t(
                                        'auth.two_factor.recovery_placeholder',
                                    )}
                                    placeholder={t(
                                        'auth.two_factor.recovery_placeholder',
                                    )}
                                    autoFocus
                                    required
                                />
                                <InputError message={errors.recovery_code} />
                            </div>
                        ) : (
                            <div className="grid justify-items-center gap-3">
                                <InputOTP
                                    name="code"
                                    maxLength={OTP_MAX_LENGTH}
                                    value={code}
                                    onChange={(value) => setCode(value)}
                                    disabled={processing}
                                    pattern={REGEXP_ONLY_DIGITS}
                                    autoFocus
                                >
                                    <InputOTPGroup>
                                        {Array.from(
                                            { length: OTP_MAX_LENGTH },
                                            (_, index) => (
                                                <InputOTPSlot
                                                    key={index}
                                                    index={index}
                                                />
                                            ),
                                        )}
                                    </InputOTPGroup>
                                </InputOTP>
                                <InputError message={errors.code} />
                            </div>
                        )}

                        <Button
                            type="submit"
                            size="lg"
                            className="w-full"
                            disabled={processing}
                        >
                            {t('auth.two_factor.continue')}
                        </Button>

                        <p className="muted text-center">
                            {t('auth.two_factor.or')}{' '}
                            <button
                                type="button"
                                className="btn btn-link"
                                onClick={() => toggleRecoveryMode(clearErrors)}
                            >
                                {t(
                                    showRecoveryInput
                                        ? 'auth.two_factor.use_code'
                                        : 'auth.two_factor.use_recovery',
                                )}
                            </button>
                        </p>
                    </>
                )}
            </Form>
        </>
    );
}
