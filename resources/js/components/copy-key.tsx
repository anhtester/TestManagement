import { Check, Copy } from 'lucide-react';
import type { ReactNode } from 'react';
import { useCopyOnce } from '@/hooks/use-clipboard';
import { useT } from '@/lib/i18n';

/**
 * Mã (TC ID, REQ ID, ticket, lần chạy…) ở đầu trang chi tiết: rê chuột vào mới hiện nút sao chép, bấm thì thành dấu tick
 * kèm tooltip "Đã sao chép" như Jira (người dùng yêu cầu 25-12-2026). Màn cảm ứng không rê chuột được nên nút luôn hiện.
 */
export default function CopyKey({
    value,
    children,
}: {
    value: string;
    /** Thay chip mặc định, ví dụ chip là link */
    children?: ReactNode;
}) {
    const t = useT();
    const [done, copy] = useCopyOnce(value);

    return (
        <span className="copy-key">
            {children ?? (
                <span className="code-chip code-chip--wrap">{value}</span>
            )}
            <button
                type="button"
                className="copy-key__btn"
                data-done={done || undefined}
                data-tip={t(done ? 'common.copied' : 'common.copy')}
                data-tip-live=""
                data-test="copy-key"
                aria-label={`${t('common.copy')} ${value}`}
                onClick={() => void copy()}
            >
                {done ? (
                    <Check aria-hidden="true" />
                ) : (
                    <Copy aria-hidden="true" />
                )}
            </button>
            <span className="sr-only" aria-live="polite">
                {done ? t('common.copied') : ''}
            </span>
        </span>
    );
}
