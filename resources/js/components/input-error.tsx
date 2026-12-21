import { CircleAlert } from 'lucide-react';
import type { HTMLAttributes } from 'react';
import CodeText from '@/components/code-text';
import { cn } from '@/lib/utils';

/** Dòng lỗi dưới ô theo UI Kit (.error-text): icon + chữ đỏ, nằm sát ô. */
export default function InputError({
    message,
    className = '',
    ...props
}: HTMLAttributes<HTMLParagraphElement> & { message?: string }) {
    return message ? (
        <p {...props} role="alert" className={cn('error-text', className)}>
            <CircleAlert className="size-4 flex-none" aria-hidden="true" />
            <span>
                <CodeText text={message} />
            </span>
        </p>
    ) : null;
}
