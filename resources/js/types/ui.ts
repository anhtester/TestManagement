import type { InertiaLinkProps } from '@inertiajs/react';
import type { ReactNode } from 'react';
import type { BreadcrumbItem } from '@/types/navigation';

export type AppLayoutProps = {
    children: ReactNode;
    breadcrumbs?: BreadcrumbItem[];
};

export type AppVariant = 'header' | 'sidebar';

export type FlashToast = {
    type: 'success' | 'info' | 'warning' | 'error';
    message: string;
    /** Vừa xoá: nút Hoàn tác lấy mục ra khỏi thùng rác */
    undo?: { url: string; label: string };
    /** nút mở trang của mục vừa tạo */
    link?: { url: string; label: string };
};

export type AuthLayoutProps = {
    children?: ReactNode;
    name?: string;
    title?: string;
    description?: string;
    /** Trang cha cho nút Quay lại (bỏ trống ở trang gốc như Đăng nhập) */
    back?: NonNullable<InertiaLinkProps['href']>;
    /** Thẻ rộng cho form nhiều phần (trình cài đặt) */
    wide?: boolean;
};
