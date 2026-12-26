import { Head, router, useForm } from '@inertiajs/react';
import { Info } from 'lucide-react';
import { useState } from 'react';
import CodeText from '@/components/code-text';
import ConfirmDialog from '@/components/confirm-dialog';
import CopyBox from '@/components/copy-box';
import ExternalLink from '@/components/external-link';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import RecaptchaSettings from '@/components/recaptcha-settings';
import type { RecaptchaConfig } from '@/components/recaptcha-settings';
import { ProviderLogo, SSO_PROVIDERS } from '@/components/sso-buttons';
import type { SsoProvider } from '@/components/sso-buttons';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { useT } from '@/lib/i18n';

type Provider = {
    on: boolean;
    client_id: string | null;
    secret_hint: string | null;
    callback: string;
    linked: number;
    /** Chỉ GitLab: máy chủ tự dựng */
    host?: string | null;
    /** Chỉ Microsoft: tổ chức được vào */
    tenant?: string | null;
};

type Props = {
    providers: Record<SsoProvider, Provider>;
    domains: string;
    recaptcha: RecaptchaConfig;
};

const URL = '/admin/sso';
// nơi tạo OAuth app của từng nhà cung cấp
const LINKS: Record<SsoProvider, string> = {
    google: 'https://console.cloud.google.com/apis/credentials',
    microsoft:
        'https://entra.microsoft.com/#view/Microsoft_AAD_RegisteredApps/ApplicationsListBlade',
    github: 'https://github.com/settings/developers',
    gitlab: 'https://gitlab.com/-/user_settings/applications',
};
const LINK_TEXT: Record<SsoProvider, string> = {
    google: 'link.google_console',
    microsoft: 'link.microsoft_entra',
    github: 'link.github_oauth',
    gitlab: 'link.gitlab_oauth',
};

function values({ providers, domains }: Pick<Props, 'providers' | 'domains'>) {
    const of = (p: SsoProvider) => ({
        on: providers[p].on,
        client_id: providers[p].client_id ?? '',
        secret: '',
    });

    return {
        google: of('google'),
        microsoft: {
            ...of('microsoft'),
            tenant: providers.microsoft.tenant ?? '',
        },
        github: of('github'),
        gitlab: { ...of('gitlab'), host: providers.gitlab.host ?? '' },
        domains,
    };
}

