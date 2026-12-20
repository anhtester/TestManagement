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
            // chữ từ 16px (rule giao-dien); Sonner mặc định 13px
            toastOptions={{ classNames: { toast: '!text-base !gap-3', title: '!text-base', description: '!text-base' } }}
            // màu theo trạng thái, cùng bộ màu callout của UI Kit: nền nhạt + viền + icon đậm, chữ giữ màu thường
            richColors
            style={
                {
                    '--normal-bg': 'var(--surface)',
                    '--normal-text': 'var(--text)',
                    '--normal-border': 'var(--border)',
                    '--success-bg': 'var(--pass-bg)',
                    '--success-border': 'color-mix(in srgb, var(--pass) 35%, transparent)',
                    '--success-text': 'var(--text)',
                    '--error-bg': 'var(--fail-bg)',
                    '--error-border': 'color-mix(in srgb, var(--fail) 35%, transparent)',
                    '--error-text': 'var(--text)',
                    '--warning-bg': 'var(--block-bg)',
                    '--warning-border': 'color-mix(in srgb, var(--block) 35%, transparent)',
                    '--warning-text': 'var(--text)',
                    '--info-bg': 'var(--blue-bg)',
                    '--info-border': 'color-mix(in srgb, var(--blue-ink) 30%, transparent)',
                    '--info-text': 'var(--text)',
                } as React.CSSProperties
            }
            {...props}
        />
    );
}

export { Toaster };
