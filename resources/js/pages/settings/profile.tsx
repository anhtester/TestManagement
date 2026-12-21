import { Form, Head, Link, usePage } from '@inertiajs/react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import AvatarUpload from '@/components/avatar-upload';
import DeleteUser from '@/components/delete-user';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { formatDate, useLocale, useT } from '@/lib/i18n';
import { edit } from '@/routes/profile';
import { send } from '@/routes/verification';

const BIO_MAX = 500;

/** Nhãn kèm chữ "không bắt buộc" màu phụ */
function OptionalLabel({
    htmlFor,
    children,
}: {
    htmlFor: string;
    children: React.ReactNode;
}) {
    const t = useT();

    return (
        <Label htmlFor={htmlFor}>
            {children}{' '}
            <span className="font-normal text-[var(--muted)]">
                ({t('settings.profile.optional')})
            </span>
        </Label>
    );
}

export default function Profile({
    mustVerifyEmail,
    status,
    twoFactorEnabled,
    avatarMaxKb,
}: {
    mustVerifyEmail: boolean;
    status?: string;
    twoFactorEnabled: boolean;
    avatarMaxKb: number;
}) {
    const t = useT();
    const locale = useLocale();
    const { auth } = usePage().props;
    const user = auth.user;
    const str = (v: unknown) => (typeof v === 'string' ? v : '');

    return (
        <>
            <Head title={t('settings.profile.title')} />

            <AvatarUpload maxKb={avatarMaxKb} />

            <section className="card grid gap-5">
                <Heading
                    variant="small"
                    title={t('settings.profile.info_title')}
                    description={t('settings.profile.info_description')}
                />

                <Form
                    noValidate
                    {...ProfileController.update.form()}
                    options={{ preserveScroll: true }}
                    className="grid gap-5"
                >
                    {({ processing, errors, recentlySuccessful }) => (
                        <>
                            <div className="grid gap-5 xl:grid-cols-2">
                                <div className="field">
                                    <Label htmlFor="name">
                                        {t('auth.name')}
                                    </Label>
                                    <Input
                                        id="name"
                                        defaultValue={user.name}
                                        name="name"
                                        required
                                        autoComplete="name"
                                        placeholder={t('auth.name_placeholder')}
                                        aria-invalid={
                                            errors.name ? true : undefined
                                        }
                                    />
                                    <InputError message={errors.name} />
                                </div>

                                <div className="field">
                                    <Label htmlFor="email">
                                        {t('auth.email')}
                                    </Label>
                                    <Input
                                        id="email"
                                        type="email"
                                        defaultValue={user.email}
                                        name="email"
                                        required
                                        autoComplete="username"
                                        aria-invalid={
                                            errors.email ? true : undefined
                                        }
                                    />
                                    <InputError message={errors.email} />
                                </div>

                                <div className="field">
                                    <OptionalLabel htmlFor="phone">
                                        {t('settings.profile.phone')}
                                    </OptionalLabel>
                                    <Input
                                        id="phone"
                                        type="tel"
                                        name="phone"
                                        defaultValue={str(user.phone)}
                                        autoComplete="tel"
                                        inputMode="tel"
                                        maxLength={30}
                                        placeholder="0901 234 567"
                                        aria-invalid={
                                            errors.phone ? true : undefined
                                        }
                                    />
                                    <InputError message={errors.phone} />
                                </div>

                                <div className="field">
                                    <OptionalLabel htmlFor="job_title">
                                        {t('settings.profile.job_title')}
                                    </OptionalLabel>
                                    <Input
                                        id="job_title"
                                        name="job_title"
                                        defaultValue={str(user.job_title)}
                                        autoComplete="organization-title"
                                        maxLength={100}
                                        placeholder={t(
                                            'settings.profile.job_title_placeholder',
                                        )}
                                        aria-invalid={
                                            errors.job_title ? true : undefined
                                        }
                                    />
                                    <InputError message={errors.job_title} />
                                </div>

                                <div className="field xl:col-span-2">
                                    <OptionalLabel htmlFor="department">
                                        {t('settings.profile.department')}
                                    </OptionalLabel>
                                    <Input
                                        id="department"
                                        name="department"
                                        defaultValue={str(user.department)}
                                        autoComplete="organization"
                                        maxLength={100}
                                        placeholder={t(
                                            'settings.profile.department_placeholder',
                                        )}
                                        aria-invalid={
                                            errors.department ? true : undefined
                                        }
                                    />
                                    <InputError message={errors.department} />
                                </div>

                                <div className="field xl:col-span-2">
                                    <OptionalLabel htmlFor="bio">
                                        {t('settings.profile.bio')}
                                    </OptionalLabel>
                                    <Textarea
                                        id="bio"
                                        name="bio"
                                        defaultValue={str(user.bio)}
                                        maxLength={BIO_MAX}
                                        rows={3}
                                        placeholder={t(
                                            'settings.profile.bio_placeholder',
                                        )}
                                        aria-describedby="bio-help"
                                        aria-invalid={
                                            errors.bio ? true : undefined
                                        }
                                    />
                                    <p id="bio-help" className="help">
                                        {t('settings.profile.bio_help', {
                                            max: BIO_MAX,
                                        })}
                                    </p>
                                    <InputError message={errors.bio} />
                                </div>
                            </div>

                            {mustVerifyEmail &&
                                user.email_verified_at === null && (
                                    <Alert variant="warning">
                                        <AlertDescription>
                                            <span>
                                                {t(
                                                    'settings.profile.unverified',
                                                )}{' '}
                                                <Link
                                                    href={send()}
                                                    as="button"
                                                    className="text-link text-link--inline"
                                                >
                                                    {t(
                                                        'settings.profile.resend',
                                                    )}
                                                </Link>
                                            </span>
                                            {status ===
                                                'verification-link-sent' && (
                                                <span className="block font-semibold">
                                                    {t('auth.verify.sent')}
                                                </span>
                                            )}
                                        </AlertDescription>
                                    </Alert>
                                )}

                            <div className="form-actions">
                                {recentlySuccessful && (
                                    <span className="muted" role="status">
                                        {t('common.saved')}
                                    </span>
                                )}
                                <Button
                                    disabled={processing}
                                    data-test="update-profile-button"
                                >
                                    {processing && <Spinner />}
                                    {t('common.save')}
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </section>

            <section className="card grid gap-5">
                <Heading variant="small" title={t('settings.account.title')} />
                <dl className="grid gap-4 sm:grid-cols-3">
                    <div className="grid content-start gap-1">
                        <dt className="muted">
                            {t('settings.account.joined')}
                        </dt>
                        <dd className="font-semibold">
                            {formatDate(user.created_at, locale)}
                        </dd>
                    </div>
                    <div className="grid content-start justify-items-start gap-1">
                        <dt className="muted">
                            {t('settings.account.email_status')}
                        </dt>
                        <dd>
                            <span
                                className={
                                    user.email_verified_at
                                        ? 'pill pill-teal'
                                        : 'pill pill-amber'
                                }
                            >
                                {t(
                                    user.email_verified_at
                                        ? 'settings.account.verified'
                                        : 'settings.account.unverified',
                                )}
                            </span>
                        </dd>
                    </div>
                    <div className="grid content-start justify-items-start gap-1">
                        <dt className="muted">
                            {t('settings.account.two_factor')}
                        </dt>
                        <dd>
                            <span
                                className={
                                    twoFactorEnabled
                                        ? 'pill pill-teal'
                                        : 'pill pill-no-dot'
                                }
                            >
                                {t(
                                    twoFactorEnabled
                                        ? 'settings.account.on'
                                        : 'settings.account.off',
                                )}
                            </span>
                        </dd>
                    </div>
                </dl>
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
