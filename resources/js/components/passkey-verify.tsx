import type { UrlMethodPair } from '@inertiajs/core';
import { router } from '@inertiajs/react';
import { usePasskeyVerify } from '@laravel/passkeys/react';
import { KeyRound } from 'lucide-react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useT } from '@/lib/i18n';

type Props = {
    routes?: {
        options: UrlMethodPair;
        submit: UrlMethodPair;
    };
    label?: string;
    loadingLabel?: string;
    separator?: string;
};

/** Đăng nhập / xác nhận bằng passkey. Nút viền (không phải nút chính): nút chính là nút gửi form bên dưới. */
export default function PasskeyVerify({
    routes,
    label,
    loadingLabel,
    separator,
}: Props = {}) {
    const t = useT();
    const { verify, isLoading, error, isSupported } = usePasskeyVerify({
        ...(routes && {
            routes: {
                options: routes.options.url,
                submit: routes.submit.url,
            },
        }),
        onSuccess: (response) => {
            router.visit(response.redirect ?? '/dashboard');
        },
    });

    if (!isSupported) {
        return null;
    }

    return (
        <>
            <div className="field">
                <Button
                    type="button"
                    variant="outline"
                    size="lg"
                    className="w-full"
                    onClick={verify}
                    disabled={isLoading}
                >
                    {isLoading ? <Spinner /> : <KeyRound />}
                    {isLoading
                        ? (loadingLabel ?? t('auth.passkey.loading'))
                        : (label ?? t('auth.passkey.sign_in'))}
                </Button>
                {error && <InputError message={error} />}
            </div>

            <div
                className="muted my-5 flex items-center gap-3"
                role="separator"
            >
                <span className="h-px flex-1 bg-[var(--border)]" />
                <span>{separator ?? t('auth.passkey.or_email')}</span>
                <span className="h-px flex-1 bg-[var(--border)]" />
            </div>
        </>
    );
}
