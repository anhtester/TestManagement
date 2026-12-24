import { useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { typeIcon } from '@/components/tickets/pills';
import InputError from '@/components/input-error';
import SecretWarning from '@/components/tickets/secret-warning';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import { Input } from '@/components/ui/input';
import { useT } from '@/lib/i18n';
import type { TicketStatus, TicketType } from '@/types/ticket';

type Props = {
    project: string;
    /** id của ô, duy nhất trên trang */
    id: string;
    types: TicketType[];
    /** loại chọn sẵn; bỏ trống là Task */
    type?: TicketType;
    parentId?: number | null;
    /** cột Kanban chứa ticket mới */
    status?: TicketStatus;
};

/** Tạo nhanh một dòng: gõ tiêu đề, Enter. Ở lại ô để gõ tiếp ticket sau. */
export default function QuickCreate({
    project,
    id,
    types,
    type,
    parentId = null,
    status,
    autoFocus = false,
    onCancel,
}: Props & { autoFocus?: boolean; onCancel?: () => void }) {
    const t = useT();
    const form = useForm<{ type: TicketType; title: string }>({
        type:
            type && types.includes(type)
                ? type
                : types.includes('task')
                  ? 'task'
                  : types[0],
        title: '',
    });
    const errors = form.errors as Record<string, string | undefined>;

    const create = (accept = false) => {
        form.transform((data) => ({
            ...data,
            parent_id: parentId,
            stay: true,
            ...(status ? { status } : {}),
            ...(accept ? { accept_secret: true } : {}),
        }));
        form.post(`/projects/${project}/tickets`, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => form.reset('title'),
        });
    };

    return (
        <form
            noValidate
            className="grid gap-2"
            onSubmit={(e) => {
                e.preventDefault();

                if (!form.processing) {
                    create();
                }
            }}
            onKeyDown={(e) => {
                if (e.key === 'Escape' && onCancel && !e.defaultPrevented) {
                    onCancel();
                }
            }}
        >
            <div className="flex flex-wrap gap-2">
                <div className={onCancel ? 'w-full' : 'w-full sm:w-44'}>
                    <label htmlFor={`${id}-type`} className="sr-only">
                        {t('audit.field.type')}
                    </label>
                    <Combobox
                        id={`${id}-type`}
                        value={form.data.type}
                        options={types.map((value) => ({
                            value,
                            label: t(`tickets.type.${value}`),
                            icon: typeIcon(value),
                        }))}
                        onChange={(value) =>
                            form.setData('type', value as TicketType)
                        }
                    />
                </div>
                <Input
                    className="flex-1 basis-[200px]"
                    aria-label={t('tickets.quick_title')}
                    placeholder={t('tickets.quick_title')}
                    maxLength={500}
                    required
                    autoFocus={autoFocus}
                    value={form.data.title}
                    aria-invalid={errors.title ? true : undefined}
                    data-test={id}
                    onChange={(e) => form.setData('title', e.target.value)}
                />
                {onCancel && (
                    <Button
                        type="button"
                        variant="neutral"
                        className="ml-auto"
                        onClick={onCancel}
                    >
                        {t('common.cancel')}
                    </Button>
                )}
                <Button variant="soft" disabled={form.processing}>
                    <Plus />
                    {t('tickets.add')}
                </Button>
            </div>
            <InputError
                message={
                    errors.title ??
                    errors.type ??
                    errors.status ??
                    errors.parent_id
                }
            />
            <SecretWarning
                message={errors.secret}
                disabled={form.processing}
                onAccept={() => create(true)}
            />
        </form>
    );
}

/** Nút "Thêm ticket" ở đáy cột Kanban, bấm mới mở ô tạo nhanh */
export function ColumnCreate(props: Props) {
    const t = useT();
    const [open, setOpen] = useState(false);

    return open ? (
        <QuickCreate {...props} autoFocus onCancel={() => setOpen(false)} />
    ) : (
        <Button
            type="button"
            variant="ghost"
            className="w-full"
            data-test={`${props.id}-open`}
            onClick={() => setOpen(true)}
        >
            <Plus />
            {t('tickets.quick_open')}
        </Button>
    );
}
