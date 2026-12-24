import { useRef, useState } from 'react';
import { toast } from 'sonner';
import { saveFile } from '@/lib/download';
import { useT } from '@/lib/i18n';

/** File nhỏ về gần như tức thì: giữ icon quay đủ lâu để người bấm kịp thấy */
const MIN_BUSY = 600;

/** Tải file có trạng thái đang chờ; đang tải thì bấm thêm không gửi yêu cầu thứ hai */
export function useDownload(): {
    busy: boolean;
    download: (url: string) => Promise<void>;
} {
    const t = useT();
    const running = useRef(false);
    const [busy, setBusy] = useState(false);

    return {
        busy,
        download: async (url) => {
            if (running.current) {
                return;
            }

            running.current = true;
            setBusy(true);
            const seen = new Promise((done) => setTimeout(done, MIN_BUSY));

            try {
                await saveFile(url);
            } catch {
                toast.error(t('export.failed'));
            } finally {
                await seen;
                running.current = false;
                setBusy(false);
            }
        },
    };
}
