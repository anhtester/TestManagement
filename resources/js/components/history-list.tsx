import { History } from 'lucide-react';
import AuditEvent from '@/components/audit-event';
import AuditLines from '@/components/audit-lines';
import LoadState from '@/components/load-state';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { useJson } from '@/hooks/use-json';
import { changeLines, formatDateTime } from '@/lib/audit';
import type { AuditChanges } from '@/lib/audit';
import { useLocale, useT } from '@/lib/i18n';

export type HistoryType =
    | 'requirement'
    | 'test_case'
    | 'work_item'
    | 'module_note'
    | 'project_document'
    | 'test_run'
    | 'automation_run'
    | 'milestone'
    | 'test_suite'
    | 'checklist'
    | 'change_request';

type HistoryRow = {
    id: number;
    log: string;
    event: string;
    causer: string | null;
    changes: AuditChanges;
    created_at: string | null;
};

type HistoryProps = { projectCode: string; type: HistoryType; id: number };

/**
 * Lịch sử một requirement, test case, ticket, đọc từ audit log. Dùng chung: đặt thẳng vào tab Lịch sử của
 * trang chi tiết, hoặc trong HistoryDialog. Mọi thành viên project đều xem được.
 */
export function HistoryList({ projectCode, type, id }: HistoryProps) {
    const t = useT();
    const locale = useLocale();
    const {
        data: rows,
        failed,
        retry,
    } = useJson<HistoryRow[]>(`/projects/${projectCode}/history/${type}/${id}`);

    if (rows === null) {
        return (
            <LoadState
                failed={failed}
                error={t('audit.history_error')}
                onRetry={retry}
            />
        );
    }

    if (rows.length === 0) {
        return <div className="empty">{t('audit.empty')}</div>;
    }

    return (
        <ol className="grid gap-4" data-test="history-list">
            {rows.map((row) => (
                <li
                    key={row.id}
                    className="grid gap-1 border-l-2 border-[var(--border-strong)] pl-4"
                >
                    <span className="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <AuditEvent {...row} />
                        <span>{row.causer ?? t('audit.system')}</span>
                        <time
                            className="text-[var(--muted)]"
                            dateTime={row.created_at ?? undefined}
                        >
                            {formatDateTime(row.created_at, locale)}
                        </time>
                    </span>
                    <AuditLines
                        lines={changeLines(row.changes, t, locale, row.log)}
                    />
                </li>
            ))}
        </ol>
    );
}

export function HistoryDialog({
    itemKey,
    ...props
}: HistoryProps & { itemKey: string }) {
    const t = useT();

    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button variant="ghost" size="sm" data-test="history">
                    <History />
                    {t('audit.history')}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle className="pr-8 leading-normal break-words">
                    {t('audit.history_of', { key: itemKey })}
                </DialogTitle>
                <DialogDescription>{t('audit.history_help')}</DialogDescription>
                <div className="max-h-[60svh] overflow-y-auto">
                    <HistoryList {...props} />
                </div>
            </DialogContent>
        </Dialog>
    );
}
