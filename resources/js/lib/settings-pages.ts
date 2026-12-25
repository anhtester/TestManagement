import { Bell, KeyRound, Palette, ShieldCheck, UserRound } from 'lucide-react';
import { edit as editAppearance } from '@/routes/appearance';
import { edit } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import type { NavItem } from '@/types';

/** Các trang Cài đặt, dùng cho menu con và Tìm nhanh; title là khoá dịch */
export const settingsPages: NavItem[] = [
    { title: 'settings.nav.profile', href: edit(), icon: UserRound },
    { title: 'settings.nav.security', href: editSecurity(), icon: ShieldCheck },
    {
        title: 'settings.nav.notifications',
        href: '/settings/notifications',
        icon: Bell,
    },
    {
        title: 'settings.nav.tokens',
        href: '/settings/tokens',
        icon: KeyRound,
    },
    { title: 'settings.nav.appearance', href: editAppearance(), icon: Palette },
];
