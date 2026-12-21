import { Head, useForm } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Spinner } from '@/components/ui/spinner';
import { useT } from '@/lib/i18n';

/** Chọn loại thông báo muốn nhận trong app, theo trang Thông báo của AnhTester LMS */
export default function NotificationSettings({
    kinds,
    enabled,
}: {
    kinds: string[];
    enabled: string[];
}) {
    const t = useT();
    const { data, setData, put, processing, isDirty } = useForm({ enabled });
    const all = data.enabled.length === kinds.length;
    const some = data.enabled.length > 0 && !all;

    return (
        <>
            <Head title={t('settings.nav.notifications')} />
            <form
                noValidate
                className="card grid gap-5"
                onSubmit={(e) => {
                    e.preventDefault();
                    put('/settings/notifications', { preserveScroll: true });
                }}
            >
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <Heading
                        variant="small"
                        title={t('settings.notifications.title')}
                        description={t('settings.notifications.description')}
                    />
                    <label className="check font-semibold">
                        <Checkbox
                            checked={some ? 'indeterminate' : all}
                            data-test="all-notifications"
                            onCheckedChange={() =>
                                setData('enabled', all ? [] : kinds)
                            }
                        />
                        <span>{t('settings.notifications.all')}</span>
                    </label>
                </div>
                <div className="grid gap-3">
                    {kinds.map((kind) => (
                        <label key={kind} className="check-card">
                            <Checkbox
                                checked={data.enabled.includes(kind)}
                                data-test={`notify-${kind}`}
                                aria-describedby={`notify-${kind}-help`}
                                onCheckedChange={(on) =>
                                    setData(
                                        'enabled',
                                        on === true
                                            ? [...data.enabled, kind]
                                            : data.enabled.filter(
                                                  (k) => k !== kind,
                                              ),
                                    )
                                }
                            />
                            <span className="grid gap-0.5">
                                <strong className="font-semibold">
                                    {t(`settings.notifications.${kind}`)}
                                </strong>
                                <span
                                    id={`notify-${kind}-help`}
                                    className="text-[var(--muted)]"
                                >
                                    {t(`settings.notifications.${kind}_help`)}
                                </span>
                            </span>
                        </label>
                    ))}
                </div>
                <div className="form-actions">
                    <Button
                        disabled={processing || !isDirty}
                        data-test="save-notifications"
                    >
                        {processing && <Spinner />}
                        {t('common.save')}
                    </Button>
                </div>
            </form>
        </>
    );
}

NotificationSettings.layout = {
    breadcrumbs: [
        {
            title: 'settings.nav.notifications',
            href: '/settings/notifications',
        },
    ],
};
