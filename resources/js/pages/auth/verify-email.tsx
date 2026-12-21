import { Form, Head } from '@inertiajs/react';
import TextLink from '@/components/text-link';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useT } from '@/lib/i18n';
import { logout } from '@/routes';
import { send } from '@/routes/verification';

export default function VerifyEmail({ status }: { status?: string }) {
    const t = useT();

    return (
        <>
            <Head title={t('auth.verify.head')} />

            {status === 'verification-link-sent' && (
                <Alert variant="success" className="mb-4">
                    <AlertDescription>{t('auth.verify.sent')}</AlertDescription>
                </Alert>
            )}

            <Form
                noValidate
                {...send.form()}
                className="grid justify-items-center gap-4"
            >
                {({ processing }) => (
                    <>
                        <Button
                            size="lg"
                            className="w-full"
                            disabled={processing}
                        >
                            {processing && <Spinner />}
                            {t('auth.verify.resend')}
                        </Button>

                        <TextLink href={logout()} as="button">
                            {t('auth.logout')}
                        </TextLink>
                    </>
                )}
            </Form>
        </>
    );
}

VerifyEmail.layout = {
    title: 'auth.verify.title',
    description: 'auth.verify.description',
};
