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

/** Nền và bố cục trang đăng nhập (App\Settings\GeneralSettings::login) */
export type LoginLook = {
    background: 'default' | 'brand' | 'image';
    layout: 'center' | 'split';
    /** Câu giới thiệu ở bố cục chia đôi */
    text: string;
    image: string | null;
    /** Ảnh cho khung đứng của bố cục chia đôi; ảnh tải lên thì trùng image */
    image_split: string | null;
    /** Hình vốn đã tối: chế độ tối không phủ tối thêm */
    image_dark: boolean;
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
    /** Khung xem trước ở Cài đặt chung: vẽ theo lựa chọn chưa lưu, không tính là nội dung trang */
    preview?: LoginLook;
};
