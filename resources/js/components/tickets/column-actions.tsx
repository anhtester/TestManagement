import { router } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, Ellipsis, Pencil, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { useStatus } from '@/components/tickets/pills';
import { RemoveDialog, StatusForm } from '@/components/tickets/status-manager';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useT } from '@/lib/i18n';
import type { TicketStatus, TicketStatusDef } from '@/types/ticket';

/** Nút ba chấm trên đầu cột Kanban: chuyển cột sang trái, phải, sửa, xoá. Đổi cho cả dự án, cần quyền quản lý module. */
export default function ColumnActions({
    project,
    status,
    statuses,
}: {
    project: string;
    status: TicketStatus;
    statuses: TicketStatusDef[];
}) {
    const t = useT();
    const view = useStatus();
    const [dialog, setDialog] = useState<'edit' | 'delete' | null>(null);
    const [busy, setBusy] = useState(false);
    const at = statuses.findIndex((s) => s.key === status);
    const def = statuses[at];

    if (!def) {
        return null;
    }

    const name = view(status).name;
    const move = (to: number) => {
        const ids = statuses.map((s) => s.id);
        [ids[at], ids[to]] = [ids[to], ids[at]];
        router.put(
            `/projects/${project}/ticket-statuses/order`,
            { ids },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
            },
        );
    };

    return (
        <>
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <button
                        type="button"
                        className="kanban__btn"
                        disabled={busy}
                        aria-label={t('tickets.column_actions', { name })}
                        data-tip={t('tickets.column_actions', { name })}
                        data-test="column-actions"
                    >
                        <Ellipsis aria-hidden="true" />
                    </button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end">
                    <DropdownMenuItem
                        disabled={at === 0}
                        data-test="column-left"
                        onSelect={() => move(at - 1)}
                    >
                        <ArrowLeft />
                        {t('tickets.column_left')}
                    </DropdownMenuItem>
                    <DropdownMenuItem
                        disabled={at === statuses.length - 1}
                        data-test="column-right"
                        onSelect={() => move(at + 1)}
                    >
                        <ArrowRight />
                        {t('tickets.column_right')}
                    </DropdownMenuItem>
                    <DropdownMenuSeparator />
                    <DropdownMenuItem onSelect={() => setDialog('edit')}>
                        <Pencil />
                        {t('tickets.status_edit', { name })}
                    </DropdownMenuItem>
                    <DropdownMenuItem
                        variant="destructive"
                        onSelect={() => setDialog('delete')}
                    >
                        <Trash2 />
                        {t('tickets.status_delete', { name })}
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
            {dialog === 'edit' && (
                <Dialog open onOpenChange={(open) => !open && setDialog(null)}>
                    <DialogContent className="max-h-[92svh] overflow-y-auto">
                        <DialogTitle>
                            {t('tickets.status_edit', { name })}
                        </DialogTitle>
                        <DialogDescription>
                            {t('tickets.statuses_help')}
                        </DialogDescription>
                        <StatusForm
                            project={project}
                            status={def}
                            onDone={() => setDialog(null)}
                        />
                    </DialogContent>
                </Dialog>
            )}
            {dialog === 'delete' && (
                <RemoveDialog
                    project={project}
                    status={def}
                    statuses={statuses}
                    onClose={() => setDialog(null)}
                />
            )}
        </>
    );
}
