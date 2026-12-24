import { Download } from 'lucide-react';
import type { ComponentProps } from 'react';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useDownload } from '@/hooks/use-download';

/** Nút tải file do server tạo: icon quay từ lúc bấm tới khi file về, hỏng thì báo lỗi */
export default function DownloadButton({
    href,
    variant,
    size,
    children,
    ...props
}: ComponentProps<'a'> &
    Pick<ComponentProps<typeof Button>, 'variant' | 'size'> & {
        href: string;
    }) {
    const { busy, download } = useDownload();

    return (
        <Button variant={variant} size={size} asChild>
            {/* vẫn là link thật để mở tab mới, chép địa chỉ được */}
            <a
                {...props}
                href={href}
                download
                aria-busy={busy}
                aria-disabled={busy}
                onClick={(e) => {
                    if (e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) {
                        return;
                    }

                    e.preventDefault();
                    void download(href);
                }}
            >
                {busy ? <Spinner /> : <Download />}
                {children}
            </a>
        </Button>
    );
}
