// Credit: https://usehooks-ts.com/
import { useEffect, useState } from 'react';

export type CopiedValue = string | null;
export type CopyFn = (text: string) => Promise<boolean>;
export type UseClipboardReturn = [CopiedValue, CopyFn];

export function useClipboard(): UseClipboardReturn {
    const [copiedText, setCopiedText] = useState<CopiedValue>(null);

    const copy: CopyFn = async (text) => {
        if (!navigator?.clipboard) {
            console.warn('Clipboard not supported');

            return false;
        }

        try {
            await navigator.clipboard.writeText(text);
            setCopiedText(text);

            return true;
        } catch (error) {
            console.warn('Copy failed', error);
            setCopiedText(null);

            return false;
        }
    };

    return [copiedText, copy];
}

/** Dấu tick và "Đã sao chép" hiện bao lâu rồi trở lại nút sao chép */
const DONE_MS = 2000;

/** Cho nút sao chép chỉ có icon: done bật lên một lúc sau khi chép xong rồi tự tắt */
export function useCopyOnce(value: string): [boolean, () => Promise<void>] {
    const [, copy] = useClipboard();
    const [copied, setCopied] = useState<{ value: string } | null>(null);

    // mỗi lần bấm là một đối tượng mới nên bấm lại thì đếm lại từ đầu
    useEffect(() => {
        if (!copied) {
            return;
        }

        const timer = window.setTimeout(() => setCopied(null), DONE_MS);

        return () => window.clearTimeout(timer);
    }, [copied]);

    return [
        copied?.value === value,
        async () => {
            if (await copy(value)) {
                setCopied({ value });
            }
        },
    ];
}
