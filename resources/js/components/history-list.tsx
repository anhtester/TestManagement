import { History } from 'lucide-react';
import { useEffect, useState } from 'react';
import AuditEvent from '@/components/audit-event';
import AuditLines from '@/components/audit-lines';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { changeLines, formatDateTime } from '@/lib/audit';
import type { AuditChanges } from '@/lib/audit';
import { useLocale, useT } from '@/lib/i18n';

export type HistoryType = 'requirement' | 'test_case' | 'work_item';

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
    const [rows, setRows] = useState<HistoryRow[] | null>(null);
    const [failed, setFailed] = useState(false);
    const [attempt, setAttempt] = useState(0);

    useEffect(() => {
        const abort = new AbortController();

        fetch(`/projects/${projectCode}/history/${type}/${id}`, {
            headers: { Accept: 'application/json' },
            signal: abort.signal,
        })
            .then((res) =>
                res.ok ? res.json() : Promise.reject(new Error(res.statusText)),
            )
            .then((body: { data: HistoryRow[] }) => setRows(body.data))
            .catch(() => {
                if (!abort.signal.aborted) {
                    setFailed(true);
                }
            });

        return () => abort.abort();
    }, [projectCode, type, id, attempt]);

    if (failed) {
        return (
            <div className="empty" role="alert">
                <span>{t('audit.history_error')}</span>
                <Button
                    variant="outline"
                    size="sm"
                    onClick={() => {
                        setFailed(false);
                        setAttempt((n) => n + 1);
                    }}
                >
                    {t('common.retry')}
                </Button>
            </div>
        );
    }

    if (rows === null) {
        return (
            <p className="muted flex items-center gap-2">
                <Spinner />
                {t('common.loading')}
            </p>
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
                    <AuditLines lines={changeLines(row.changes, t, locale)} />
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
