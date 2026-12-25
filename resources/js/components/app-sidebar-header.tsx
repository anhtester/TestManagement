import { Maximize2 } from 'lucide-react';
import { Breadcrumbs } from '@/components/breadcrumbs';
import CommandPalette from '@/components/command-palette';
import NotificationBell from '@/components/notification-bell';
import LanguageSwitch from '@/components/language-switch';
import ThemeToggle from '@/components/theme-toggle';
import { Button } from '@/components/ui/button';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { UserMenu } from '@/components/user-menu';
import { useT } from '@/lib/i18n';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';

/** Thanh trên cùng theo UI Kit (.topbar): đứng yên khi cuộn; nút thu gọn sidebar, đường dẫn, tìm nhanh, đổi ngôn ngữ + sáng tối, tài khoản. */
export function AppSidebarHeader({
    breadcrumbs = [],
    onFullscreen,
}: {
    breadcrumbs?: BreadcrumbItemType[];
    /** Bật toàn màn hình (Shift+Z) */
    onFullscreen?: () => void;
}) {
    const t = useT();

    return (
        <header className="topbar shrink-0 !flex-nowrap !px-4 max-[359px]:!gap-1 max-[359px]:!px-2 md:!px-6">
            <SidebarTrigger />
            <div className="min-w-0 flex-1">
                <Breadcrumbs breadcrumbs={breadcrumbs} />
            </div>
            <div className="flex flex-none items-center gap-2">
                <div data-tour="search" className="flex">
                    <CommandPalette />
                </div>
                <div data-tour="notifications" className="flex">
                    <NotificationBell />
                </div>
                <div
                    data-tour="prefs"
                    className="flex items-center gap-2 max-[479px]:hidden"
                >
                    <LanguageSwitch />
                    <ThemeToggle />
                </div>
                {onFullscreen && (
                    <Button
                        variant="ghost"
                        size="icon"
                        className="hidden md:inline-flex"
                        aria-label={t('nav.fullscreen')}
                        data-tip={`${t('nav.fullscreen')} · Shift+Z`}
                        aria-keyshortcuts="Shift+Z"
                        data-test="fullscreen"
                        onClick={onFullscreen}
                    >
                        <Maximize2 />
                    </Button>
                )}
                <UserMenu />
            </div>
        </header>
    );
}
