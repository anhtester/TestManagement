import * as React from 'react';
import { cn } from '@/lib/utils';

/** Ô nhiều dòng theo UI Kit (.textarea). autosize: tự giãn theo nội dung, không thanh cuộn. */
function Textarea({
    className,
    autosize = false,
    onInput,
    ...props
}: React.ComponentProps<'textarea'> & { autosize?: boolean }) {
    const ref = React.useRef<HTMLTextAreaElement>(null);

    const fit = React.useCallback(() => {
        const el = ref.current;

        if (autosize && el) {
            el.style.height = 'auto';
            el.style.height = `${el.scrollHeight + 2}px`;
        }
    }, [autosize]);

    React.useLayoutEffect(fit, [fit, props.value, props.defaultValue]);

    // xoay máy, đổi cỡ cửa sổ: chữ xuống dòng khác đi nên phải đo lại; chỉ theo bề rộng để không tự lặp
    React.useEffect(() => {
        const el = ref.current;

        if (!autosize || !el) {
            return;
        }

        let width = el.clientWidth;
        const observer = new ResizeObserver(() => {
            if (el.clientWidth !== width) {
                width = el.clientWidth;
                fit();
            }
        });
        observer.observe(el);

        return () => observer.disconnect();
    }, [autosize, fit]);

    return (
        <textarea
            ref={ref}
            data-slot="textarea"
            data-autosize={autosize ? '' : undefined}
            className={cn('textarea', className)}
            onInput={(e) => {
                fit();
                onInput?.(e);
            }}
            {...props}
        />
    );
}

export { Textarea };
