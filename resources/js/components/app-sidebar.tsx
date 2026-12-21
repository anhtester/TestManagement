import { Link, usePage } from '@inertiajs/react';
import {
    FolderKanban,
    History,
    LayoutGrid,
    Palette,
    Settings,
    ShieldCheck,
    Users,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
} from '@/components/ui/sidebar';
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
        ],
    },
];

/** Quản trị hệ thống: chỉ Admin thấy */
const adminGroup: NavGroup = {
    title: 'nav.group.admin',
    items: [
        { title: 'nav.users', href: '/admin/users', icon: Users },
        { title: 'nav.roles', href: '/admin/roles', icon: ShieldCheck },
        { title: 'nav.audit', href: '/admin/audit', icon: History },
    ],
};

const accountGroup: NavGroup = {
    title: 'nav.group.account',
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

export function AppSidebar() {
    const { auth } = usePage().props;
    const navGroups = [
        ...baseGroups,
        ...(auth.user?.is_admin ? [adminGroup] : []),
        accountGroup,
    ];

    return (
        <Sidebar collapsible="icon" variant="sidebar">
            <SidebarHeader className="px-3 pt-4">
                <Link
                    href={dashboard()}
                    prefetch
                    className="brand text-[var(--sb-text)] no-underline group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:px-0"
                >
                    <AppLogo />
                </Link>
            </SidebarHeader>

            <SidebarContent className="px-1">
                <NavMain groups={navGroups} />
            </SidebarContent>

            <SidebarFooter className="border-t border-[var(--sb-border)] px-3 py-3">
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
