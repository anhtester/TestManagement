import { useFlashToast } from '@/hooks/use-flash-toast';
import { useResolvedTheme } from '@/hooks/use-resolved-theme';
import { useShownLocale } from '@/hooks/use-shown-locale';
import { useWords } from '@/lib/words';
import { XIcon } from 'lucide-react';
import { Toaster as Sonner, type ToasterProps } from 'sonner';

/** Nền nhạt hơn callout: thông báo nổi trên trang, tô đậm thì chói (người dùng yêu cầu 28-12-2026) */
const tint = (color: string) =>
    `color-mix(in srgb, var(${color}) 45%, var(--surface))`;

function Toaster({ ...props }: ToasterProps) {
    const resolvedAppearance = useResolvedTheme();
    const words = useWords(useShownLocale());

    useFlashToast();

    return (
        <Sonner
            theme={resolvedAppearance}
            className="toaster group"
            position="bottom-right"
            // chữ từ 16px (rule giao-dien); Sonner mặc định 13px
            toastOptions={{
                closeButtonAriaLabel: words['common.close'],
                classNames: { toast: '!text-base !gap-3', title: '!text-base', description: '!text-base', closeButton: 'toast-close', actionButton: 'toast-action' },
            }}
            // không phải ai cũng muốn đợi thông báo tự tắt, nhất là khi nó che nút bên dưới
            closeButton
            icons={{ close: <XIcon aria-hidden="true" /> }}
            // màu theo trạng thái, cùng bộ màu callout của UI Kit: nền nhạt + viền + icon đậm, chữ giữ màu thường
            richColors
            style={
                {
                    '--normal-bg': 'var(--surface)',
                    '--normal-text': 'var(--text)',
                    '--normal-border': 'var(--border)',
                    '--success-bg': tint('--pass-bg'),
                    '--success-border': 'color-mix(in srgb, var(--pass) 35%, transparent)',
                    '--success-text': 'var(--text)',
                    '--error-bg': tint('--fail-bg'),
                    '--error-border': 'color-mix(in srgb, var(--fail) 35%, transparent)',
                    '--error-text': 'var(--text)',
                    '--warning-bg': tint('--block-bg'),
                    '--warning-border': 'color-mix(in srgb, var(--block) 35%, transparent)',
                    '--warning-text': 'var(--text)',
                    '--info-bg': tint('--blue-bg'),
                    '--info-border': 'color-mix(in srgb, var(--blue-ink) 30%, transparent)',
                    '--info-text': 'var(--text)',
                } as React.CSSProperties
            }
            {...props}
        />
    );
}

export { Toaster };