/** Quản trị → Đăng nhập Google / GitHub: bật / tắt riêng từng nhà cung cấp, nhập khoá OAuth */
export default function SsoSettings({ providers, domains, recaptcha }: Props) {
    const t = useT();
    const form = useForm(values({ providers, domains }));
    const [forget, setForget] = useState<SsoProvider | null>(null);
    const errors = form.errors as Record<string, string | undefined>;
    const set = (
        p: SsoProvider,
        key: 'on' | 'client_id' | 'secret' | 'host' | 'tenant',
        value: boolean | string,
    ) => form.setData(p, { ...form.data[p], [key]: value });

    return (
        <>
            <Head title={t('nav.sso')} />
            <div className="p-4 md:p-6">
                <Heading
                    title={t('nav.sso')}
                    description={t('sso.admin.description')}
                />
                <form
                    noValidate
                    className="grid gap-5"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.put(URL, {
                            preserveScroll: true,
                            onSuccess: () =>
                                form.setData({
                                    ...form.data,
                                    google: { ...form.data.google, secret: '' },
                                    microsoft: {
                                        ...form.data.microsoft,
                                        secret: '',
                                    },
                                    github: { ...form.data.github, secret: '' },
                                    gitlab: { ...form.data.gitlab, secret: '' },
                                }),
                        });
                    }}
                >
                    <div className="callout callout-blue">
                        <Info className="i" aria-hidden="true" />
                        <span>{t('sso.admin.help')}</span>
                    </div>

                    {SSO_PROVIDERS.map((p) => {
                        const cfg = providers[p];
                        const name = t(`sso.provider.${p}`);

                        return (
                            <section
                                key={p}
                                className="card sso-provider"
                                data-tour={`sso-${p}`}
                                data-test={`admin-sso-${p}`}
                            >
                                <div className="notify-channel__head">
                                    <ProviderLogo provider={p} />
                                    <h2 className="text-xl">{name}</h2>
                                    {cfg.on && (
                                        <span className="pill pill-green">
                                            {t('sso.admin.active')}
                                        </span>
                                    )}
                                </div>
                                <Switch
                                    checked={form.data[p].on}
                                    data-test={`switch-${p}`}
                                    label={t('sso.admin.switch', {
                                        provider: name,
                                    })}
                                    onChange={(on) => set(p, 'on', on)}
                                />
                                <div className="grid max-w-2xl gap-2">
                                    <Label>{t('sso.admin.callback')}</Label>
                                    <CopyBox
                                        text={cfg.callback}
                                        test={`callback-${p}`}
                                    />
                                    <span className="help">
                                        <CodeText
                                            text={t(`sso.admin.${p}_help`)}
                                        />{' '}
                                        <ExternalLink
                                            href={
                                                p === 'gitlab' && cfg.host
                                                    ? `${cfg.host}/-/user_settings/applications`
                                                    : LINKS[p]
                                            }
                                            test={`link-${p}`}
                                        >
                                            {t(LINK_TEXT[p])}
                                        </ExternalLink>
                                    </span>
                                </div>
                                {p === 'microsoft' && (
                                    <div className="grid max-w-2xl gap-2">
                                        <Label htmlFor="microsoft-tenant">
                                            {t('sso.admin.tenant')}
                                        </Label>
                                        <Input
                                            id="microsoft-tenant"
                                            autoComplete="off"
                                            spellCheck={false}
                                            value={form.data.microsoft.tenant}
                                            data-test="microsoft-tenant"
                                            aria-invalid={
                                                errors['microsoft.tenant']
                                                    ? true
                                                    : undefined
                                            }
                                            onChange={(e) =>
                                                set(p, 'tenant', e.target.value)
                                            }
                                        />
                                        <span className="help">
                                            <CodeText
                                                text={t(
                                                    'sso.admin.tenant_help',
                                                )}
                                            />
                                        </span>
                                        <InputError
                                            message={errors['microsoft.tenant']}
                                        />
                                    </div>
                                )}
                                {p === 'gitlab' && (
                                    <div className="grid max-w-2xl gap-2">
                                        <Label htmlFor="gitlab-host">
                                            {t('sso.admin.host')}
                                        </Label>
                                        <Input
                                            id="gitlab-host"
                                            autoComplete="off"
                                            spellCheck={false}
                                            placeholder="https://gitlab.com"
                                            value={form.data.gitlab.host}
                                            aria-invalid={
                                                errors['gitlab.host']
                                                    ? true
                                                    : undefined
                                            }
                                            onChange={(e) =>
                                                set(p, 'host', e.target.value)
                                            }
                                        />
                                        <span className="help">
                                            <CodeText
                                                text={t('sso.admin.host_help')}
                                            />
                                        </span>
                                        <InputError
                                            message={errors['gitlab.host']}
                                        />
                                    </div>
                                )}
                                <div className="grid max-w-2xl gap-2">
                                    <Label htmlFor={`${p}-client-id`}>
                                        {t('sso.admin.client_id')}
                                    </Label>
                                    <Textarea
                                        autosize
                                        rows={1}
                                        id={`${p}-client-id`}
                                        autoComplete="off"
                                        spellCheck={false}
                                        value={form.data[p].client_id}
                                        data-test={`${p}-client-id`}
                                        onChange={(e) =>
                                            set(p, 'client_id', e.target.value)
                                        }
                                    />
                                    <InputError
                                        message={errors[`${p}.client_id`]}
                                    />
                                </div>
                                <div className="grid max-w-2xl gap-2">
                                    <Label htmlFor={`${p}-secret`}>
                                        {t('sso.admin.secret')}
                                    </Label>
                                    <PasswordInput
                                        id={`${p}-secret`}
                                        autoComplete="off"
                                        spellCheck={false}
                                        value={form.data[p].secret}
                                        data-test={`${p}-secret`}
                                        onChange={(e) =>
                                            set(p, 'secret', e.target.value)
                                        }
                                    />
                                    <span className="help">
                                        {cfg.secret_hint
                                            ? t('sso.admin.secret_keep', {
                                                  hint: cfg.secret_hint,
                                              })
                                            : t('sso.admin.secret_help')}
                                    </span>
                                    <InputError
                                        message={errors[`${p}.secret`]}
                                    />
                                </div>
                                <div className="flex flex-wrap items-center justify-between gap-3">
                                    <span className="text-[var(--muted)]">
                                        {t('sso.admin.linked_users', {
                                            count: String(cfg.linked),
                                        })}
                                    </span>
                                    {(cfg.client_id || cfg.secret_hint) && (
                                        <Button
                                            type="button"
                                            variant="ghost-danger"
                                            size="sm"
                                            data-test={`forget-${p}`}
                                            onClick={() => setForget(p)}
                                        >
                                            {t('sso.admin.forget')}
                                        </Button>
                                    )}
                                </div>
                            </section>
                        );
                    })}

                    <section
                        className="card grid gap-3"
                        data-tour="sso-domains"
                    >
                        <Label htmlFor="sso-domains">
                            {t('sso.admin.domains')}
                        </Label>
                        <Input
                            id="sso-domains"
                            className="max-w-2xl"
                            autoComplete="off"
                            spellCheck={false}
                            value={form.data.domains}
                            data-test="sso-domains"
                            onChange={(e) =>
                                form.setData('domains', e.target.value)
                            }
                        />
                        <span className="help">
                            <CodeText text={t('sso.admin.domains_help')} />
                        </span>
                        <InputError message={form.errors.domains} />
                    </section>

                    <div className="form-actions">
                        <Button
                            disabled={form.processing || !form.isDirty}
                            data-test="save-sso"
                        >
                            {form.processing && <Spinner />}
                            {t('common.save')}
                        </Button>
                    </div>
                </form>
                <RecaptchaSettings config={recaptcha} />
            </div>
            {forget && (
                <ConfirmDialog
                    title={t('sso.admin.forget_title', {
                        provider: t(`sso.provider.${forget}`),
                    })}
                    description={t('sso.admin.forget_body', {
                        provider: t(`sso.provider.${forget}`),
                    })}
                    confirm={t('sso.admin.forget')}
                    onClose={() => setForget(null)}
                    onConfirm={() =>
                        router.delete(`${URL}/${forget}`, {
                            preserveScroll: true,
                            // form theo dữ liệu mới, không lưu lại khoá vừa xoá
                            onSuccess: (page) => {
                                const next = values(
                                    page.props as unknown as Props,
                                );
                                form.setDefaults(next);
                                form.setData(next);
                                setForget(null);
                            },
                        })
                    }
                />
            )}
        </>
    );
}

SsoSettings.layout = {
    breadcrumbs: [{ title: 'nav.sso', href: URL }],
};
