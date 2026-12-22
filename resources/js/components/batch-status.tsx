import { useT } from '@/lib/i18n';
import type { ImportBatch } from '@/types/import';

const PILL: Record<string, string> = {
    applied: 'pill-green',
    reverted: '',
    blocked: 'pill-red',
    rejected: 'pill-red',
    failed: 'pill-red',
};

/** Tên lô: tên file, "Sửa trên web", hoặc "Lô API · agent" nếu đến từ API / MCP */
export function useBatchName() {
    const t = useT();

    return (batch: ImportBatch) =>
        batch.file?.split('/').pop() ??
        (batch.source === 'web'
            ? t('imports.web_batch')
            : [t('imports.api_batch'), batch.agent ?? batch.token]
                  .filter(Boolean)
                  .join(' · '));
}

/** Trạng thái một lô nhập (docs/PLAN.md mục 5.4) */
export default function BatchStatus({ status }: { status: string }) {
    const t = useT();

    return (
        <span className={`pill ${PILL[status] ?? 'pill-amber'}`}>
            {t(`imports.status.${status}`)}
        </span>
    );
}
