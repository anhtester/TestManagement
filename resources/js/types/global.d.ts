import type { Auth } from '@/types/auth';
import type { Locale, Preferences, SidebarPalette } from '@/types/preferences';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            /** Logo Admin tải lên; null = logo mặc định */
            logo: string | null;
            auth: Auth;
            sidebarOpen: boolean;
            preferences: Preferences;
            locale: Locale;
            locales: Locale[];
            /** Số thông báo chưa đọc */
            unread: number;
            /** Bản dịch giao diện của ngôn ngữ đang dùng (lang/{locale}.json) */
            translations: Record<string, string>;
            [key: string]: unknown;
        };
    }
}

declare global {
    interface Window {
        /** Định nghĩa trong resources/views/partials/preferences-boot.blade.php */
        TMPrefs?: {
            apply: (prefs: Preferences) => SidebarPalette | null;
            deriveSidebar: (hex: string) => SidebarPalette;
            contrast: (a: string, b: string) => number;
        };
    }
}
