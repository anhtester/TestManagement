import { router, useForm } from '@inertiajs/react';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { toast } from 'sonner';
import { platformIcon } from '@/components/asset-pills';
import ModuleField from '@/components/assets/module-field';
import CodeText from '@/components/code-text';
import ConfirmDialog from '@/components/confirm-dialog';
import RichText from '@/components/editor/rich-text';
import InputError from '@/components/input-error';
import MoreFields from '@/components/more-fields';
import SecretWarning from '@/components/tickets/secret-warning';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Combobox } from '@/components/ui/combobox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { changedFields, pickFields } from '@/lib/changed-fields';
import { fixLinks } from '@/lib/editor-markdown';
import { useT } from '@/lib/i18n';
import { cellToMarkdown, isBlank, keepCell } from '@/lib/markdown';

export type AssetKind = 'requirement' | 'ambiguity' | 'risk';

/**
 * Một trường của form. line: một dòng; title: chữ dài không định dạng (tên, câu hỏi); rich: ô bảng có định dạng gọn;
 * select: chọn một; checks: chọn nhiều trong vài giá trị cố định. side: nằm ở cột phải.
 */
export type FieldSpec = {
    name: string;
    label: string;
    type: 'line' | 'title' | 'rich' | 'select' | 'checks';
    required?: boolean;
    side?: boolean;
    options?: { value: string; label: string }[];
    help?: string;
    /** Ít dùng: nằm trong "Thêm trường" của cột phải */
    more?: boolean;
};

/** Các trường của từng loại, đúng cột của file Markdown repo skills (JsonDocument) */
export function assetFields(
    kind: AssetKind,
    t: (key: string) => string,
): FieldSpec[] {
    const opts = (values: string[], prefix: string) =>
        values.map((value) => ({ value, label: t(`${prefix}.${value}`) }));

    if (kind === 'requirement') {
        return [
            {
                name: 'title',
                label: t('audit.field.title'),
                type: 'title',
                required: true,
            },
            {
                name: 'description',
                label: t('audit.field.description'),
                type: 'rich',
            },
            {
                name: 'acceptance_criteria',
                label: t('audit.field.acceptance_criteria'),
                type: 'rich',
            },
            {
                name: 'source',
                label: t('audit.field.source'),
                type: 'rich',
                more: true,
            },
            {
                name: 'status',
                label: t('audit.field.status'),
                type: 'select',
                required: true,
                side: true,
                options: opts(
                    ['active', 'changed', 'deprecated', 'unverified'],
                    'audit.value',
                ),
            },
            {
                name: 'status_note',
                label: t('audit.field.status_note'),
                type: 'line',
                side: true,
                more: true,
                help: t('assets.status_note_help'),
            },
            {
                name: 'platforms',
                label: t('audit.field.platforms'),
                type: 'checks',
                side: true,
                options: ['web', 'mobile', 'api'].map((value) => ({
                    value,
                    label: t(`assets.platform.${value}`),
                    icon: platformIcon(value),
                })),
            },
        ];
    }

    if (kind === 'ambiguity') {
        return [
            {
                name: 'question',
                label: t('notes.question'),
                type: 'title',
                required: true,
            },
            { name: 'impact', label: t('audit.field.impact'), type: 'rich' },
            {
                name: 'assumption',
                label: t('audit.field.assumption'),
                type: 'rich',
            },
            {
                name: 'conclusion',
                label: t('audit.field.conclusion'),
                type: 'rich',
            },
            {
                name: 'status',
                label: t('audit.field.status'),
                type: 'select',
                required: true,
                side: true,
                options: opts(['open', 'answered', 'skipped'], 'audit.value'),
            },
            {
                name: 'level',
                label: t('audit.field.level'),
                type: 'select',
                side: true,
                options: opts(
                    ['high', 'elevated', 'medium', 'low'],
                    'notes.level',
                ),
            },
            {
                name: 'status_note',
                label: t('audit.field.status_note'),
                type: 'line',
                side: true,
                more: true,
                help: t('assets.status_note_help'),
            },
        ];
    }

    return [
        {
            name: 'title',
            label: t('audit.field.title'),
            type: 'title',
            required: true,
        },
        {
            name: 'description',
            label: t('audit.field.description'),
            type: 'rich',
        },
        {
            name: 'mitigation',
            label: t('audit.field.mitigation'),
            type: 'rich',
        },
    ];
}

type Values = Record<string, string | string[]>;

/** Mục đang sửa; version: phiên bản đang xem, để server biết có ai sửa sau đó không */
type EditableAsset = {
    key: string;
    version: number;
    values: Record<string, unknown>;
};

const toForm = (spec: FieldSpec, value: unknown): string | string[] => {
    if (spec.type === 'checks') {
        return Array.isArray(value) ? (value as string[]) : [];
    }

    const text = typeof value === 'string' ? value : '';

    return spec.type === 'rich' || spec.type === 'title'
        ? isBlank(text)
            ? ''
            : fixLinks(cellToMarkdown(text))
        : text;
};

