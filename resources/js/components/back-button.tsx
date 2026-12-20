import type { InertiaLinkProps } from '@inertiajs/react';
import { router } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { useT } from '@/lib/i18n';
import { toUrl } from '@/lib/utils';

type NavigationApi = { canGoBack?: boolean };

/**
 * Nút Quay lại ở đầu trang con (rule giao-dien):
 * - có trang trước cùng app trong tab này → quay về đúng trang đó (giữ vị trí cuộn, bộ lọc);
 * - mở thẳng từ link / tab mới → về trang cha `fallback`.
 * Dùng Navigation API (canGoBack chỉ tính trang cùng nguồn); trình duyệt chưa có thì luôn về trang cha.
 */
export default function BackButton({
    fallback,
}: {
    fallback: NonNullable<InertiaLinkProps['href']>;
}) {
    const t = useT();
    const label = t('common.back');

    const goBack = () => {
        const nav = (window as unknown as { navigation?: NavigationApi })
            .navigation;

        if (nav?.canGoBack) {
            window.history.back();

            return;
        }

        router.visit(toUrl(fallback));
    };

    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <Button
                    type="button"
                    variant="neutral"
                    size="icon"
                    className="flex-none"
                    aria-label={label}
                    onClick={goBack}
                    data-test="back-button"
                >
                    <ArrowLeft />
                </Button>
            </TooltipTrigger>
            <TooltipContent>{label}</TooltipContent>
        </Tooltip>
    );
}
