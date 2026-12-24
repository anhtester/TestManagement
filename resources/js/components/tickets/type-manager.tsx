import { router, useForm } from '@inertiajs/react';
import { Pencil, Shapes, Trash2 } from 'lucide-react';
import { useState } from 'react';
import ConfirmDialog from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import { COLORS, ColorField } from '@/components/tickets/label-manager';
import {
    STATUS_INK,
    TypeBadge,
    TypePill,
    useTicketType,
} from '@/components/tickets/pills';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import { TICKET_ICONS } from '@/lib/ticket-icons';
import { TICKET_TYPES } from '@/types/ticket';
import type { TicketTypeDef } from '@/types/ticket';

type Color = TicketTypeDef['color'];

/** Ô chọn icon: mỗi icon một nút, hiện đúng màu đang chọn */
function IconField({
    value,
    color,
    onChange,
}: {
    value: string;
    color: Color;
    onChange: (icon: string) => void;
}) {
    const t = useT();

    return (
        <div className="icon-grid" role="group" aria-labelledby="tt-icon">
            {Object.entries(TICKET_ICONS).map(([name, Icon]) => (
                <button
                    key={name}
                    type="button"
                    className="icon-grid__btn"
                    aria-label={t(`tickets.icon.${name}`)}
                    data-tip={t(`tickets.icon.${name}`)}
                    aria-pressed={value === name}
                    data-test={`icon-${name}`}
                    onClick={() => onChange(name)}
                >
                    <Icon
                        aria-hidden="true"
                        style={{
                            color: color.startsWith('#')
                                ? color
                                : STATUS_INK[color],
                        }}
                    />
                </button>
            ))}
        </div>
    );
}

