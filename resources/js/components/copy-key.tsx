import { Check, Copy } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import { useClipboard } from '@/hooks/use-clipboard';
import { useT } from '@/lib/i18n';

/** Dấu tick và "Đã sao chép" hiện bao lâu rồi trở lại nút sao chép */
const DONE_MS = 2000;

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
    const [, copy] = useClipboard();
    const [copied, setCopied] = useState<{ value: string } | null>(null);
    const done = copied?.value === value;

    // mỗi lần bấm là một đối tượng mới nên bấm lại thì đếm lại từ đầu
    useEffect(() => {
        if (!copied) {
            return;
        }

        const timer = window.setTimeout(() => setCopied(null), DONE_MS);

        return () => window.clearTimeout(timer);
    }, [copied]);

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
                onClick={async () => {
                    if (await copy(value)) {
                        setCopied({ value });
                    }
                }}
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
