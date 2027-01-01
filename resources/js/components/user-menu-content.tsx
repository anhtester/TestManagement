import { Link, router } from '@inertiajs/react';
import {
    Bell,
    CircleHelp,
    LogOut,
    Palette,
    ShieldCheck,
    UserRound,
} from 'lucide-react';
import LanguageSwitch from '@/components/language-switch';
import ThemeToggle from '@/components/theme-toggle';
import {
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
} from '@/components/ui/dropdown-menu';
import { UserAvatar } from '@/components/user-avatar';
import { useMobileNavigation } from '@/hooks/use-mobile-navigation';
import { useT } from '@/lib/i18n';
import { logout } from '@/routes';
import { edit as editAppearance } from '@/routes/appearance';
import { edit as editNotifications } from '@/routes/notification-settings';
import { edit as editProfile } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import type { User } from '@/types';

/** Các trang cài đặt của tài khoản, cùng thứ tự với menu của trang Cài đặt */
const LINKS = [
    ['settings.nav.profile', editProfile, UserRound],
    ['settings.nav.security', editSecurity, ShieldCheck],
    ['settings.nav.notifications', editNotifications, Bell],
    ['settings.nav.appearance', editAppearance, Palette],
] as const;

type Props = {
    user: User;
};

export function UserMenuContent({ user }: Props) {
    const t = useT();
    const cleanup = useMobileNavigation();

    const handleLogout = () => {
        cleanup();
        router.flushAll();
    };

    return (
        <>
            <DropdownMenuLabel className="user-card">
                <UserAvatar user={user} className="size-12" />
                <span className="grid min-w-0">
                    <strong className="break-words">{user.name}</strong>
                    <span className="[overflow-wrap:anywhere] text-[var(--muted)]">
                        {user.email}
                    </span>
                </span>
            </DropdownMenuLabel>
            <DropdownMenuGroup>
                {LINKS.map(([label, href, Icon]) => (
                    <DropdownMenuItem key={label} asChild>
                        <Link
                            className="w-full cursor-pointer"
                            href={href()}
                            // trang Bảo mật đòi xác nhận mật khẩu trước: tải sẵn là nhận trang hỏi mật khẩu
                            prefetch={href !== editSecurity}
                            onClick={cleanup}
                        >
                            <Icon />
                            {t(label)}
                        </Link>
                    </DropdownMenuItem>
                ))}
            </DropdownMenuGroup>
            {/* thanh trên cùng hẹp (điện thoại, chữ lớn ở cửa sổ hẹp) thì hai nút này nằm ở đây: components.css, .topbar__prefs */}
            <div className="user-prefs">
                <LanguageSwitch />
                <ThemeToggle />
            </div>
            <DropdownMenuSeparator />
            <DropdownMenuGroup>
                {/* xoá trạng thái đã xem: tour hiện lại từ đầu ở từng trang */}
                <DropdownMenuItem
                    className="cursor-pointer"
                    data-test="menu-tour-replay"
                    onSelect={() => {
                        cleanup();
                        router.post('/onboarding', { action: 'reset' });
                    }}
                >
                    <CircleHelp />
                    {t('tour.replay')}
                </DropdownMenuItem>
            </DropdownMenuGroup>
            <DropdownMenuSeparator />
            <DropdownMenuItem asChild variant="destructive">
                <Link
                    className="w-full cursor-pointer"
                    href={logout()}
                    as="button"
                    onClick={handleLogout}
                    data-test="logout-button"
                >
                    <LogOut />
                    {t('auth.logout')}
                </Link>
            </DropdownMenuItem>
        </>
    );
}
