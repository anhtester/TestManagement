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

/** Xem nhanh file chữ đính kèm (log, txt, json…). Nội dung luôn hiện dạng chữ, không bao giờ dựng thành HTML. */
export default function TextPreview({
    file,
    size,
    onClose,
}: {
    file: TicketAttachment;
    size: string;
    onClose: () => void;
}) {
    const t = useT();
    const [raw, setRaw] = useState<string | null>(null);
    const [failed, setFailed] = useState(false);

    useEffect(() => {
        const stop = new AbortController();

        fetch(file.url, { signal: stop.signal })
            .then((r) => (r.ok ? r.text() : Promise.reject(new Error())))
            .then(setRaw)
            .catch(() => !stop.signal.aborted && setFailed(true));

        return () => stop.abort();
    }, [file.url]);

    const shown = raw === null ? null : previewText(file.name, raw);

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="sm:max-w-5xl" data-test="text-preview">
                <DialogTitle className="[overflow-wrap:anywhere]">
                    {file.name}
                </DialogTitle>
                <DialogDescription>
                    {size}
                    {shown?.cut && ` · ${t('attachments.preview_cut')}`}
                </DialogDescription>
                {failed ? (
                    <div className="callout callout-red">
                        {t('attachments.preview_failed')}
                    </div>
                ) : shown === null ? (
                    <Spinner />
                ) : (
                    <CopyBox text={shown.text} language={shown.language} />
                )}
                <DialogFooter className="dialog-foot gap-2">
                    <Button variant="neutral" onClick={onClose}>
                        {t('common.close')}
                    </Button>
                    <DownloadButton href={file.url}>
                        {t('attachments.download')}
                    </DownloadButton>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
