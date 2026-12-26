import { Head, router } from '@inertiajs/react';
import HScroll from '@/components/h-scroll';
import { useSortedRows } from '@/hooks/use-sort';
import SortTh from '@/components/sort-th';
import { tableWidth } from '@/lib/utils';
import { DatabaseBackup, Download, History, Info, Trash2 } from 'lucide-react';
import { useState } from 'react';
import CodeText from '@/components/code-text';
import ConfirmDialog from '@/components/confirm-dialog';
import Heading from '@/components/heading';
import RestoreDialog from '@/components/restore-dialog';
import { fileSize } from '@/components/tickets/attachments';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { formatDateTime } from '@/lib/audit';
import { useLocale, useT } from '@/lib/i18n';

type Backup = { name: string; size: number; created_at: string };

const URL = '/admin/backups';

function BackupTable({
    backups: rows,
    onDelete,
    onRestore,
}: {
    backups: Backup[];
    onDelete: (backup: Backup) => void;
    onRestore: (backup: Backup) => void;
}) {
    const t = useT();
    const locale = useLocale();
    const sorted = useSortedRows(rows, {
        file: (b) => b.name,
        size: (b) => b.size,
        date: (b) => b.created_at,
    });

    return (
        <table className="table" style={{ minWidth: tableWidth(900) }}>
            <thead>
                <tr>
                    <SortTh column="file" local>
                        {t('admin.backups.file')}
                    </SortTh>
                    <SortTh
                        column="size"
                        first="desc"
                        local
                        className="text-right"
                    >
                        {t('admin.backups.size')}
                    </SortTh>
                    <SortTh column="date" first="desc" local>
                        {t('admin.backups.created_at')}
                    </SortTh>
                    <th scope="col">
                        <span className="sr-only">{t('common.actions')}</span>
                    </th>
                </tr>
            </thead>
            <tbody>
                {sorted.map((b, i) => (
                    <tr key={b.name}>
                        <td>
                            <span className="code-chip code-chip--wrap">
                                {b.name}
                            </span>
                        </td>
                        <td className="text-right whitespace-nowrap">
                            {fileSize(b.size, locale)}
                        </td>
                        <td className="whitespace-nowrap">
                            {formatDateTime(b.created_at, locale)}
                        </td>
                        <td>
                            <span className="flex justify-end gap-2">
                                <Button variant="outline" size="sm" asChild>
                                    {/* tải file: đi thẳng tới server, không qua Inertia */}
                                    <a
                                        href={`${URL}/${b.name}`}
                                        data-test="download-backup"
                                    >
                                        <Download />
                                        {t('admin.backups.download')}
                                    </a>
                                </Button>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    data-test="restore-backup"
                                    data-tour={
                                        i === 0 ? 'backups-restore' : undefined
                                    }
                                    onClick={() => onRestore(b)}
                                >
                                    <History />
                                    {t('admin.restore.button')}
                                </Button>
                                <Button
                                    variant="ghost-danger"
                                    size="sm"
                                    data-test="delete-backup"
                                    onClick={() => onDelete(b)}
                                >
                                    <Trash2 />
                                    {t('common.delete')}
                                </Button>
                            </span>
                        </td>
                    </tr>
                ))}
            </tbody>
        </table>
    );
}

export default function Backups({ backups }: { backups: Backup[] }) {
    const t = useT();
    const [busy, setBusy] = useState(false);
    const [deleting, setDeleting] = useState<Backup | null>(null);
    const [restoring, setRestoring] = useState<Backup | null>(null);
    const create = () =>
        router.post(
            URL,
            {},
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
            },
        );

    return (
        <>
            <Head title={t('nav.backups')} />
            <div className="p-4 md:p-6">
                <Heading
                    title={t('nav.backups')}
                    description={t('admin.backups.description')}
                    action={
                        <Button
                            disabled={busy}
                            data-test="create-backup"
                            onClick={create}
                        >
                            {busy ? <Spinner /> : <DatabaseBackup />}
                            {t(
                                busy
                                    ? 'admin.backups.creating'
                                    : 'admin.backups.create',
                            )}
                        </Button>
                    }
                />
                <div className="grid gap-5">
                    <div className="callout callout-blue">
                        <Info className="i" aria-hidden="true" />
                        <div className="grid gap-1">
                            <span>
                                <CodeText text={t('admin.backups.help')} />
                            </span>
                            <span>
                                <CodeText
                                    text={t('admin.backups.help_restore')}
                                />
                            </span>
                        </div>
                    </div>
                    <section className="card grid gap-4">
                        {backups.length === 0 ? (
                            <div className="empty">
                                <span
                                    className="stat__icon tone-blue"
                                    aria-hidden="true"
                                >
                                    <DatabaseBackup />
                                </span>
                                <strong className="text-[var(--text)]">
                                    {t('admin.backups.empty')}
                                </strong>
                            </div>
                        ) : (
                            <>
                                <p className="muted" aria-live="polite">
                                    {t('admin.backups.total', {
                                        count: backups.length,
                                    })}
                                </p>
                                <HScroll className="table-wrap">
                                    <BackupTable
                                        backups={backups}
                                        onDelete={setDeleting}
                                        onRestore={setRestoring}
                                    />
                                </HScroll>
                            </>
                        )}
                    </section>
                </div>
            </div>
            {restoring && (
                <RestoreDialog
                    backup={restoring}
                    onClose={() => setRestoring(null)}
                />
            )}
            {deleting && (
                <ConfirmDialog
                    title={t('admin.backups.delete_title')}
                    description={t('admin.backups.delete_help', {
                        name: deleting.name,
                    })}
                    confirm={t('common.delete')}
                    onClose={() => setDeleting(null)}
                    onConfirm={() =>
                        router.delete(`${URL}/${deleting.name}`, {
                            preserveScroll: true,
                            onFinish: () => setDeleting(null),
                        })
                    }
                />
            )}
        </>
    );
}

Backups.layout = {
    breadcrumbs: [{ title: 'nav.backups', href: URL }],
};
