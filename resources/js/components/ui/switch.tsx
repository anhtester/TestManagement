import { cn } from '@/lib/utils';

/** Công tắc theo UI Kit (.switch, role="switch"). Nhãn nằm cạnh, bấm cả hàng đều bật / tắt. */
export function Switch({
    checked,
    onChange,
    label,
    disabled,
    className,
    ...props
}: {
    checked: boolean;
    onChange: (checked: boolean) => void;
    label: React.ReactNode;
    disabled?: boolean;
    className?: string;
} & Omit<React.ComponentProps<'button'>, 'onChange'>) {
    return (
        <button
            type="button"
            role="switch"
            aria-checked={checked}
            disabled={disabled}
            className={cn('switch', className)}
            onClick={() => onChange(!checked)}
            {...props}
        >
            <span className="track" aria-hidden="true">
                <span className="thumb" />
            </span>
            <span>{label}</span>
        </button>
    );
}
