import { Breadcrumbs } from '@/components/breadcrumbs';
import CommandPalette from '@/components/command-palette';
import NotificationBell from '@/components/notification-bell';
import LanguageSwitch from '@/components/language-switch';
import ThemeToggle from '@/components/theme-toggle';
import { SidebarTrigger } from '@/components/ui/sidebar';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';

/** Thanh trên cùng theo UI Kit (.topbar): đứng yên khi cuộn; nút thu gọn sidebar, đường dẫn, tìm nhanh, đổi ngôn ngữ + sáng tối. */
export function AppSidebarHeader({
    breadcrumbs = [],
}: {
    breadcrumbs?: BreadcrumbItemType[];
}) {
    return (
        <header className="topbar shrink-0 !flex-nowrap !px-4 md:!px-6">
            <SidebarTrigger />
            <div className="min-w-0 flex-1">
                <Breadcrumbs breadcrumbs={breadcrumbs} />
            </div>
            <div className="flex flex-none items-center gap-2">
                <CommandPalette />
                <NotificationBell />
                <LanguageSwitch />
                <ThemeToggle />
            </div>
        </header>
    );
}
