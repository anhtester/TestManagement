import { Button } from '@/components/ui/button';
import { GitLabLogo } from '@/components/service-logo';
import { useT } from '@/lib/i18n';

export const SSO_PROVIDERS = [
    'google',
    'microsoft',
    'github',
    'gitlab',
] as const;

export type SsoProvider = (typeof SSO_PROVIDERS)[number];

/** Logo của nhà cung cấp, đúng màu thương hiệu như nút đăng nhập chuẩn của họ */
export function ProviderLogo({ provider }: { provider: SsoProvider }) {
    if (provider === 'google') {
        return (
            <svg viewBox="0 0 24 24" aria-hidden="true" className="sso-logo">
                <path
                    fill="#4285F4"
                    d="M23.5 12.27c0-.85-.08-1.67-.22-2.45H12v4.63h6.45a5.5 5.5 0 0 1-2.4 3.62v3h3.88c2.27-2.1 3.57-5.18 3.57-8.8z"
                />
                <path
                    fill="#34A853"
                    d="M12 24c3.24 0 5.96-1.07 7.94-2.9l-3.88-3.02c-1.08.72-2.45 1.15-4.06 1.15-3.13 0-5.78-2.11-6.72-4.95H1.27v3.1A12 12 0 0 0 12 24z"
                />
                <path
                    fill="#FBBC05"
                    d="M5.28 14.28a7.2 7.2 0 0 1 0-4.56v-3.1H1.27a12 12 0 0 0 0 10.76z"
                />
                <path
                    fill="#EA4335"
                    d="M12 4.77c1.76 0 3.34.6 4.59 1.8l3.44-3.44A11.5 11.5 0 0 0 12 0 12 12 0 0 0 1.27 6.62l4.01 3.1C6.22 6.88 8.87 4.77 12 4.77z"
                />
            </svg>
        );
    }

    if (provider === 'microsoft') {
        return (
            <svg viewBox="0 0 24 24" aria-hidden="true" className="sso-logo">
                <path fill="#F25022" d="M1 1h10.5v10.5H1z" />
                <path fill="#7FBA00" d="M12.5 1H23v10.5H12.5z" />
                <path fill="#00A4EF" d="M1 12.5h10.5V23H1z" />
                <path fill="#FFB900" d="M12.5 12.5H23V23H12.5z" />
            </svg>
        );
    }

    if (provider === 'gitlab') {
        return <GitLabLogo />;
    }

    return (
        <svg viewBox="0 0 24 24" aria-hidden="true" className="sso-logo">
            <path
                fill="currentColor"
                d="M12 .3a12 12 0 0 0-3.8 23.38c.6.12.83-.26.83-.57v-2.04c-3.34.73-4.04-1.6-4.04-1.6-.55-1.39-1.33-1.76-1.33-1.76-1.09-.74.08-.73.08-.73 1.2.09 1.84 1.24 1.84 1.24 1.07 1.83 2.8 1.3 3.49 1 .1-.78.42-1.3.76-1.6-2.67-.31-5.47-1.34-5.47-5.93 0-1.31.47-2.38 1.24-3.22-.14-.3-.54-1.52.1-3.18 0 0 1-.32 3.3 1.23a11.5 11.5 0 0 1 6 0c2.28-1.55 3.29-1.23 3.29-1.23.64 1.66.24 2.88.12 3.18a4.65 4.65 0 0 1 1.23 3.22c0 4.61-2.8 5.62-5.48 5.92.42.36.81 1.1.81 2.22v3.29c0 .32.21.69.82.57A12 12 0 0 0 12 .3"
            />
        </svg>
    );
}

/**
 * Nút Đăng nhập bằng Google, Microsoft, GitHub, GitLab ở trang đăng nhập. Chỉ hiện nhà cung cấp Admin đã bật; đi thẳng tới server
 * (không qua Inertia) vì trang sẽ chuyển sang nhà cung cấp.
 */
export default function SsoButtons({
    providers,
}: {
    providers: SsoProvider[];
}) {
    const t = useT();

    if (providers.length === 0) {
        return null;
    }

    return (
        <div className="mb-3 grid gap-3" data-tour="sso-login">
            {providers.map((p) => (
                <Button
                    key={p}
                    variant="outline"
                    size="lg"
                    className="w-full"
                    asChild
                >
                    <a href={`/auth/${p}/redirect`} data-test={`sso-${p}`}>
                        <ProviderLogo provider={p} />
                        {t('sso.sign_in_with', {
                            provider: t(`sso.provider.${p}`),
                        })}
                    </a>
                </Button>
            ))}
        </div>
    );
}
