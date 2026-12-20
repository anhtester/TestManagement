import type { InertiaLinkProps } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';

export type BreadcrumbItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
};

export type NavItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon?: LucideIcon | null;
    isActive?: boolean;
};

export type NavLink = NavItem & {
    /** Tiền tố đường dẫn: mục vẫn sáng khi ở trang con không có mục riêng (vd '/settings'). */
    match?: string;
};

/** Nhóm menu sidebar. title là khoá dịch (vd 'nav.group.overview'). */
export type NavGroup = {
    title: string;
    items: NavLink[];
};
