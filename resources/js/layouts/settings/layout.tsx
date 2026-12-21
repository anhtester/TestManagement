import { Link } from '@inertiajs/react';
import { Bell, Palette, ShieldCheck, UserRound } from 'lucide-react';
import type { PropsWithChildren } from 'react';
import Heading from '@/components/heading';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useT } from '@/lib/i18n';
import { cn, toUrl } from '@/lib/utils';
import { edit as editAppearance } from '@/routes/appearance';
import { edit } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import type { NavItem } from '@/types';

/** title là khoá dịch */
const sidebarNavItems: NavItem[] = [
    { title: 'settings.nav.profile', href: edit(), icon: UserRound },
    { title: 'settings.nav.security', href: editSecurity(), icon: ShieldCheck },
    {
        title: 'settings.nav.notifications',
        href: '/settings/notifications',
        icon: Bell,
    },
    { title: 'settings.nav.appearance', href: editAppearance(), icon: Palette },
];

/**
 * Khung trang Cài đặt: menu con bên trái (dọc trên màn rộng, ngang trên điện thoại),
 * nội dung bên phải trong các thẻ (mỗi khối một .card).
 */
export default function SettingsLayout({ children }: PropsWithChildren) {
    const t = useT();
    const { isCurrentOrParentUrl } = useCurrentUrl();

    return (
        <div className="p-4 md:p-6">
            <Heading
                title={t('settings.title')}
                description={t('settings.description')}
            />

            <div className="flex flex-col gap-6 lg:flex-row lg:items-start">
                <nav
                    className="flex flex-wrap gap-1 lg:w-60 lg:flex-none lg:flex-col"
                    aria-label={t('settings.title')}
                >
                    {sidebarNavItems.map((item) => {
                        const active = isCurrentOrParentUrl(item.href);

                        return (
                            <Link
                                key={toUrl(item.href)}
                                href={item.href}
                                aria-current={active ? 'page' : undefined}
                                className={cn(
                                    'btn btn-ghost justify-start',
                                    active &&
                                        '!bg-[var(--accent-bg)] font-semibold !text-[var(--accent)]',
                                )}
                            >
                                {item.icon && <item.icon />}
                                {t(item.title)}
                            </Link>
                        );
                    })}
                </nav>

                <div className="grid min-w-0 flex-1 gap-6 lg:max-w-4xl">
                    {children}
                </div>
            </div>
        </div>
    );
}
