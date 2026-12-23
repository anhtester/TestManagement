import { useForm } from '@inertiajs/react';
import ConfirmDialog from '@/components/confirm-dialog';
import ConfirmPhrase from '@/components/confirm-phrase';
import { formatDateTime } from '@/lib/audit';
import { useLocale, useT } from '@/lib/i18n';

/** Khôi phục cả hệ thống về một bản sao lưu: nói rõ mất gì, bắt gõ câu xác nhận; server tự sao lưu dữ liệu hiện tại trước */
export default function RestoreDialog({
    backup,
    onClose,
}: {
    backup: { name: string; created_at: string };
    onClose: () => void;
}) {
    const t = useT();
    const locale = useLocale();
    const form = useForm({ confirm: '' });
    const submit = () =>
        form.post(`/admin/backups/${backup.name}/restore`, {
            preserveScroll: true,
            onSuccess: onClose,
        });

    return (
        <ConfirmDialog
            title={t('admin.restore.confirm_title')}
            description={t('admin.restore.confirm_help', {
                name: backup.name,
                date: formatDateTime(backup.created_at, locale),
            })}
            confirm={t(
                form.processing
                    ? 'admin.restore.restoring'
                    : 'admin.restore.button',
            )}
            disabled={form.processing || form.data.confirm === ''}
            onClose={() => {
                if (!form.processing) {
                    onClose();
                }
            }}
            onConfirm={submit}
        >
            <ul className="grid list-disc gap-1 pl-5">
                {[1, 2, 3, 4].map((n) => (
                    <li key={n}>{t(`admin.restore.effect${n}`)}</li>
                ))}
            </ul>
            <ConfirmPhrase
                id="restore-confirm"
                phrase={t('admin.restore.phrase')}
                value={form.data.confirm}
                error={form.errors.confirm}
                disabled={form.processing}
                onChange={(value) => form.setData('confirm', value)}
                onSubmit={submit}
            />
        </ConfirmDialog>
    );
}
