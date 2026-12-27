import type { InertiaLinkProps } from '@inertiajs/react';
import { useContext } from 'react';
import CodeText from '@/components/code-text';
import BackButton from '@/components/back-button';
import { TourContext, TourHelp } from '@/components/tour/tour';

/**
 * Đầu trang (.page-head của UI Kit) hoặc đầu mục nhỏ (variant small).
 * title / description đã dịch sẵn; action là nút ở bên phải (tối đa một nút chính mỗi màn hình).
 * back: trang cha, có thì hiện nút Quay lại. Trang nằm sẵn trên menu trái thì bỏ trống.
 */
export default function Heading({
    title,
    description,
    variant = 'default',
    action,
    actionTour = 'page-action',
    back,
    help,
}: {
    title: string;
    description?: string;
    variant?: 'default' | 'small';
    action?: React.ReactNode;
    /** Tour giải thích riêng nhóm nút này thay cho câu chung "nút chính của trang" */
    actionTour?: string;
    /** Nút (i) mở lại tour của trang, đứng ngay sau tiêu đề */
    help?: React.ReactNode;
    back?: NonNullable<InertiaLinkProps['href']>;
}) {
    // trang có tour: nút (i) sau tiêu đề mở lại tour (AppLayout cấp qua TourContext)
    const tour = useContext(TourContext);
    const helpButton =
        help ?? (tour ? <TourHelp onClick={tour} page={title} /> : null);

    if (variant === 'small') {
        return (
            <header className="grid gap-1">
                <h3>{title}</h3>
                {description && (
                    <p className="muted">
                        <CodeText text={description} />
                    </p>
                )}
            </header>
        );
    }

    return (
        <header className="page-head mb-6">
            <div className="flex min-w-0 items-start gap-3">
                {back && <BackButton href={back} />}
                <div className="min-w-0" data-tour="page-title">
                    <div className="page-head__title">
                        <h1>{title}</h1>
                        {helpButton}
                    </div>
                    {description && (
                        <p className="page-head__sub">
                            <CodeText text={description} />
                        </p>
                    )}
                </div>
            </div>
            {action && (
                <div
                    data-tour={actionTour}
                    className="flex flex-wrap items-center gap-2"
                >
                    {action}
                </div>
            )}
        </header>
    );
}
