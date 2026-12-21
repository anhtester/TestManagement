import { Form } from '@inertiajs/react';
import { Eye, EyeOff, LockKeyhole, RefreshCw } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import AlertError from '@/components/alert-error';
import { Button } from '@/components/ui/button';
import { useT } from '@/lib/i18n';
import { regenerateRecoveryCodes } from '@/routes/two-factor';

type Props = {
    recoveryCodesList: string[];
    fetchRecoveryCodes: () => Promise<void>;
    errors: string[];
};

export default function TwoFactorRecoveryCodes({
    recoveryCodesList,
    fetchRecoveryCodes,
    errors,
}: Props) {
    const t = useT();
    const [codesAreVisible, setCodesAreVisible] = useState<boolean>(false);
    const codesSectionRef = useRef<HTMLDivElement | null>(null);
    const canRegenerateCodes = recoveryCodesList.length > 0 && codesAreVisible;

    const toggleCodesVisibility = useCallback(async () => {
        if (!codesAreVisible && !recoveryCodesList.length) {
            await fetchRecoveryCodes();
        }

        setCodesAreVisible(!codesAreVisible);

        if (!codesAreVisible) {
            setTimeout(() => {
                codesSectionRef.current?.scrollIntoView({
                    behavior: 'smooth',
                    block: 'nearest',
                });
            });
        }
    }, [codesAreVisible, recoveryCodesList.length, fetchRecoveryCodes]);

    useEffect(() => {
        if (!recoveryCodesList.length) {
            void fetchRecoveryCodes();
        }
    }, [recoveryCodesList.length, fetchRecoveryCodes]);

    const ToggleIcon = codesAreVisible ? EyeOff : Eye;

    return (
        <div className="grid w-full gap-4 rounded-[var(--radius-lg)] border border-[var(--border)] p-5">
            <div className="grid gap-1">
                <h4 className="flex items-center gap-2 font-semibold">
                    <LockKeyhole className="size-5" aria-hidden="true" />
                    {t('settings.recovery.title')}
                </h4>
                <p className="muted">{t('settings.recovery.description')}</p>
            </div>

            <div className="form-actions">
                {canRegenerateCodes && (
                    <Form
                        noValidate
                        {...regenerateRecoveryCodes.form()}
                        options={{ preserveScroll: true }}
                        onSuccess={fetchRecoveryCodes}
                    >
                        {({ processing }) => (
                            <Button
                                variant="neutral"
                                type="submit"
                                disabled={processing}
                                aria-describedby="regenerate-warning"
                            >
                                <RefreshCw />
                                {t('settings.recovery.regenerate')}
                            </Button>
                        )}
                    </Form>
                )}
                <Button
                    variant="outline"
                    onClick={toggleCodesVisibility}
                    aria-expanded={codesAreVisible}
                    aria-controls="recovery-codes-section"
                >
                    <ToggleIcon aria-hidden="true" />
                    {t(
                        codesAreVisible
                            ? 'settings.recovery.hide'
                            : 'settings.recovery.view',
                    )}
                </Button>
            </div>

            {codesAreVisible && (
                <div id="recovery-codes-section" className="grid gap-3">
                    {errors?.length ? (
                        <AlertError errors={errors} />
                    ) : (
                        <>
                            <div
                                ref={codesSectionRef}
                                className="grid gap-1 rounded-[var(--radius-md)] bg-[var(--sunken)] p-4 font-mono sm:grid-cols-2"
                                role="list"
                                aria-label={t('settings.recovery.title')}
                            >
                                {recoveryCodesList.length
                                    ? recoveryCodesList.map((code, index) => (
                                          <div
                                              key={index}
                                              role="listitem"
                                              className="select-text"
                                          >
                                              {code}
                                          </div>
                                      ))
                                    : Array.from({ length: 8 }, (_, index) => (
                                          <div
                                              key={index}
                                              className="skeleton h-6"
                                              aria-hidden="true"
                                          />
                                      ))}
                            </div>
                            <p id="regenerate-warning" className="muted">
                                {t('settings.recovery.note')}
                            </p>
                        </>
                    )}
                </div>
            )}
        </div>
    );
}
