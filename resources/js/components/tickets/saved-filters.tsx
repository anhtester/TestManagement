import { router, useForm } from '@inertiajs/react';
import { Bookmark, ChevronDown, Trash2 } from 'lucide-react';
import { useState } from 'react';
import ConfirmDialog from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useT } from '@/lib/i18n';
import type { SavedFilter, TicketFilters } from '@/types/ticket';

const sameFilters = (a: TicketFilters, b: TicketFilters) =>
    Object.keys(a).length === Object.keys(b).length &&
    Object.entries(a).every(([key, value]) => b[key] === value);

function SaveForm({
    url,
    saved,
    current,
    onDone,
}: {
    url: string;
    saved: SavedFilter[];
    current: TicketFilters;
    onDone: () => void;
}) {
    const t = useT();
    const form = useForm({ name: '' });
    const name = form.data.name.trim().toLowerCase();

    if (Object.keys(current).length === 0) {
        return <p className="muted">{t('tickets.saved.nothing')}</p>;
    }

    return (
        <form
            noValidate
            className="grid gap-4"
            onSubmit={(e) => {
                e.preventDefault();
                form.transform((data) => ({ ...data, filters: current }));
                form.post(url, {
                    preserveScroll: true,
                    preserveState: true,
                    onSuccess: onDone,
                });
            }}
        >
            <div className="field">
                <Label htmlFor="saved-name">{t('tickets.saved.name')}</Label>
                <Input
                    id="saved-name"
                    required
                    maxLength={60}
                    value={form.data.name}
                    aria-invalid={form.errors.name ? true : undefined}
                    onChange={(e) => form.setData('name', e.target.value)}
                />
                {saved.some((f) => f.name.toLowerCase() === name) && (
                    <p className="help">{t('tickets.saved.replace')}</p>
                )}
                <InputError message={form.errors.name} />
            </div>
            <div className="form-actions">
                <Button disabled={form.processing} data-test="save-filter">
                    {t('tickets.saved.save')}
                </Button>
            </div>
        </form>
    );
}

/** Bộ lọc đã lưu, riêng từng người trong từng dự án: chọn để áp dụng; hộp thoại để lưu bộ lọc đang bật và xoá */
export default function SavedFilters({
    project,
    saved,
    current,
    onApply,
}: {
    project: string;
    saved: SavedFilter[];
    /** Bộ lọc đang bật, chỉ gồm ô có giá trị */
    current: TicketFilters;
    onApply: (filters: TicketFilters) => void;
}) {
    const t = useT();
    const [open, setOpen] = useState(false);
    const [removing, setRemoving] = useState<SavedFilter | null>(null);
    const url = `/projects/${project}/saved-filters`;
    const active = saved.find((f) => sameFilters(f.filters, current));

    return (
        <div className="flex flex-wrap gap-2" data-tour="ticket-saved">
            {saved.length > 0 && (
                <Combobox
                    id="saved-filters"
                    searchable
                    value={active ? String(active.id) : ''}
                    className={active ? 'btn btn-soft' : 'btn'}
                    label={t('tickets.saved.title')}
                    trigger={
                        <>
                            {active?.name ?? t('tickets.saved.title')}
                            <ChevronDown aria-hidden="true" />
                        </>
                    }
                    options={saved.map((f) => ({
                        value: String(f.id),
                        label: f.name,
                    }))}
                    onChange={(id) => {
                        const pick = saved.find((f) => String(f.id) === id);

                        if (pick) {
                            onApply(pick.filters);
                        }
                    }}
                />
            )}
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogTrigger asChild>
                    <Button
                        variant="neutral"
                        size="icon"
                        aria-label={t('tickets.saved.manage')}
                        data-tip={t('tickets.saved.manage')}
                        data-test="saved-filters"
                    >
                        <Bookmark />
                    </Button>
                </DialogTrigger>
                <DialogContent className="max-h-[92svh] overflow-y-auto">
                    <DialogTitle>{t('tickets.saved.title')}</DialogTitle>
                    <DialogDescription>
                        {t('tickets.saved.help')}
                    </DialogDescription>
                    {saved.length > 0 && (
                        <ul className="grid gap-2">
                            {saved.map((f) => (
                                <li
                                    key={f.id}
                                    className="flex items-center gap-3"
                                >
                                    <span className="min-w-0 flex-1 break-words">
                                        {f.name}
                                    </span>
                                    <Button
                                        variant="ghost-danger"
                                        size="icon-sm"
                                        aria-label={t('tickets.saved.delete', {
                                            name: f.name,
                                        })}
                                        onClick={() => setRemoving(f)}
                                    >
                                        <Trash2 />
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    )}
                    <SaveForm
                        url={url}
                        saved={saved}
                        current={current}
                        onDone={() => setOpen(false)}
                    />
                    {removing && (
                        <ConfirmDialog
                            title={t('tickets.saved.delete', {
                                name: removing.name,
                            })}
                            description={t('tickets.saved.delete_help')}
                            confirm={t('common.delete')}
                            onClose={() => setRemoving(null)}
                            onConfirm={() =>
                                router.delete(`${url}/${removing.id}`, {
                                    preserveScroll: true,
                                    preserveState: true,
                                    onFinish: () => setRemoving(null),
                                })
                            }
                        />
                    )}
                </DialogContent>
            </Dialog>
        </div>
    );
}
