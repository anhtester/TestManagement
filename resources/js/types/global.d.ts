import type { Auth } from '@/types/auth';
import type { Locale, Preferences, SidebarPalette } from '@/types/preferences';
import type { LoginLook } from '@/types/ui';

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
            /** Ảnh cho ô vuông (menu thu gọn, thẻ trình duyệt); null = ô dấu tick mặc định */
            logoSquare: string | null;
            /** Hiện tên hệ thống cạnh logo */
            logoName: boolean;
            /** Nền, bố cục trang đăng nhập (Cài đặt chung); null = kiểu đơn giản (trang Cài đặt, Nâng cấp) */
            loginLook: LoginLook | null;
            auth: Auth;
            sidebarOpen: boolean;
            preferences: Preferences;
            locale: Locale;
            locales: Locale[];
            /** Số thông báo chưa đọc */
            unread: number;
            /** Tên, mô tả vai trò Admin tự tạo (roles.<mã>); chữ còn lại ở lib/words.ts */
            roleLabels: Record<string, string>;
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
