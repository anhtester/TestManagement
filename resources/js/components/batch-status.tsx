import { useT } from '@/lib/i18n';

const PILL: Record<string, string> = {
    applied: 'pill-teal',
    reverted: '',
    blocked: 'pill-red',
    failed: 'pill-red',
};

/** Trạng thái một lô nhập (docs/PLAN.md mục 5.4) */
export default function BatchStatus({ status }: { status: string }) {
    const t = useT();

    return (
        <span className={`pill ${PILL[status] ?? 'pill-amber'}`}>
            {t(`imports.status.${status}`)}
        </span>
    );
}
