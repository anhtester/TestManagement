import { usePage } from '@inertiajs/react';
import {
    BellRing,
    Eraser,
    BookOpen,
    Clock,
    DatabaseBackup,
    FolderKanban,
    History,
    KeyRound,
    LayoutGrid,
    Palette,
    Settings,
    ShieldCheck,
    SlidersHorizontal,
    Users,
} from 'lucide-react';
import { dashboard } from '@/routes';
import { edit as editAppearance } from '@/routes/appearance';
import { edit as editProfile } from '@/routes/profile';
import type { NavGroup } from '@/types';

/**
 * Menu chia nhóm như UI Kit (nhãn nhóm in hoa). title là khoá dịch.
 * Các nhóm nghiệp vụ (test case, test run, bug, truy vết) thêm dần theo lộ trình.
 */
const baseGroups: NavGroup[] = [
    {
        title: 'nav.group.overview',
        items: [
            { title: 'nav.dashboard', href: dashboard(), icon: LayoutGrid },
            {
                title: 'nav.projects',
                href: '/projects',
                icon: FolderKanban,
                match: '/projects',
            },
            {
                title: 'nav.guide',
                href: '/guides/api',
                icon: BookOpen,
                match: '/guides',
            },
        ],
    },
];

/** Quản trị hệ thống: chỉ Admin thấy */
const adminGroup: NavGroup = {
    title: 'nav.group.admin',
    items: [
        {
            title: 'nav.general',
            href: '/admin/general',
            icon: SlidersHorizontal,
        },
        { title: 'nav.users', href: '/admin/users', icon: Users },
        { title: 'nav.roles', href: '/admin/roles', icon: ShieldCheck },
        { title: 'nav.audit', href: '/admin/audit', icon: History },
        { title: 'nav.backups', href: '/admin/backups', icon: DatabaseBackup },
        { title: 'nav.cleanup', href: '/admin/cleanup', icon: Eraser },
        { title: 'nav.background', href: '/admin/background', icon: Clock },
        {
            title: 'nav.notify_channels',
            href: '/admin/notifications',
            icon: BellRing,
        },
        { title: 'nav.sso', href: '/admin/sso', icon: KeyRound },
    ],
};

export const ACCOUNT_GROUP = 'nav.group.account';

const accountGroup: NavGroup = {
    title: ACCOUNT_GROUP,
    items: [
        {
            title: 'nav.settings',
            href: editProfile(),
            icon: Settings,
            match: '/settings',
        },
        { title: 'nav.appearance', href: editAppearance(), icon: Palette },
    ],
};

/** Các mục người dùng mở được: Ctrl+K dùng cả, sidebar bỏ nhóm tài khoản */
export function useNavGroups(): NavGroup[] {
    const { auth } = usePage().props;

    return [
        ...baseGroups,
        ...(auth.user?.is_admin ? [adminGroup] : []),
        accountGroup,
    ];
}
