import { Form, Head, Link, usePage } from '@inertiajs/react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import DeleteUser from '@/components/delete-user';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useT } from '@/lib/i18n';
import { edit } from '@/routes/profile';
import { send } from '@/routes/verification';

export default function Profile({
    mustVerifyEmail,
    status,
}: {
    mustVerifyEmail: boolean;
    status?: string;
}) {
    const t = useT();
    const { auth } = usePage().props;

    return (
        <>
            <Head title={t('settings.profile.title')} />

            <section className="card grid gap-5">
                <Heading
                    variant="small"
                    title={t('settings.profile.title')}
                    description={t('settings.profile.description')}
                />

                <Form
                    {...ProfileController.update.form()}
                    options={{ preserveScroll: true }}
                    className="grid gap-5"
                >
                    {({ processing, errors, recentlySuccessful }) => (
                        <>
                            <div className="field">
                                <Label htmlFor="name">{t('auth.name')}</Label>
                                <Input
                                    id="name"
                                    defaultValue={auth.user.name}
                                    name="name"
                                    required
                                    autoComplete="name"
                                    placeholder={t('auth.name_placeholder')}
                                    aria-invalid={errors.name ? true : undefined}
                                />
                                <InputError message={errors.name} />
                            </div>

                            <div className="field">
                                <Label htmlFor="email">{t('auth.email')}</Label>
                                <Input
                                    id="email"
                                    type="email"
                                    defaultValue={auth.user.email}
                                    name="email"
                                    required
                                    autoComplete="username"
                                    aria-invalid={errors.email ? true : undefined}
                                />
                                <InputError message={errors.email} />
                            </div>

                            {mustVerifyEmail && auth.user.email_verified_at === null && (
                                <Alert variant="warning">
                                    <AlertDescription>
                                        <span>
                                            {t('settings.profile.unverified')}{' '}
                                            <Link href={send()} as="button" className="text-link">
                                                {t('settings.profile.resend')}
                                            </Link>
                                        </span>
                                        {status === 'verification-link-sent' && (
                                            <span className="block font-semibold">
                                                {t('auth.verify.sent')}
                                            </span>
                                        )}
                                    </AlertDescription>
                                </Alert>
                            )}

                            <div className="flex flex-wrap items-center gap-4">
                                <Button disabled={processing} data-test="update-profile-button">
                                    {processing && <Spinner />}
                                    {t('common.save')}
                                </Button>
                                {recentlySuccessful && (
                                    <span className="muted" role="status">
                                        {t('common.saved')}
                                    </span>
                                )}
                            </div>
                        </>
                    )}
                </Form>
            </section>

            <DeleteUser />
        </>
    );
}

Profile.layout = {
    breadcrumbs: [
        {
            title: 'settings.profile.title',
            href: edit(),
        },
    ],
};
