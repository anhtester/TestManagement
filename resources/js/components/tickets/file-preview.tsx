import { ExternalLink } from 'lucide-react';
import { useEffect, useState } from 'react';
import CopyBox from '@/components/copy-box';
import DownloadButton from '@/components/download-button';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { useT } from '@/lib/i18n';
import { previewText } from '@/lib/text-preview';
import type { TicketAttachment } from '@/types/ticket';

const MAX_BYTES = 1024 * 1024;

/** Phần đầu của log, txt, json, csv… */
function TextContent({ file }: { file: TicketAttachment }) {
    const t = useT();
    const [raw, setRaw] = useState<string | null>(null);
    const [failed, setFailed] = useState(false);

    useEffect(() => {
        const stop = new AbortController();

        fetch(file.url, {
            signal: stop.signal,
            // log có thể tới 100 MB mà chỉ hiện phần đầu: không tải cả file
            headers:
                file.size > MAX_BYTES
                    ? { Range: `bytes=0-${MAX_BYTES - 1}` }
                    : {},
        })
            .then((r) => (r.ok ? r.text() : Promise.reject(new Error())))
            .then(setRaw)
            .catch(() => !stop.signal.aborted && setFailed(true));

        return () => stop.abort();
    }, [file.url, file.size]);

    const shown = raw === null ? null : previewText(file.name, raw);

    if (failed) {
        return (
            <div className="callout callout-red">
                {t('attachments.preview_failed')}
            </div>
        );
    }

    return shown === null ? (
        <Spinner />
    ) : (
        <>
            {shown.cut && (
                <p className="muted">{t('attachments.preview_cut')}</p>
            )}
            <CopyBox text={shown.text} language={shown.language} />
        </>
    );
}

/** Xem nhanh file đính kèm. Log, txt, json luôn hiện dạng chữ; file .html chạy trong khung cách ly, không chạm tới app (HtmlSandbox). */
export default function FilePreview({
    file,
    size,
    onClose,
}: {
    file: TicketAttachment;
    size: string;
    onClose: () => void;
}) {
    const t = useT();
    // khung cao gần hết màn hình cho trang HTML, PDF
    const framed = file.html || file.pdf;

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent
                className={framed ? 'sm:max-w-7xl' : 'sm:max-w-5xl'}
                data-test="file-preview"
                onOpenAutoFocus={(e) => {
                    // con trỏ rơi vào khung thì phím Esc không tới được hộp thoại
                    if (framed) {
                        e.preventDefault();
                        (e.currentTarget as HTMLElement).focus();
                    }
                }}
            >
                {/* dung lượng nằm cùng dòng với tên, nhường chỗ cho nội dung */}
                <div className="flex flex-wrap items-baseline gap-x-3 pr-10">
                    <DialogTitle>{file.name}</DialogTitle>
                    <DialogDescription className="whitespace-nowrap">
                        {size}
                    </DialogDescription>
                </div>
                {framed ? (
                    <iframe
                        src={file.url}
                        title={file.name}
                        // PDF: trình đọc của Chrome không chạy trong khung sandbox; máy chủ chỉ trả đúng loại PDF
                        sandbox={
                            file.html
                                ? 'allow-scripts allow-popups allow-downloads'
                                : undefined
                        }
                        referrerPolicy="no-referrer"
                        className="h-[calc(100svh-13rem)] min-h-80 w-full rounded-[var(--radius)] border border-[var(--border)] bg-white"
                    />
                ) : (
                    <TextContent file={file} />
                )}
                <DialogFooter className="dialog-foot gap-2">
                    <Button variant="neutral" onClick={onClose}>
                        {t('common.close')}
                    </Button>
                    {framed && (
                        <Button variant="outline" asChild>
                            <a
                                href={file.url}
                                target="_blank"
                                rel="noopener noreferrer"
                            >
                                <ExternalLink />
                                {t('attachments.new_tab')}
                            </a>
                        </Button>
                    )}
                    <DownloadButton href={`${file.url}&download=1`}>
                        {t('attachments.download')}
                    </DownloadButton>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
