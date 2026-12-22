import { router } from '@inertiajs/react';
import { Check, X } from 'lucide-react';
import { useState } from 'react';
import ConfirmDialog from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import type { ComboboxOption } from '@/components/ui/combobox';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { formatNumber, useLocale, useT } from '@/lib/i18n';

/**
 * Một thao tác hàng loạt. input: chọn giá trị trong danh sách, gõ chữ, hoặc không cần giá trị.
 * optional: được để trống (bỏ người phụ trách, bỏ Story). danger: gỡ / xoá, nút đỏ và hỏi lại trước.
 */
export type BulkAction = {
    value: string;
    label: string;
    input?: 'select' | 'text';
    options?: ComboboxOption[];
    placeholder?: string;
    optional?: boolean;
    danger?: boolean;
    /** Câu hỏi lại khi danger */
    confirm?: string;
};

/** Chữ "để trống" trong danh sách giá trị của thao tác optional */
const NONE = '__none';

/**
 * Thanh sửa hàng loạt (đợt 4): chọn thao tác, chọn giá trị, Áp dụng. Dùng chung cho test case, requirement, ticket;
 * máy chủ nhận keys, action, value ở url.
 */
export default function BulkActions({
    url,
    keys,
    actions,
    onDone,
}: {
    url: string;
    keys: (string | number)[];
    actions: BulkAction[];
    onDone: () => void;
}) {
    const t = useT();
    const locale = useLocale();
    const [action, setAction] = useState('');
    const [value, setValue] = useState('');
    const [asking, setAsking] = useState(false);
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const count = formatNumber(keys.length, locale);
    const current = actions.find((a) => a.value === action);
    const ready =
        current !== undefined && (!current.input || value.trim() !== '');

    const apply = () => {
        router.post(
            url,
            {
                keys,
                action,
                value: !current?.input || value === NONE ? null : value.trim(),
            },
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => {
                    setBusy(false);
                    setAsking(false);
                },
                onSuccess: () => {
                    setErrors({});
                    setAction('');
                    setValue('');
                    onDone();
                },
                onError: (e) => setErrors(e as Record<string, string>),
            },
        );
    };

    if (actions.length === 0) {
        return null;
    }

    return (
        <div className="grid gap-2">
            <div className="flex flex-wrap items-center gap-2">
                <Combobox
                    id="bulk-action"
                    className="w-auto min-w-[220px]"
                    value={action}
                    placeholder={t('assets.bulk.choose')}
                    options={actions.map((a) => ({
                        value: a.value,
                        label: a.label,
                    }))}
                    onChange={(a) => {
                        setAction(a);
                        setValue('');
                        setErrors({});
                    }}
                />
                {current?.input === 'select' && (
                    <Combobox
                        id="bulk-value"
                        className="w-auto min-w-[200px]"
                        value={value}
                        placeholder={current.placeholder}
                        options={[
                            ...(current.optional
                                ? [
                                      {
                                          value: NONE,
                                          label: t('assets.bulk.none'),
                                      },
                                  ]
                                : []),
                            ...(current.options ?? []),
                        ]}
                        onChange={setValue}
                    />
                )}
                {current?.input === 'text' && (
                    <Input
                        id="bulk-value"
                        className="w-auto min-w-[200px]"
                        value={value}
                        maxLength={100}
                        placeholder={current.placeholder}
                        aria-label={current.label}
                        aria-invalid={
                            errors['tags.0'] || errors.value ? true : undefined
                        }
                        onChange={(e) =>
                            setValue(e.target.value.replace(/\s+/g, ''))
                        }
                    />
                )}
                <Button
                    size="sm"
                    // gỡ, xoá: đỏ như mọi thao tác nguy hiểm
                    variant={current?.danger ? 'destructive' : 'default'}
                    disabled={!ready || busy}
                    data-test="bulk-apply"
                    onClick={() =>
                        current?.danger ? setAsking(true) : apply()
                    }
                >
                    {busy ? <Spinner /> : <Check />}
                    {t('assets.bulk.apply', { count })}
                </Button>
                <Button
                    size="sm"
                    variant="neutral"
                    data-test="bulk-clear"
                    onClick={onDone}
                >
                    <X />
                    {t('assets.bulk.clear')}
                </Button>
            </div>
            <InputError
                message={
                    errors['tags.0'] ??
                    errors.value ??
                    errors.keys ??
                    errors.form
                }
            />
            {asking && current && (
                <ConfirmDialog
                    title={current.label}
                    description={current.confirm ?? ''}
                    confirm={t('assets.bulk.apply', { count })}
                    onClose={() => setAsking(false)}
                    onConfirm={apply}
                />
            )}
        </div>
    );
}
