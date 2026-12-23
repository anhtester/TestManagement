import { Form } from '@inertiajs/react';
import { REGEXP_ONLY_DIGITS } from 'input-otp';
import { Check, Copy, ScanLine } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import AlertError from '@/components/alert-error';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { Spinner } from '@/components/ui/spinner';
import { useClipboard } from '@/hooks/use-clipboard';
import { OTP_MAX_LENGTH } from '@/hooks/use-two-factor-auth';
import { useT } from '@/lib/i18n';
import { confirm } from '@/routes/two-factor';

function TwoFactorSetupStep({
    qrCodeSvg,
    manualSetupKey,
    buttonText,
    onNextStep,
    errors,
}: {
    qrCodeSvg: string | null;
    manualSetupKey: string | null;
    buttonText: string;
    onNextStep: () => void;
    errors: string[];
}) {
    const t = useT();
    const [copiedText, copy] = useClipboard();
    const copied = copiedText === manualSetupKey;
    const CopyIcon = copied ? Check : Copy;

    if (errors?.length) {
        return <AlertError errors={errors} />;
    }

    return (
        <>
            {/* QR luôn trên nền trắng để app quét được ở cả giao diện tối */}
            <div className="mx-auto grid aspect-square w-64 place-items-center rounded-[var(--radius-lg)] border border-[var(--border)] bg-white p-4">
                {qrCodeSvg ? (
                    <div
                        className="size-full [&_svg]:size-full"
                        dangerouslySetInnerHTML={{ __html: qrCodeSvg }}
                    />
                ) : (
                    <Spinner />
                )}
            </div>

            <div
                className="muted flex w-full items-center gap-3"
                role="separator"
            >
                <span className="h-px flex-1 bg-[var(--border)]" />
                <span>{t('settings.two_factor.manual')}</span>
                <span className="h-px flex-1 bg-[var(--border)]" />
            </div>

            <div className="flex w-full items-center gap-2">
                {!manualSetupKey ? (
                    <Spinner />
                ) : (
                    <>
                        <Input
                            type="text"
                            readOnly
                            value={manualSetupKey}
                            aria-label={t('settings.two_factor.setup_key')}
                            className="font-mono"
                        />
                        <Button
                            type="button"
                            variant="neutral"
                            size="icon"
                            onClick={() => copy(manualSetupKey)}
                            aria-label={t(
                                copied ? 'common.copied' : 'common.copy',
                            )}
                        >
                            <CopyIcon />
                        </Button>
                    </>
                )}
            </div>

            <div className="form-actions w-full">
                <Button onClick={onNextStep}>{buttonText}</Button>
            </div>
        </>
    );
}

function TwoFactorVerificationStep({
    onClose,
    onBack,
}: {
    onClose: () => void;
    onBack: () => void;
}) {
    const t = useT();
    const [code, setCode] = useState<string>('');
    const pinInputContainerRef = useRef<HTMLDivElement>(null);

    useEffect(() => {
        setTimeout(() => {
            pinInputContainerRef.current?.querySelector('input')?.focus();
        }, 0);
    }, []);

    return (
        <Form
            noValidate
            {...confirm.form()}
            onSuccess={() => onClose()}
            // mã sai: xoá ô mã và đặt lại con trỏ để gõ lại ngay
            onError={() => {
                setCode('');
                pinInputContainerRef.current?.querySelector('input')?.focus();
            }}
            resetOnError
            resetOnSuccess
            className="w-full"
        >
            {({
                processing,
                errors,
            }: {
                processing: boolean;
                errors?: { confirmTwoFactorAuthentication?: { code?: string } };
            }) => (
                <div ref={pinInputContainerRef} className="grid w-full gap-5">
                    <div className="grid justify-items-center gap-3 py-2">
                        <InputOTP
                            id="otp"
                            name="code"
                            maxLength={OTP_MAX_LENGTH}
                            value={code}
                            onChange={setCode}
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
                        <InputError
                            message={
                                errors?.confirmTwoFactorAuthentication?.code
                            }
                        />
                    </div>

                    <div className="form-actions w-full">
                        <Button
                            type="button"
                            variant="neutral"
                            onClick={onBack}
                            disabled={processing}
                        >
                            {t('common.back')}
                        </Button>
                        <Button
                            variant="success"
                            type="submit"
                            disabled={
                                processing || code.length < OTP_MAX_LENGTH
                            }
                        >
                            {t('common.confirm')}
                        </Button>
                    </div>
                </div>
            )}
        </Form>
    );
}

type Props = {
    isOpen: boolean;
    onClose: () => void;
    requiresConfirmation: boolean;
    twoFactorEnabled: boolean;
    qrCodeSvg: string | null;
    manualSetupKey: string | null;
    clearSetupData: () => void;
    fetchSetupData: () => Promise<void>;
    errors: string[];
};

export default function TwoFactorSetupModal({
    isOpen,
    onClose,
    requiresConfirmation,
    twoFactorEnabled,
    qrCodeSvg,
    manualSetupKey,
    clearSetupData,
    fetchSetupData,
    errors,
}: Props) {
    const t = useT();
    const [showVerificationStep, setShowVerificationStep] =
        useState<boolean>(false);

    const step = twoFactorEnabled
        ? 'enabled'
        : showVerificationStep
          ? 'verify'
          : 'enable';
    const buttonText = t(twoFactorEnabled ? 'common.close' : 'common.continue');

    const resetModalState = useCallback(() => {
        if (twoFactorEnabled) {
            clearSetupData();
        }

        setShowVerificationStep(false);
    }, [clearSetupData, twoFactorEnabled]);

    const handleClose = useCallback(() => {
        resetModalState();
        onClose();
    }, [onClose, resetModalState]);

    const handleModalNextStep = useCallback(() => {
        if (requiresConfirmation) {
            setShowVerificationStep(true);

            return;
        }

        clearSetupData();
        handleClose();
    }, [requiresConfirmation, clearSetupData, handleClose]);

    const fetchSetupDataRef = useRef(fetchSetupData);

    useEffect(() => {
        fetchSetupDataRef.current = fetchSetupData;
    }, [fetchSetupData]);

    useEffect(() => {
        if (isOpen && !qrCodeSvg) {
            void fetchSetupDataRef.current();
        }
    }, [isOpen, qrCodeSvg]);

    return (
        <Dialog open={isOpen} onOpenChange={(open) => !open && handleClose()}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader className="grid justify-items-center px-9 text-center">
                    <span
                        className="stat__icon tone-blue mb-2"
                        aria-hidden="true"
                    >
                        <ScanLine />
                    </span>
                    <DialogTitle>
                        {t(`settings.two_factor.modal.${step}_title`)}
                    </DialogTitle>
                    <DialogDescription className="text-center">
                        {t(`settings.two_factor.modal.${step}_text`)}
                    </DialogDescription>
                </DialogHeader>

                <div className="grid justify-items-center gap-5">
                    {showVerificationStep ? (
                        <TwoFactorVerificationStep
                            onClose={handleClose}
                            onBack={() => setShowVerificationStep(false)}
                        />
                    ) : (
                        <TwoFactorSetupStep
                            qrCodeSvg={qrCodeSvg}
                            manualSetupKey={manualSetupKey}
                            buttonText={buttonText}
                            onNextStep={handleModalNextStep}
                            errors={errors}
                        />
                    )}
                </div>
            </DialogContent>
        </Dialog>
    );
}
