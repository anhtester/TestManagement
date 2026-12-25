import { Form } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';
import { useRef } from 'react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useT } from '@/lib/i18n';

export default function DeleteUser() {
    const t = useT();
    const passwordInput = useRef<HTMLInputElement>(null);

    return (
        <section className="card grid gap-5">
            <Heading
                variant="small"
                title={t('settings.delete.title')}
                description={t('settings.delete.description')}
            />

            <Alert variant="destructive">
                <TriangleAlert />
                <AlertTitle>{t('settings.delete.warning_title')}</AlertTitle>
                <AlertDescription>
                    {t('settings.delete.warning')}
                </AlertDescription>
            </Alert>

            <Dialog>
                <DialogTrigger asChild>
                    <Button
                        variant="destructive"
                        className="w-fit"
                        data-test="delete-user-button"
                    >
                        {t('settings.delete.title')}
                    </Button>
                </DialogTrigger>
                <DialogContent>
                    <DialogTitle>
                        {t('settings.delete.confirm_title')}
                    </DialogTitle>
                    <DialogDescription>
                        {t('settings.delete.confirm_text')}
                    </DialogDescription>

                    <Form
                        noValidate
                        {...ProfileController.destroy.form()}
                        options={{ preserveScroll: true }}
                        onError={() => passwordInput.current?.focus()}
                        resetOnSuccess
                        className="grid gap-5"
                    >
                        {({ resetAndClearErrors, processing, errors }) => (
                            <>
                                <div className="field">
                                    <Label htmlFor="delete-password">
                                        {t('auth.password')}
                                    </Label>
                                    <PasswordInput
                                        id="delete-password"
                                        required
                                        name="password"
                                        ref={passwordInput}
                                        autoComplete="current-password"
                                        aria-invalid={
                                            errors.password ? true : undefined
                                        }
                                    />
                                    <InputError message={errors.password} />
                                </div>
                                <InputError
                                    message={errors.account}
                                    data-test="delete-account-error"
                                />

                                <DialogFooter className="gap-2">
                                    <DialogClose asChild>
                                        <Button
                                            type="button"
                                            variant="neutral"
                                            onClick={() =>
                                                resetAndClearErrors()
                                            }
                                        >
                                            {t('common.cancel')}
                                        </Button>
                                    </DialogClose>
                                    <Button
                                        type="submit"
                                        variant="destructive"
                                        disabled={processing}
                                        data-test="confirm-delete-user-button"
                                    >
                                        {processing && <Spinner />}
                                        {t('settings.delete.title')}
                                    </Button>
                                </DialogFooter>
                            </>
                        )}
                    </Form>
                </DialogContent>
            </Dialog>
        </section>
    );
}
