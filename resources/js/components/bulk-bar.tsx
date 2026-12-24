import { router } from '@inertiajs/react';
import { ListChecks, X } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { formatNumber, useLocale, useT } from '@/lib/i18n';

/** Số mục tối đa sửa trong một lần, bằng BULK_MAX của server */
const BULK_MAX = 500;

/**
 * Thanh nổi ở đáy màn hình khi đã tích chọn: đang chọn mấy mục, chọn tất cả (mọi trang), các thao tác, bỏ chọn.
 * Trang phải có prop allKeys (Inertia::optional): mã của mọi mục đang lọc.
 */
export default function BulkBar<K extends string | number>({
    label,
    count,
    total,
    onSelectAll,
    onClear,
    children,
}: {
    /** "Đã chọn 10 ticket" */
    label: string;
    count: number;
    /** Số mục của mọi trang đang lọc */
    total: number;
    onSelectAll: (keys: K[]) => void;
    onClear: () => void;
    /** Các nút thao tác (BulkActions) */
    children: ReactNode;
}) {
    const t = useT();
    const locale = useLocale();
    const [busy, setBusy] = useState(false);
    const all = Math.min(total, BULK_MAX);

    if (count === 0) {
        return null;
    }

    return (
        <div
            className="bulkbar"
            role="region"
            aria-label={label}
            data-test="bulk-bar"
        >
            <strong className="bulkbar__count">{label}</strong>
            {count < all && (
                <Button
                    size="sm"
                    variant="neutral"
                    disabled={busy}
                    data-test="bulk-all"
                    onClick={() =>
                        router.reload({
                            only: ['allKeys'],
                            onStart: () => setBusy(true),
                            onSuccess: (page) =>
                                onSelectAll(page.props.allKeys as K[]),
                            onFinish: () => setBusy(false),
                        })
                    }
                >
                    {busy ? <Spinner /> : <ListChecks />}
                    {t(
                        total > BULK_MAX
                            ? 'assets.bulk.select_first'
                            : 'assets.bulk.select_all',
                        { count: formatNumber(all, locale) },
                    )}
                </Button>
            )}
            {children}
            <Button
                size="icon-sm"
                variant="neutral"
                aria-label={t('assets.bulk.clear')}
                data-tip={t('assets.bulk.clear')}
                data-test="bulk-clear"
                onClick={onClear}
            >
                <X />
            </Button>
        </div>
    );
}
