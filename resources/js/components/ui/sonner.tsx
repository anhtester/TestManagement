import { useFlashToast } from '@/hooks/use-flash-toast';
import { useResolvedTheme } from '@/hooks/use-resolved-theme';
import { Toaster as Sonner, type ToasterProps } from 'sonner';

function Toaster({ ...props }: ToasterProps) {
    const resolvedAppearance = useResolvedTheme();

    useFlashToast();

    return (
        <Sonner
            theme={resolvedAppearance}
            className="toaster group"
            position="bottom-right"
            style={
                {
                    '--normal-bg': 'var(--surface)',
                    '--normal-text': 'var(--text)',
                    '--normal-border': 'var(--border)',
                } as React.CSSProperties
            }
            {...props}
        />
    );
}

export { Toaster };
