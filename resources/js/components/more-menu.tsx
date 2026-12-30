import { ChevronDown, Ellipsis } from 'lucide-react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Spinner } from '@/components/ui/spinner';
import { useT } from '@/lib/i18n';

/**
 * Menu "⋯" cho thao tác ít dùng, để hàng nút chỉ còn việc chính. Trong là các DropdownMenuItem; thao tác mở hộp thoại thì đặt hộp đó
 * ngoài menu và mở bằng state, vì menu đóng là nội dung của nó mất theo.
 */
export default function MoreMenu({
    test,
    label,
    icon,
    size = 'icon',
    tour,
    busy = false,
    children,
}: {
    test: string;
    /** Có thì nút hiện chữ này thay cho dấu ⋯ */
    label?: string;
    icon?: ReactNode;
    size?: 'icon' | 'icon-sm';
    /** Chỗ tour hướng dẫn trỏ tới */
    tour?: string;
    /** Đang làm việc vừa chọn (tải file): menu đã đóng nên hiện ở chính nút này */
    busy?: boolean;
    children: ReactNode;
}) {
    const t = useT();
    const name = t('common.more_actions');

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                {label ? (
                    <Button variant="ghost" data-test={test} data-tour={tour}>
                        {icon}
                        {label}
                        <ChevronDown />
                    </Button>
                ) : (
                    <Button
                        variant="ghost"
                        size={size}
                        aria-label={name}
                        aria-busy={busy}
                        data-tip={name}
                        data-test={test}
                        data-tour={tour}
                    >
                        {busy ? <Spinner /> : <Ellipsis />}
                    </Button>
                )}
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">{children}</DropdownMenuContent>
        </DropdownMenu>
    );
}
