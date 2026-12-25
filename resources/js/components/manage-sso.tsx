import { router } from '@inertiajs/react';
import { useState } from 'react';
import ConfirmDialog from '@/components/confirm-dialog';
import Heading from '@/components/heading';
import { ProviderLogo, SSO_PROVIDERS } from '@/components/sso-buttons';
import type { SsoProvider } from '@/components/sso-buttons';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/audit';
import { useLocale, useT } from '@/lib/i18n';

export type SsoProps = {
    sso: {
        enabled: SsoProvider[];
        linked: {
            provider: SsoProvider;
            email: string | null;
            nickname: string | null;
            created_at: string | null;
            last_login_at: string | null;
        }[];
    };
};

/**
 * Cài đặt → Bảo mật → Đăng nhập bằng Google, Microsoft, GitHub, GitLab: nối, gỡ tài khoản. Hiện nhà cung cấp Admin đang bật, và cả tài
 * khoản đã nối trước khi Admin tắt (để gỡ được).
 */
export default function ManageSso({ sso }: SsoProps) {
    const t = useT();
    const locale = useLocale();
    const [removing, setRemoving] = useState<SsoProvider | null>(null);
    const providers = SSO_PROVIDERS.filter(
        (p) =>
            sso.enabled.includes(p) || sso.linked.some((a) => a.provider === p),
    );

    if (providers.length === 0) {
        return null;
    }

    return (
        <section className="card grid gap-5" data-tour="sso-accounts">
            <Heading
                variant="small"
                title={t('sso.settings.title')}
                description={t('sso.settings.description')}
            />
            <div className="grid gap-3">
                {providers.map((p) => {
                    const account = sso.linked.find((a) => a.provider === p);
                    const name = t(`sso.provider.${p}`);

                    return (
                        <div
                            key={p}
                            className="sso-account"
                            data-test={`sso-account-${p}`}
                        >
                            <ProviderLogo provider={p} />
                            <div className="grid min-w-0 gap-0.5">
                                <strong className="font-semibold">
                                    {name}
                                </strong>
                                <span className="break-words text-[var(--muted)]">
                                    {account
                                        ? [
                                              account.email ?? account.nickname,
                                              account.last_login_at &&
                                                  t('sso.settings.last_used', {
                                                      date: formatDateTime(
                                                          account.last_login_at,
                                                          locale,
                                                      ),
                                                  }),
                                          ]
                                              .filter(Boolean)
                                              .join(' · ')
                                        : t('sso.settings.not_linked')}
                                </span>
                            </div>
                            {account ? (
                                <Button
                                    type="button"
                                    variant="ghost-danger"
                                    size="sm"
                                    data-test={`sso-unlink-${p}`}
                                    onClick={() => setRemoving(p)}
                                >
                                    {t('sso.settings.unlink')}
                                </Button>
                            ) : (
                                <Button variant="outline" size="sm" asChild>
                                    <a
                                        href={`/auth/${p}/redirect`}
                                        data-test={`sso-link-${p}`}
                                    >
                                        {t('sso.settings.link')}
                                    </a>
                                </Button>
                            )}
                        </div>
                    );
                })}
            </div>
            {removing && (
                <ConfirmDialog
                    title={t('sso.settings.unlink_title', {
                        provider: t(`sso.provider.${removing}`),
                    })}
                    description={t('sso.settings.unlink_body', {
                        provider: t(`sso.provider.${removing}`),
                    })}
                    confirm={t('sso.settings.unlink')}
                    onClose={() => setRemoving(null)}
                    onConfirm={() =>
                        router.delete(`/settings/sso/${removing}`, {
                            preserveScroll: true,
                            onSuccess: () => setRemoving(null),
                        })
                    }
                />
            )}
        </section>
    );
}
