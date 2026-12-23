import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/**
 * Con số trong báo cáo: bấm vào mở đúng danh sách tạo ra số đó. Không có href (chưa có danh sách tương ứng) thì là chữ thường.
 * Danh sách phải lọc bằng cùng lớp đếm ở server, để số dòng luôn bằng con số.
 */
export default function NumberLink({
    href,
    children,
    className,
    test,
}: {
    href?: string | null;
    children: ReactNode;
    className?: string;
    test?: string;
}) {
    return href ? (
        <Link
            href={href}
            className={cn('num-link', className)}
            data-test={test}
        >
            {children}
        </Link>
    ) : (
        <span className={className}>{children}</span>
    );
}
