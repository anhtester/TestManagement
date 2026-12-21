import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useT } from '@/lib/i18n';

/** Đang tải, hoặc tải lỗi kèm nút thử lại */
export default function LoadState({
    failed,
    error,
    onRetry,
}: {
    failed: boolean;
    error: string;
    onRetry: () => void;
}) {
    const t = useT();

    if (failed) {
        return (
            <div className="empty" role="alert">
                <span>{error}</span>
                <Button variant="outline" size="sm" onClick={onRetry}>
                    {t('common.retry')}
                </Button>
            </div>
        );
    }

    return (
        <p className="muted flex items-center gap-2">
            <Spinner />
            {t('common.loading')}
        </p>
    );
}
