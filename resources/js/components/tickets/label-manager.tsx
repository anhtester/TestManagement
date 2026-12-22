import { router, useForm } from '@inertiajs/react';
import { Check, Pencil, Pipette, Tags, Trash2 } from 'lucide-react';
import { useState } from 'react';
import ConfirmDialog from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import { LabelPill } from '@/components/tickets/pills';
import { Button } from '@/components/ui/button';
import ColorPicker from '@/components/ui/color-picker';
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

/** Màu có sẵn: đúng màu chữ của .pill cùng tên */
export const COLORS: [LabelColor, string][] = [
    ['blue', 'var(--blue-ink)'],
    ['teal', 'var(--teal-ink)'],
    ['purple', 'var(--purple-ink)'],
    ['indigo', 'var(--indigo-ink)'],
    ['pink', 'var(--pink-ink)'],
    ['orange', 'var(--orange-ink)'],
    ['amber', 'var(--block)'],
    ['red', 'var(--fail)'],
];

/** Chấm màu bấm để chọn; chấm cuối mở bảng chọn màu tuỳ ý */
export function ColorField<C extends string = LabelColor>({
    value,
    onChange,
    colors = COLORS as [C, string][],
    labelledBy = 'l-color',
}: {
    value: C;
    onChange: (color: C) => void;
    colors?: [C, string][];
    labelledBy?: string;
}) {
    const t = useT();
    const custom = value.startsWith('#');

    return (
        <div className="dots" role="group" aria-labelledby={labelledBy}>
            {colors.map(([name, background]) => (
                <button
                    key={name}
                    type="button"
                    className="dot-btn"
                    aria-label={t(`tickets.color.${name}`)}
                    data-tip={t(`tickets.color.${name}`)}
                    aria-pressed={value === name}
                    data-test={`color-${name}`}
                    style={{ background }}
                    onClick={() => onChange(name)}
                >
                    {value === name && <Check aria-hidden="true" />}
                </button>
            ))}
            <ColorPicker
                value={custom ? value : '#1E88E5'}
                onChange={(hex) => onChange(hex as C)}
                trigger={
                    <button
                        type="button"
                        className="btn btn-outline btn-sm"
                        aria-pressed={custom}
                        data-test="color-custom"
                    >
                        {custom ? (
                            <span
                                className="dot"
                                aria-hidden="true"
                                style={{ background: value }}
                            />
                        ) : (
                            <Pipette />
                        )}
                        {t('color.custom')}
                    </button>
                }
            />
        </div>
    );
}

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
            noValidate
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
            <div className="grid gap-4">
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
                <div className="grid content-start gap-2">
                    <span className="label" id="l-color">
                        {t('tickets.label_color')}
                    </span>
                    <ColorField
                        value={form.data.color}
                        onChange={(color) => form.setData('color', color)}
                    />
                    <InputError message={form.errors.color} />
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