/** Thêm loại, hoặc sửa loại đang chọn */
function TypeForm({
    project,
    type,
    onDone,
}: {
    project: string;
    type: TicketTypeDef | null;
    onDone: () => void;
}) {
    const t = useT();
    const form = useForm<{
        name: string;
        description: string;
        icon: string;
        color: Color;
    }>({
        name: type?.name ?? '',
        description: type?.description ?? '',
        icon: type?.icon ?? 'lightbulb',
        color: type?.color ?? 'orange',
    });
    const { data, setData, errors } = form;
    const base = `/projects/${project}/ticket-types`;

    return (
        <form
            noValidate
            className="grid gap-4"
            data-test="type-form"
            onSubmit={(e) => {
                e.preventDefault();
                form[type ? 'patch' : 'post'](
                    type ? `${base}/${type.id}` : base,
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
            <div className="field">
                <Label htmlFor="tt-name">{t('tickets.type_name')}</Label>
                <Input
                    id="tt-name"
                    required
                    maxLength={60}
                    value={data.name}
                    aria-invalid={errors.name ? true : undefined}
                    onChange={(e) => setData('name', e.target.value)}
                />
                <InputError message={errors.name} />
            </div>
            <div className="field">
                <Label htmlFor="tt-description">
                    {t('tickets.type_description')}
                </Label>
                <Input
                    id="tt-description"
                    maxLength={200}
                    value={data.description}
                    aria-invalid={errors.description ? true : undefined}
                    onChange={(e) => setData('description', e.target.value)}
                />
                <p className="help">{t('tickets.type_description_help')}</p>
                <InputError message={errors.description} />
            </div>
            <div className="grid content-start gap-2">
                <span className="label" id="tt-icon">
                    {t('tickets.type_icon')}
                </span>
                <IconField
                    value={data.icon}
                    color={data.color}
                    onChange={(icon) => setData('icon', icon)}
                />
                <InputError message={errors.icon} />
            </div>
            <div className="grid content-start gap-2">
                <span className="label" id="tt-color">
                    {t('tickets.label_color')}
                </span>
                <ColorField<Color>
                    value={data.color}
                    colors={COLORS}
                    labelledBy="tt-color"
                    onChange={(color) => setData('color', color)}
                />
                <InputError message={errors.color} />
            </div>
            <div className="form-actions">
                {data.name && (
                    <span className="mr-auto">
                        <TypeBadge
                            view={{
                                name: data.name,
                                description: null,
                                color: data.color,
                                Icon: TICKET_ICONS[data.icon],
                                ink: '',
                            }}
                        />
                    </span>
                )}
                {type && (
                    <Button type="button" variant="neutral" onClick={onDone}>
                        {t('common.cancel')}
                    </Button>
                )}
                <Button disabled={form.processing} data-test="save-type">
                    {t(type ? 'common.save' : 'tickets.type_add')}
                </Button>
            </div>
        </form>
    );
}

/** Loại ticket của dự án: 5 loại sẵn có, thêm loại riêng với icon và màu. Người có quyền quản lý module. */
export default function TypeManager({
    project,
    types,
}: {
    project: string;
    types: TicketTypeDef[];
}) {
    const t = useT();
    const locale = useLocale();
    const view = useTicketType();
    const [editing, setEditing] = useState<TicketTypeDef | null>(null);
    const [removing, setRemoving] = useState<TicketTypeDef | null>(null);

    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button
                    variant="ghost"
                    data-test="types"
                    data-tour="ticket-types"
                >
                    <Shapes />
                    {t('tickets.types')}
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[92svh] overflow-y-auto sm:max-w-2xl">
                <DialogTitle>{t('tickets.types')}</DialogTitle>
                <DialogDescription>{t('tickets.types_help')}</DialogDescription>
                <div className="flex flex-wrap items-center gap-2">
                    <span className="text-[var(--muted)]">
                        {t('tickets.type_builtin')}
                    </span>
                    {TICKET_TYPES.map((key) => (
                        <TypePill key={key} type={key} />
                    ))}
                </div>
                {types.length > 0 && (
                    <ul className="colmenu__list" data-test="type-list">
                        {types.map((type) => (
                            <li key={type.id} className="colmenu__row">
                                <span className="flex min-w-0 flex-1 flex-wrap items-center gap-x-3 gap-y-1">
                                    <TypeBadge view={view(type.key)} />
                                    <span className="min-w-0 break-words text-[var(--muted)]">
                                        {t('tickets.type_count', {
                                            count: formatNumber(
                                                type.count,
                                                locale,
                                            ),
                                        })}
                                        {type.description &&
                                            ` · ${type.description}`}
                                    </span>
                                </span>
                                <span className="flex flex-none gap-1">
                                    <Button
                                        variant="ghost"
                                        size="icon-sm"
                                        aria-label={t('tickets.type_edit', {
                                            name: type.name,
                                        })}
                                        data-tip={t('tickets.type_edit', {
                                            name: type.name,
                                        })}
                                        onClick={() => setEditing(type)}
                                    >
                                        <Pencil />
                                    </Button>
                                    <Button
                                        variant="ghost-danger"
                                        size="icon-sm"
                                        aria-label={t('tickets.type_delete', {
                                            name: type.name,
                                        })}
                                        data-tip={t('tickets.type_delete', {
                                            name: type.name,
                                        })}
                                        onClick={() => setRemoving(type)}
                                    >
                                        <Trash2 />
                                    </Button>
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
                <TypeForm
                    key={editing?.id ?? `new-${types.length}`}
                    project={project}
                    type={editing}
                    onDone={() => setEditing(null)}
                />
                {removing && (
                    <ConfirmDialog
                        title={t('tickets.type_delete', {
                            name: removing.name,
                        })}
                        description={t('tickets.type_delete_help', {
                            count: formatNumber(removing.count, locale),
                        })}
                        confirm={t('common.delete')}
                        onClose={() => setRemoving(null)}
                        onConfirm={() =>
                            router.delete(
                                `/projects/${project}/ticket-types/${removing.id}`,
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
