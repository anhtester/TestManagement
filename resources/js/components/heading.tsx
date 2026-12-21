import type { InertiaLinkProps } from '@inertiajs/react';
import BackButton from '@/components/back-button';

/**
 * Đầu trang (.page-head của UI Kit) hoặc đầu mục nhỏ (variant small).
 * title / description đã dịch sẵn; action là nút ở bên phải (tối đa một nút chính mỗi màn hình).
 * back: trang cha để nút Quay lại về khi không có trang trước (trang gốc như Tổng quan thì bỏ trống).
 */
export default function Heading({
    title,
    description,
    variant = 'default',
    action,
    back,
}: {
    title: string;
    description?: string;
    variant?: 'default' | 'small';
    action?: React.ReactNode;
    back?: NonNullable<InertiaLinkProps['href']>;
}) {
    if (variant === 'small') {
        return (
            <header className="grid gap-1">
                <h3>{title}</h3>
                {description && <p className="muted">{description}</p>}
            </header>
        );
    }

    return (
        <header className="page-head mb-6">
            <div className="flex min-w-0 items-start gap-3">
                {back && <BackButton fallback={back} />}
                <div className="min-w-0">
                    <div className="page-head__title">
                        <h1>{title}</h1>
                    </div>
                    {description && (
                        <p className="page-head__sub">{description}</p>
                    )}
                </div>
            </div>
            {action}
        </header>
    );
}
