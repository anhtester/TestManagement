import { router } from '@inertiajs/react';
import { Check, ChevronDown, Pencil } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import ConfirmDialog from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import type { ComboboxOption } from '@/components/ui/combobox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatNumber, useLocale, useT } from '@/lib/i18n';

/**
 * Một thao tác hàng loạt. input: chọn giá trị trong danh sách, gõ chữ, hoặc không cần giá trị.
 * optional: được để trống (bỏ người phụ trách, bỏ Story). danger: gỡ / xoá, màu đỏ và hỏi lại trước.
 */
export type BulkAction = {
    value: string;
    label: string;
    icon?: ReactNode;
    /** Có nút riêng trên thanh; không khai thì nằm trong menu "Sửa trường" */
    direct?: boolean;
    input?: 'select' | 'text';
    options?: ComboboxOption[];
    placeholder?: string;
    optional?: boolean;
    danger?: boolean;
    /** Câu hỏi lại trước khi làm; danger thì luôn hỏi */
    confirm?: string;
    /** Nút làm sẵn một giá trị (Duyệt): gửi thao tác và giá trị này thay cho value của nút */
    send?: { action: string; value: string };
    /** Màu nút xác nhận khi không phải danger */
    tone?: 'success';
};

/** Chữ "để trống" trong danh sách giá trị của thao tác optional */
const NONE = '__none';

/**
 * Các nút sửa hàng loạt trên BulkBar: thao tác hay dùng có nút riêng, còn lại trong menu Sửa trường; bấm rồi chọn giá trị
 * trong hộp thoại. Dùng chung cho test case, requirement, ticket; máy chủ nhận keys, action, value ở url.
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
    const [current, setCurrent] = useState<BulkAction | null>(null);
    const [value, setValue] = useState('');
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const count = formatNumber(keys.length, locale);
    const error =
        errors['tags.0'] ?? errors.value ?? errors.keys ?? errors.form;
    const close = () => {
        setCurrent(null);
        setErrors({});
    };

    const apply = (action: BulkAction) =>
        router.post(
            url,
            {
                keys,
                action: action.send?.action ?? action.value,
                value: action.send
                    ? action.send.value
                    : !action.input || value === NONE
                      ? null
                      : value.trim(),
            },
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onSuccess: () => {
                    close();
                    onDone();
                },
                onError: (e) => setErrors(e as Record<string, string>),
            },
        );
    const start = (action: BulkAction) => {
        setValue('');
        setErrors({});

        if (action.input || action.danger || action.confirm) {
            setCurrent(action);
        } else {
            apply(action);
        }
    };

    const direct = actions.filter((a) => a.direct);
    const fields = actions.filter((a) => !a.direct);

    return (
        <>
            {direct
                .filter((a) => !a.danger)
                .map((a) => (
                    <Button
                        key={a.value}
                        size="sm"
                        variant="neutral"
                        disabled={busy}
                        data-test={`bulk-${a.value}`}
                        onClick={() => start(a)}
                    >
                        {a.icon}
                        {a.label}
                    </Button>
                ))}
            {fields.length > 0 && (
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <Button
                            size="sm"
                            variant="neutral"
                            disabled={busy}
                            data-test="bulk-fields"
                        >
                            <Pencil />
                            {t('assets.bulk.fields')}
                            <ChevronDown />
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" side="top">
                        {fields.map((a) => (
                            <DropdownMenuItem
                                key={a.value}
                                variant={a.danger ? 'destructive' : 'default'}
                                data-test={`bulk-${a.value}`}
                                onSelect={() => start(a)}
                            >
                                {a.icon}
                                {a.label}
                            </DropdownMenuItem>
                        ))}
                    </DropdownMenuContent>
                </DropdownMenu>
            )}
            {direct
                .filter((a) => a.danger)
                .map((a) => (
                    <Button
                        key={a.value}
                        size="sm"
                        variant="ghost-danger"
                        disabled={busy}
                        data-test={`bulk-${a.value}`}
                        onClick={() => start(a)}
                    >
                        {a.icon}
                        {a.label}
                    </Button>
                ))}
            {!current && error && <InputError message={error} />}
            {current?.input && (
                <Dialog open onOpenChange={(open) => !open && close()}>
                    <DialogContent>
                        <DialogTitle>{current.label}</DialogTitle>
                        <DialogDescription>
                            {t('assets.bulk.apply', { count })}
                        </DialogDescription>
                        <form
                            noValidate
                            className="grid gap-4"
                            onSubmit={(e) => {
                                e.preventDefault();

                                if (value.trim() !== '' && !busy) {
                                    apply(current);
                                }
                            }}
                        >
                            <div className="field">
                                <Label htmlFor="bulk-value">
                                    {current.placeholder ?? current.label}
                                </Label>
                                {current.input === 'select' ? (
                                    <Combobox
                                        id="bulk-value"
                                        value={value}
                                        placeholder={t('common.choose')}
                                        options={[
                                            ...(current.optional
                                                ? [
                                                      {
                                                          value: NONE,
                                                          label: t(
                                                              'assets.bulk.none',
                                                          ),
                                                      },
                                                  ]
                                                : []),
                                            ...(current.options ?? []),
                                        ]}
                                        onChange={setValue}
                                    />
                                ) : (
                                    <Input
                                        id="bulk-value"
                                        value={value}
                                        maxLength={100}
                                        autoFocus
                                        aria-invalid={error ? true : undefined}
                                        onChange={(e) =>
                                            setValue(
                                                e.target.value.replace(
                                                    /\s+/g,
                                                    '',
                                                ),
                                            )
                                        }
                                    />
                                )}
                                <InputError message={error} />
                            </div>
                            <DialogFooter className="gap-2">
                                <Button
                                    type="button"
                                    variant="neutral"
                                    onClick={close}
                                >
                                    {t('common.cancel')}
                                </Button>
                                <Button
                                    disabled={value.trim() === '' || busy}
                                    data-test="bulk-apply"
                                >
                                    {busy ? <Spinner /> : <Check />}
                                    {t('assets.bulk.apply', { count })}
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>
            )}
            {current && !current.input && (
                <ConfirmDialog
                    title={current.label}
                    description={current.confirm ?? ''}
                    confirm={t('assets.bulk.apply', { count })}
                    variant={current.tone}
                    disabled={busy}
                    onClose={close}
                    onConfirm={() => apply(current)}
                >
                    <InputError message={error} />
                </ConfirmDialog>
            )}
        </>
    );
}
