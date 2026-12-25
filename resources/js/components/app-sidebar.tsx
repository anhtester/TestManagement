import { Link } from '@inertiajs/react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
} from '@/components/ui/sidebar';
import { useNavGroups } from '@/hooks/use-nav-groups';
import { dashboard } from '@/routes';

export function AppSidebar() {
    const navGroups = useNavGroups();

    return (
        <Sidebar collapsible="icon" variant="sidebar">
            <SidebarHeader className="h-[var(--topbar-h)] flex-none justify-center px-3 py-0">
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

            <SidebarFooter className="border-t border-[var(--sb-border)] px-3 py-2">
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
