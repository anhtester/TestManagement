import { Check, Copy } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useClipboard } from '@/hooks/use-clipboard';
import { useT } from '@/lib/i18n';

/** Chuỗi dài (token, lệnh) kèm nút sao chép */
export default function CopyBox({
    text,
    test,
}: {
    text: string;
    test?: string;
}) {
    const t = useT();
    const [copied, copy] = useClipboard();

    return (
        <div className="grid gap-3">
            <code
                className="block rounded-[var(--radius-md)] border border-[var(--border)] bg-[var(--sunken)] p-3 [overflow-wrap:anywhere] whitespace-pre-wrap"
                data-test={test}
            >
                {text}
            </code>
            <div>
                <Button
                    variant="outline"
                    size="sm"
                    onClick={() => void copy(text)}
                >
                    {copied === text ? <Check /> : <Copy />}
                    {t(copied === text ? 'common.copied' : 'common.copy')}
                </Button>
            </div>
        </div>
    );
}
