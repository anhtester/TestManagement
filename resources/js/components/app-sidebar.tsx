import { Link } from '@inertiajs/react';
import { LayoutGrid, Palette, Settings } from 'lucide-react';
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
const navGroups: NavGroup[] = [
    {
        title: 'nav.group.overview',
        items: [
            { title: 'nav.dashboard', href: dashboard(), icon: LayoutGrid },
        ],
    },
    {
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
    },
];

export function AppSidebar() {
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
