import { Link } from '@inertiajs/react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import {
    Sidebar,
    SidebarContent,
    SidebarHeader,
} from '@/components/ui/sidebar';
import { ACCOUNT_GROUP, useNavGroups } from '@/hooks/use-nav-groups';
import { dashboard } from '@/routes';

export function AppSidebar() {
    // cài đặt tài khoản nằm trong menu ảnh đại diện ở góc phải; Ctrl+K vẫn tìm được
    const navGroups = useNavGroups().filter((g) => g.title !== ACCOUNT_GROUP);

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
        </Sidebar>
    );
}
