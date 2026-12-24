import { createInertiaApp } from '@inertiajs/react';
import TipLayer from '@/components/tip-layer';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { installPreferencesSync } from '@/hooks/use-preferences';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import SettingsLayout from '@/layouts/settings/layout';

/** Tên Admin đặt trên web, không phải tên lúc build */
const appName = () =>
    document.querySelector('meta[name="app-name"]')?.getAttribute('content') ||
    'TestManagement';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName()}` : appName()),
    layout: (name) => {
        switch (true) {
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    strictMode: true,
    withApp(app) {
        return (
            <TooltipProvider delayDuration={0}>
                {app}
                <Toaster />
                <TipLayer />
            </TooltipProvider>
        );
    },
    progress: {
        color: '#1A6FC9', // --sel-1 (xanh dương, màu đang chọn mặc định)
    },
});

// Sáng / tối, màu đang chọn, sidebar, mật độ đã được áp trước khi vẽ trang
// (resources/views/partials/preferences-boot.blade.php).

installPreferencesSync();
