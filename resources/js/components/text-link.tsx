import { Link } from '@inertiajs/react';
import type { ComponentProps } from 'react';
import { cn } from '@/lib/utils';

type Props = ComponentProps<typeof Link>;

/** Link chữ theo UI Kit (.text-link): màu đang chọn, gạch chân khi rê chuột. */
export default function TextLink({
    className = '',
    children,
    ...props
}: Props) {
    return (
        <Link className={cn('text-link', className)} {...props}>
            {children}
        </Link>
    );
}
