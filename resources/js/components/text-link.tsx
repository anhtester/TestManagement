import { Link } from '@inertiajs/react';
import type { ComponentProps } from 'react';
import { cn } from '@/lib/utils';

type Props = ComponentProps<typeof Link>;

/** Link nằm trong câu văn (UI Kit .text-link--inline): màu đang chọn, không gạch chân */
export default function TextLink({
    className = '',
    children,
    ...props
}: Props) {
    return (
        <Link
            className={cn('text-link text-link--inline', className)}
            {...props}
        >
            {children}
        </Link>
    );
}
