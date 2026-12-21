import type { InertiaLinkProps } from '@inertiajs/react';
import { Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { useT } from '@/lib/i18n';

/**
 * Nút Quay lại ở đầu trang con (rule giao-dien): luôn đi lên trang cha `href`, không theo lịch sử trình duyệt.
 * Người dùng chốt 21-12-2026: đang ở project, đi qua vài tab rồi bấm thì phải ra danh sách project.
 * Trang có sẵn trên menu trái (không có trang cha) thì không đặt nút này.
 */
export default function BackButton({
    href,
}: {
    href: NonNullable<InertiaLinkProps['href']>;
}) {
    const t = useT();
    const label = t('common.back');

    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <Button
                    asChild
                    variant="neutral"
                    size="icon"
                    className="flex-none"
                >
                    <Link
                        href={href}
                        aria-label={label}
                        data-test="back-button"
                    >
                        <ArrowLeft />
                    </Link>
                </Button>
            </TooltipTrigger>
            <TooltipContent>{label}</TooltipContent>
        </Tooltip>
    );
}
