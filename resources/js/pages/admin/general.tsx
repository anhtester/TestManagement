import { Head, router, useForm, usePage } from '@inertiajs/react';
import { ImageUp, Palette, Trash2 } from 'lucide-react';
import { useState } from 'react';
import BrandMark from '@/components/brand-mark';
import ConfirmDialog from '@/components/confirm-dialog';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import type { ComboboxOption } from '@/components/ui/combobox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { usePreferences } from '@/hooks/use-preferences';
import { useT } from '@/lib/i18n';
import { ACCENTS, PRIMARIES, SIDEBAR_PRESETS, sidebarKey } from '@/lib/look';
import type { Preferences } from '@/types/preferences';

type Look = Omit<Preferences, 'per_page' | 'ticket_view'>;

type Props = {
    settings: {
        name: string;
        timezone: string;
        upload_mb: number;
        look: Look;
    };
    timezones: string[];
    maxUploadMb: number;
    /** php.ini của máy chủ; 0 = không giới hạn */
    serverUploadMb: number;
};

const URL = '/admin/general';
const LOGO_TYPES = 'image/png,image/jpeg,image/webp';
const LOOK_KEYS = [
    'lang',
    'theme',
    'primary',
    'accent',
    'sidebar',
    'density',
    'text_size',
    'text_weight',
] as const;

const dot = (color: string) => (
    <span className="color-dot" style={{ background: color }} />
);

/** Logo: lưu ngay khi chọn, tách khỏi form bên dưới */
function Logo() {
    const t = useT();
    const { logo } = usePage().props;
    const [error, setError] = useState<string | undefined>();
    const [busy, setBusy] = useState(false);
    const [removing, setRemoving] = useState(false);

    const upload = (file: File | undefined) => {
        if (!file) {
            return;
        }

        setError(undefined);
        setBusy(true);
        router.post(
            `${URL}/logo`,
            { logo: file },
            {
                forceFormData: true,
                preserveScroll: true,
                onError: (errors) => setError(errors.logo),
                onFinish: () => setBusy(false),
            },
        );
    };

    return (
        <div className="field md:col-span-2">
            <span className="label">{t('admin.general.logo')}</span>
            <div className="flex flex-wrap items-center gap-5">
                <span className="brand">
                    <BrandMark />
                </span>
                <label className="file min-w-[min(100%,280px)] flex-1">
                    <input
                        className="file__input"
                        type="file"
                        accept={LOGO_TYPES}
                        aria-label={t('admin.general.logo')}
                        aria-describedby="logo-meta"
                        aria-invalid={error ? true : undefined}
                        disabled={busy}
                        onChange={(e) => {
                            upload(e.target.files?.[0]);
                            e.target.value = '';
                        }}
                        data-test="logo-input"
                    />
                    <span className="ico ico-accent" aria-hidden="true">
                        {busy ? <Spinner /> : <ImageUp />}
                    </span>
                    <span className="file__body">
                        <span className="file__title">
                            {t('admin.general.logo_pick')}
                        </span>
                        <span className="file__meta" id="logo-meta">
                            {t('admin.general.logo_help')}
                        </span>
                    </span>
                    <span className="btn btn-sm file__btn" aria-hidden="true">
                        {t('settings.avatar.pick_button')}
                    </span>
                </label>
                {logo && (
                    <Button
                        type="button"
                        variant="ghost-danger"
                        onClick={() => setRemoving(true)}
                        data-test="logo-remove"
                    >
                        <Trash2 />
                        {t('admin.general.logo_remove')}
                    </Button>
                )}
            </div>
            <InputError message={error} />
            {removing && (
                <ConfirmDialog
                    title={t('admin.general.logo_remove')}
                    description={t('admin.general.logo_remove_confirm')}
                    confirm={t('admin.general.logo_remove')}
                    onClose={() => setRemoving(false)}
                    onConfirm={() =>
                        router.delete(`${URL}/logo`, {
                            preserveScroll: true,
                            onFinish: () => setRemoving(false),
                        })
                    }
                />
            )}
        </div>
    );
}