function AssetForm({
    project,
    kind,
    fields,
    item: current,
    modules,
    module,
    onDone,
}: {
    project: string;
    kind: AssetKind;
    fields: FieldSpec[];
    item: EditableAsset | null;
    modules: { prefix: string; name: string }[];
    module: string;
    onDone: () => void;
}) {
    const t = useT();
    // bản lúc mở form: lưu bị từ chối thì trang tải bản mới về, form vẫn so với bản người dùng đã thấy
    const [item] = useState(current);
    const [opened] = useState<Values>(() => ({
        module,
        ...Object.fromEntries(
            fields.map((f) => [
                f.name,
                item
                    ? toForm(f, item.values[f.name])
                    : f.type === 'select' && f.required
                      ? (f.options?.[0]?.value ?? '')
                      : toForm(f, undefined),
            ]),
        ),
    }));
    const form = useForm<Values>(opened);
    const [accepted, setAccepted] = useState(false);
    const err = form.errors as Partial<Record<string, string>>;
    const base = `/projects/${project}/assets/${kind}`;

    const submit = (acceptSuspects = accepted) => {
        setAccepted(acceptSuspects);
        form.transform((d) => {
            const body = Object.fromEntries(
                fields.map((f) => {
                    const v = d[f.name];

                    if (Array.isArray(v)) {
                        return [f.name, v];
                    }

                    const text =
                        f.type === 'rich' || f.type === 'title'
                            ? keepCell(
                                  v,
                                  typeof item?.values[f.name] === 'string'
                                      ? (item.values[f.name] as string)
                                      : null,
                              )
                            : v.trim();

                    return [f.name, text === '' ? null : text];
                }),
            );

            return {
                ...(item
                    ? {
                          ...pickFields(body, changedFields(opened, d)),
                          version: item.version,
                      }
                    : { ...body, module: d.module }),
                accept_suspects: acceptSuspects,
            };
        });
        const options = { preserveScroll: true, onSuccess: onDone };

        if (item) {
            form.patch(`${base}/${item.key}`, options);
        } else {
            form.post(base, options);
        }
    };

    const field = (f: FieldSpec) => {
        const id = `a-${f.name}`;
        const value = form.data[f.name];

        if (f.type === 'rich') {
            return (
                <RichText
                    key={f.name}
                    id={id}
                    basic
                    rows={3}
                    maxLength={20000}
                    label={f.label}
                    value={value as string}
                    error={err[f.name]}
                    onChange={(v) => form.setData(f.name, v)}
                />
            );
        }

        return (
            <div className="field" key={f.name}>
                {f.type === 'checks' ? (
                    <span className="label" id={id}>
                        {f.label}
                    </span>
                ) : (
                    <Label htmlFor={id}>{f.label}</Label>
                )}
                {f.type === 'title' && (
                    <Textarea
                        id={id}
                        rows={1}
                        autosize
                        required={f.required}
                        maxLength={20000}
                        value={value as string}
                        aria-invalid={err[f.name] ? true : undefined}
                        onChange={(e) => form.setData(f.name, e.target.value)}
                    />
                )}
                {f.type === 'line' && (
                    <Input
                        id={id}
                        maxLength={255}
                        value={value as string}
                        aria-invalid={err[f.name] ? true : undefined}
                        onChange={(e) => form.setData(f.name, e.target.value)}
                    />
                )}
                {f.type === 'select' && (
                    <Combobox
                        id={id}
                        value={value as string}
                        placeholder={t('assets.not_set')}
                        options={[
                            ...(f.required
                                ? []
                                : [{ value: '', label: t('assets.not_set') }]),
                            ...(f.options ?? []),
                        ]}
                        onChange={(v) => form.setData(f.name, v)}
                    />
                )}
                {f.type === 'checks' && (
                    <div
                        className="flex flex-wrap gap-x-5 gap-y-2"
                        role="group"
                        aria-labelledby={id}
                    >
                        {f.options?.map((o) => {
                            const list = value as string[];

                            return (
                                <label key={o.value} className="check">
                                    <Checkbox
                                        checked={list.includes(o.value)}
                                        onCheckedChange={(on) =>
                                            form.setData(
                                                f.name,
                                                on === true
                                                    ? [...list, o.value]
                                                    : list.filter(
                                                          (x) => x !== o.value,
                                                      ),
                                            )
                                        }
                                    />
                                    <span>{o.label}</span>
                                </label>
                            );
                        })}
                    </div>
                )}
                {f.help && (
                    <p className="help">
                        <CodeText text={f.help} />
                    </p>
                )}
                <InputError
                    message={
                        err[f.name] ??
                        Object.entries(err).find(([k]) =>
                            k.startsWith(`${f.name}.`),
                        )?.[1]
                    }
                />
            </div>
        );
    };

    const more = fields.filter((f) => f.more);

    return (
        <form
            noValidate
            className="grid gap-5"
            data-test="asset-form"
            onSubmit={(e) => {
                e.preventDefault();
                submit();
            }}
        >
            <div className="form-split">
                <div className="grid content-start gap-5">
                    {fields.filter((f) => !f.side && !f.more).map(field)}
                </div>
                <div className="form-split__side">
                    {item ? (
                        <div className="field">
                            <span className="label">{t('assets.id')}</span>
                            <span className="code-chip justify-self-start">
                                {item.key}
                            </span>
                            <p className="help">{t('assets.id_never')}</p>
                        </div>
                    ) : (
                        <ModuleField
                            id="a-module"
                            project={project}
                            value={form.data.module as string}
                            modules={modules}
                            error={err.module}
                            onChange={(v) => form.setData('module', v)}
                        />
                    )}
                    {fields.filter((f) => f.side && !f.more).map(field)}
                    {more.length > 0 && (
                        <MoreFields
                            name={kind}
                            remember={!item}
                            filled={more.some((f) => form.data[f.name]?.length)}
                            error={more.some((f) => !!err[f.name])}
                        >
                            {more.map(field)}
                        </MoreFields>
                    )}
                </div>
            </div>
            {!err.suspect && <InputError message={err.form} />}
            <SecretWarning
                message={err.suspect ? err.form : undefined}
                disabled={form.processing}
                onAccept={() => submit(true)}
            />
            <DialogFooter className="dialog-foot gap-2">
                <Button type="button" variant="neutral" onClick={onDone}>
                    {t('common.cancel')}
                </Button>
                <Button disabled={form.processing} data-test="save-asset">
                    {form.processing && <Spinner />}
                    {t(item ? 'common.save' : `assets.new.${kind}`)}
                </Button>
            </DialogFooter>
        </form>
    );
}

