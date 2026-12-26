import { createInertiaApp } from '@inertiajs/react';
import TipLayer from '@/components/tip-layer';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { installPreferencesSync } from '@/hooks/use-preferences';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { installBackGuard } from '@/lib/back-guard';
import { installDuplicateGuard } from '@/lib/duplicate-guard';
import { installScrollbars } from '@/lib/scrollbars';
import { loadWords } from '@/lib/words';

/** Tên Admin đặt trên web, không phải tên lúc build */
const appName = () =>
    document.querySelector('meta[name="app-name"]')?.getAttribute('content') ||
    'TestManagement';

// có chữ rồi mới vẽ; tải hỏng cả ba lần thì vẫn mở trang, tải lại là có
await loadWords(document.documentElement.lang === 'en' ? 'en' : 'vi').catch(
    (error: unknown) => console.error(error),
);

installBackGuard();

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
        color: 'var(--sel-1)', // theo màu đang chọn của người dùng
    },
});

// Sáng / tối, màu đang chọn, sidebar, mật độ đã được áp trước khi vẽ trang
// (resources/views/partials/preferences-boot.blade.php).

installPreferencesSync();
installDuplicateGuard();
installScrollbars();