/** Quản trị → Cài đặt chung: các mục trước đây chỉ sửa được trong .env */
export default function GeneralSettings({
    settings,
    timezones,
    maxUploadMb,
    serverUploadMb,
}: Props) {
    const t = useT();
    const { preferences } = usePreferences();
    const form = useForm({
        name: settings.name,
        timezone: settings.timezone,
        upload_mb: String(settings.upload_mb),
        ...settings.look,
    });
    const errors = form.errors as Record<string, string | undefined>;
    const named = (
        prefix: string,
        values: readonly string[],
    ): ComboboxOption[] =>
        values.map((value) => ({ value, label: t(`${prefix}.${value}`) }));

    // màu tự chọn không có trong danh sách sẵn thì vẫn phải hiện ra
    const sidebars = [
        ...SIDEBAR_PRESETS,
        ...((SIDEBAR_PRESETS as readonly string[]).includes(form.data.sidebar)
            ? []
            : [form.data.sidebar]),
    ];
    const options: Record<(typeof LOOK_KEYS)[number], ComboboxOption[]> = {
        lang: [
            { value: 'vi', label: 'Tiếng Việt' },
            { value: 'en', label: 'English' },
        ],
        theme: named('preferences.theme', ['light', 'dark', 'system']),
        primary: PRIMARIES.map((p) => ({
            value: p.id,
            label: t(`preferences.primary.${p.id}`),
            icon: dot(p.swatch),
        })),
        accent: ACCENTS.map((a) => ({
            value: a.id,
            label: t(`preferences.accent.${a.id}`),
            icon: dot(a.swatch),
        })),
        sidebar: sidebars.map((id) => {
            const key = sidebarKey(id);

            return {
                value: id,
                label: t(key) === key ? id : t(key),
                icon: id === 'default' ? undefined : dot(id),
            };
        }),
        density: named('preferences.density', [
            'compact',
            'default',
            'comfortable',
        ]),
        text_size: Array.from({ length: 13 }, (_, i) => ({
            value: String(i + 12),
            label: `${i + 12}px`,
        })),
        text_weight: named('preferences.text_weight', [
            'default',
            'medium',
            'light',
        ]),
    };

    return (
        <>
            <Head title={t('nav.general')} />
            <div className="p-4 md:p-6">
                <Heading
                    title={t('nav.general')}
                    description={t('admin.general.description')}
                />
                <form
                    noValidate
                    className="grid gap-5"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.patch(URL, {
                            preserveScroll: true,
                            // tên trên thẻ trình duyệt đọc từ đây (app.tsx)
                            onSuccess: () =>
                                document
                                    .querySelector('meta[name="app-name"]')
                                    ?.setAttribute('content', form.data.name),
                        });
                    }}
                >
                    <section
                        className="card grid gap-5"
                        data-tour="general-brand"
                    >
                        <Heading
                            variant="small"
                            title={t('admin.general.brand')}
                            description={t('admin.general.brand_help')}
                        />
                        <div className="grid gap-5 md:grid-cols-2">
                            <Logo />
                            <div className="field">
                                <Label htmlFor="g-name">
                                    {t('admin.general.name')}
                                </Label>
                                <Input
                                    id="g-name"
                                    required
                                    maxLength={60}
                                    value={form.data.name}
                                    aria-invalid={
                                        errors.name ? true : undefined
                                    }
                                    onChange={(e) =>
                                        form.setData('name', e.target.value)
                                    }
                                />
                                <InputError message={errors.name} />
                            </div>
                        </div>
                    </section>

                    <section
                        className="card grid gap-5"
                        data-tour="general-system"
                    >
                        <Heading
                            variant="small"
                            title={t('admin.general.system')}
                        />
                        <div className="grid gap-5 md:grid-cols-2">
                            <div className="field">
                                <Label htmlFor="g-timezone">
                                    {t('admin.general.timezone')}
                                </Label>
                                <Combobox
                                    id="g-timezone"
                                    searchable
                                    value={form.data.timezone}
                                    options={timezones.map((zone) => ({
                                        value: zone,
                                        label: zone.replaceAll('_', ' '),
                                    }))}
                                    onChange={(zone) =>
                                        form.setData('timezone', zone)
                                    }
                                />
                                <p className="help">
                                    {t('admin.general.timezone_help')}
                                </p>
                                <InputError message={errors.timezone} />
                            </div>
                            <div className="field">
                                <Label htmlFor="g-upload">
                                    {t('admin.general.upload')}
                                </Label>
                                <Input
                                    id="g-upload"
                                    inputMode="numeric"
                                    value={form.data.upload_mb}
                                    aria-describedby="g-upload-help"
                                    aria-invalid={
                                        errors.upload_mb ? true : undefined
                                    }
                                    onChange={(e) =>
                                        form.setData(
                                            'upload_mb',
                                            e.target.value.replace(/\D/g, ''),
                                        )
                                    }
                                />
                                <p id="g-upload-help" className="help">
                                    {t('admin.general.upload_help', {
                                        max: maxUploadMb,
                                    })}{' '}
                                    {serverUploadMb > 0 &&
                                        t('admin.general.upload_server', {
                                            max: serverUploadMb,
                                        })}
                                </p>
                                <InputError message={errors.upload_mb} />
                            </div>
                        </div>
                    </section>

                    <section
                        className="card grid gap-5"
                        data-tour="general-look"
                    >
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <Heading
                                variant="small"
                                title={t('admin.general.look')}
                                description={t('admin.general.look_help')}
                            />
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() =>
                                    form.setData((data) => ({
                                        ...data,
                                        ...(Object.fromEntries(
                                            LOOK_KEYS.map((key) => [
                                                key,
                                                preferences[key],
                                            ]),
                                        ) as Look),
                                    }))
                                }
                                data-test="look-from-mine"
                            >
                                <Palette />
                                {t('admin.general.look_mine')}
                            </Button>
                        </div>
                        <div className="grid gap-5 md:grid-cols-2 xl:grid-cols-4">
                            {LOOK_KEYS.map((key) => (
                                <div className="field" key={key}>
                                    <Label htmlFor={`g-${key}`}>
                                        {t(
                                            `preferences.${key === 'lang' ? 'language' : key}`,
                                        )}
                                    </Label>
                                    <Combobox
                                        id={`g-${key}`}
                                        value={String(form.data[key])}
                                        options={options[key]}
                                        onChange={(value) =>
                                            form.setData((data) => ({
                                                ...data,
                                                [key]:
                                                    key === 'text_size'
                                                        ? Number(value)
                                                        : value,
                                            }))
                                        }
                                    />
                                    <InputError message={errors[key]} />
                                </div>
                            ))}
                        </div>
                    </section>

                    <div className="form-actions">
                        <Button
                            disabled={form.processing}
                            data-test="save-general"
                        >
                            {form.processing && <Spinner />}
                            {t('common.save')}
                        </Button>
                    </div>
                </form>
            </div>
        </>
    );
}

GeneralSettings.layout = {
    breadcrumbs: [{ title: 'nav.general', href: URL }],
};
