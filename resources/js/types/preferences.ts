import type { DashboardLayout } from '@/lib/dashboard-layout';

export type Locale = 'vi' | 'en';
export type ThemeMode = 'light' | 'dark' | 'system';
/** Màu nút chính (tokens.css, [data-primary]) */
export type Primary =
    | 'blue'
    | 'cyan'
    | 'teal'
    | 'green'
    | 'amber'
    | 'orange'
    | 'red'
    | 'pink'
    | 'violet'
    | 'indigo'
    | 'emerald';
export type Accent = 'blue' | 'green' | 'teal' | 'indigo' | 'violet';
export type Density = 'compact' | 'default' | 'comfortable';
export type TextWeight = 'default' | 'medium' | 'light';
export type PerPage = 25 | 50 | 100;
export type TicketView = 'board' | 'backlog' | 'list';

/** Cài đặt giao diện của từng người (App\Support\Preferences). */
export type Preferences = {
    lang: Locale;
    theme: ThemeMode;
    primary: Primary;
    accent: Accent;
    /** 'default' hoặc mã màu #RRGGBB */
    sidebar: string;
    density: Density;
    /** Cỡ chữ gốc, px */
    text_size: number;
    /** Độ đậm của nút, menu, nhãn, tiêu đề */
    text_weight: TextWeight;
    /** Số dòng mỗi trang của danh sách */
    per_page: PerPage;
    /** Trang mở ra khi bấm mục Ticket của dự án */
    ticket_view: TicketView;
    /** Bố cục trang Tổng quan (lib/dashboard-layout.ts); null = mặc định */
    dashboard: DashboardLayout | null;
    /** Tuỳ chỉnh cột của từng bảng (hooks/use-columns.ts); chưa chỉnh bảng nào thì là mảng rỗng của PHP */
    columns: Record<string, unknown> | never[];
};

/** Kết quả tính màu sidebar (window.TMPrefs.deriveSidebar, partials/preferences-boot.blade.php). */
export type SidebarPalette = {
    bg: string;
    text: string;
    ratio: number;
    mutedRatio: number;
    activeRatio: number;
    adjusted: boolean;
    onDark: boolean;
};
