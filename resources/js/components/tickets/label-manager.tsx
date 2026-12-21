import { router, useForm } from '@inertiajs/react';
import { Pencil, Tags, Trash2 } from 'lucide-react';
import { useState } from 'react';
import ConfirmDialog from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import { LabelPill } from '@/components/tickets/pills';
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
import type { LabelColor, TicketContext, TicketLabel } from '@/types/ticket';

const COLORS: LabelColor[] = [
    'blue',
    'teal',
    'purple',
    'indigo',
    'pink',
    'orange',
    'amber',
    'red',
];

/** Thêm nhãn, hoặc sửa nhãn đang chọn */
function LabelForm({
    project,
    label,
    onDone,
}: {
    project: string;
    label: TicketLabel | null;
    onDone: () => void;
}) {
    const t = useT();
    const form = useForm<{ name: string; color: LabelColor }>({
        name: label?.name ?? '',
        color: label?.color ?? 'blue',
    });
    const base = `/projects/${project}/labels`;

    return (
        <form
            className="grid gap-4"
            onSubmit={(e) => {
                e.preventDefault();
                form[label ? 'patch' : 'post'](
                    label ? `${base}/${label.id}` : base,
                    {
                        preserveScroll: true,
                        onSuccess: () => {
                            form.reset();
                            onDone();
                        },
                    },
                );
            }}
        >
            <div className="grid gap-4 sm:grid-cols-2">
                <div className="field">
                    <Label htmlFor="l-name">{t('tickets.label_name')}</Label>
                    <Input
                        id="l-name"
                        required
                        maxLength={50}
                        value={form.data.name}
                        aria-invalid={form.errors.name ? true : undefined}
                        onChange={(e) => form.setData('name', e.target.value)}
                    />
                    <InputError message={form.errors.name} />
                </div>
                <div className="field">
                    <Label htmlFor="l-color">{t('tickets.label_color')}</Label>
                    <Combobox
                        id="l-color"
                        value={form.data.color}
                        options={COLORS.map((value) => ({
                            value,
                            label: t(`tickets.color.${value}`),
                        }))}
                        onChange={(color) =>
                            form.setData('color', color as LabelColor)
                        }
                    />
                </div>
            </div>
            <div className="form-actions">
                {form.data.name && (
                    <span className="mr-auto">
                        <LabelPill
                            name={form.data.name}
                            color={form.data.color}
                        />
                    </span>
                )}
                {label && (
                    <Button type="button" variant="neutral" onClick={onDone}>
                        {t('common.cancel')}
                    </Button>
                )}
                <Button disabled={form.processing} data-test="save-label">
                    {t(label ? 'common.save' : 'tickets.label_add')}
                </Button>
            </div>
        </form>
    );
}

/** Quản lý nhãn của dự án: chỉ người có quyền quản lý module */
export default function LabelManager({
    project,
    labels,
}: {
    project: string;
    labels: TicketContext['labels'];
}) {
    const t = useT();
    const [editing, setEditing] = useState<TicketLabel | null>(null);
    const [removing, setRemoving] = useState<TicketLabel | null>(null);

    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button variant="ghost" data-test="labels">
                    <Tags />
                    {t('tickets.labels')}
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[92svh] overflow-y-auto">
                <DialogTitle>{t('tickets.labels')}</DialogTitle>
                <DialogDescription>
                    {t('tickets.labels_help')}
                </DialogDescription>
                {labels.length > 0 && (
                    <ul className="grid gap-2">
                        {labels.map((label) => (
                            <li
                                key={label.id}
                                className="flex flex-wrap items-center gap-3"
                            >
                                <LabelPill
                                    name={label.name}
                                    color={label.color}
                                />
                                <span className="text-[var(--muted)]">
                                    {t('tickets.label_count', {
                                        count: label.count,
                                    })}
                                </span>
                                <span className="ml-auto flex gap-1">
                                    <Button
                                        variant="ghost"
                                        size="icon-sm"
                                        aria-label={t('tickets.label_edit', {
                                            name: label.name,
                                        })}
                                        onClick={() => setEditing(label)}
                                    >
                                        <Pencil />
                                    </Button>
                                    <Button
                                        variant="ghost-danger"
                                        size="icon-sm"
                                        aria-label={t('tickets.label_delete', {
                                            name: label.name,
                                        })}
                                        onClick={() => setRemoving(label)}
                                    >
                                        <Trash2 />
                                    </Button>
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
                <LabelForm
                    key={editing?.id ?? 'new'}
                    project={project}
                    label={editing}
                    onDone={() => setEditing(null)}
                />
                {removing && (
                    <ConfirmDialog
                        title={t('tickets.label_delete', {
                            name: removing.name,
                        })}
                        description={t('tickets.label_delete_help')}
                        confirm={t('common.delete')}
                        onClose={() => setRemoving(null)}
                        onConfirm={() =>
                            router.delete(
                                `/projects/${project}/labels/${removing.id}`,
                                {
                                    preserveScroll: true,
                                    onFinish: () => {
                                        setRemoving(null);
                                        setEditing(null);
                                    },
                                },
                            )
                        }
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}