type DialogProps = {
    project: string;
    kind: AssetKind;
    fields: FieldSpec[];
    modules: { prefix: string; name: string }[];
    module: string;
};

/** Hộp tạo hoặc sửa requirement, AMB, RISK: rộng hai cột, bấm ra ngoài không đóng */
export function AssetFormDialog({
    trigger,
    item,
    ...props
}: DialogProps & {
    trigger: ReactNode;
    item: EditableAsset | null;
}) {
    const t = useT();
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <DialogContent
                className="max-h-[92svh] overflow-y-auto sm:max-w-6xl"
                onInteractOutside={(e) => e.preventDefault()}
            >
                <DialogTitle>
                    {item
                        ? t('assets.case_edit', { key: item.key })
                        : t(`assets.new.${props.kind}`)}
                </DialogTitle>
                <DialogDescription>
                    {t(
                        item
                            ? 'assets.case_edit_help'
                            : `assets.new_help.${props.kind}`,
                    )}
                </DialogDescription>
                {open && (
                    <AssetForm
                        {...props}
                        item={item}
                        onDone={() => setOpen(false)}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}

export function CreateAssetButton(props: DialogProps) {
    const t = useT();

    return (
        <AssetFormDialog
            {...props}
            item={null}
            trigger={
                <Button data-test="new-asset">
                    <Plus />
                    {t(`assets.new.${props.kind}`)}
                </Button>
            }
        />
    );
}

/** Nút Sửa và Xoá ở đầu chi tiết */
export function AssetActions({
    canEdit,
    canDelete,
    item,
    ...props
}: DialogProps & {
    canEdit: boolean;
    canDelete: boolean;
    item: EditableAsset;
}) {
    const t = useT();
    const [removing, setRemoving] = useState(false);

    return (
        <>
            {canEdit && (
                <AssetFormDialog
                    {...props}
                    item={item}
                    trigger={
                        <Button
                            variant="outline"
                            size="sm"
                            data-test="edit-asset"
                        >
                            <Pencil />
                            {t('common.edit')}
                        </Button>
                    }
                />
            )}
            {canDelete && (
                <Button
                    variant="ghost-danger"
                    size="sm"
                    data-test="delete-asset"
                    onClick={() => setRemoving(true)}
                >
                    <Trash2 />
                    {t('common.delete')}
                </Button>
            )}
            {removing && (
                <ConfirmDialog
                    title={t('assets.case_delete', { key: item.key })}
                    description={t(`assets.delete_help.${props.kind}`)}
                    confirm={t('common.delete')}
                    onClose={() => setRemoving(false)}
                    onConfirm={() =>
                        router.delete(
                            `/projects/${props.project}/assets/${props.kind}/${item.key}`,
                            {
                                preserveScroll: true,
                                onError: (e) => toast.error(e.form),
                                onFinish: () => setRemoving(false),
                            },
                        )
                    }
                />
            )}
        </>
    );
}
