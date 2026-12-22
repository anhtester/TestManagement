import { router } from '@inertiajs/react';
import { Check, X } from 'lucide-react';
import { useState } from 'react';
import ConfirmDialog from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import type { ProjectAbilities } from '@/types/project';

type Action =
    | 'priority'
    | 'add_tag'
    | 'remove_tag'
    | 'review'
    | 'deprecate'
    | 'restore'
    | 'delete';

/** Thao tác gỡ / xoá: hỏi lại trước khi làm (số mục lớn dễ bấm nhầm) */
const DANGER: Action[] = ['deprecate', 'delete'];

/**
 * Sửa hàng loạt các test case đã tích (đợt 4, tham khảo TestRail, Xray): chọn thao tác, chọn giá trị, Áp dụng.
 * Máy chủ ghi thành một lô nên thông báo có nút Hoàn tác cả lô.
 */
export default function TestCaseBulk({
    url,
    keys,
    tags,
    can,
    canReview,
    onDone,
}: {
    url: string;
    keys: string[];
    tags: string[];
    can: ProjectAbilities;
    canReview: boolean;
    onDone: () => void;
}) {
    const t = useT();
    const locale = useLocale();
    const [action, setAction] = useState<Action | ''>('');
    const [value, setValue] = useState('');
    const [asking, setAsking] = useState(false);
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const count = formatNumber(keys.length, locale);

    const actions: Action[] = [
        ...(can.editTestCases
            ? ([
                  'priority',
                  'add_tag',
                  'remove_tag',
                  'deprecate',
                  'restore',
              ] as const)
            : []),
        ...(canReview ? (['review'] as const) : []),
        ...(can.deleteTestCases ? (['delete'] as const) : []),
    ];
    const needsValue = ['priority', 'add_tag', 'remove_tag', 'review'].includes(
        action,
    );
    const ready = action !== '' && (!needsValue || value.trim() !== '');

    const apply = () => {
        router.post(
            `${url}/bulk`,
            { keys, action, value: needsValue ? value.trim() : null },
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
                        value: a,
                        label: t(`assets.bulk.action.${a}`),
                    }))}
                    onChange={(a) => {
                        setAction(a as Action);
                        setValue('');
                        setErrors({});
                    }}
                />
                {action === 'priority' && (
                    <Combobox
                        id="bulk-value"
                        className="w-auto min-w-[180px]"
                        value={value}
                        placeholder="Priority"
                        options={['critical', 'high', 'medium', 'low'].map(
                            (v) => ({
                                value: v,
                                label: t(`assets.level.${v}`),
                            }),
                        )}
                        onChange={setValue}
                    />
                )}
                {action === 'review' && (
                    <Combobox
                        id="bulk-value"
                        className="w-auto min-w-[180px]"
                        value={value}
                        placeholder={t('audit.field.review_status')}
                        options={['draft', 'in_review', 'approved'].map(
                            (v) => ({
                                value: v,
                                label: t(`audit.value.${v}`),
                            }),
                        )}
                        onChange={setValue}
                    />
                )}
                {action === 'remove_tag' && (
                    <Combobox
                        id="bulk-value"
                        searchable
                        className="w-auto min-w-[180px]"
                        value={value}
                        placeholder="Tag"
                        options={tags.map((v) => ({ value: v, label: v }))}
                        onChange={setValue}
                    />
                )}
                {action === 'add_tag' && (
                    <Input
                        id="bulk-value"
                        className="w-auto min-w-[180px]"
                        value={value}
                        maxLength={100}
                        placeholder="@Smoke"
                        aria-label="Tag"
                        aria-invalid={errors['tags.0'] ? true : undefined}
                        onChange={(e) =>
                            setValue(e.target.value.replace(/\s+/g, ''))
                        }
                    />
                )}
                <Button
                    size="sm"
                    // gỡ, xoá: đỏ như mọi thao tác nguy hiểm
                    variant={
                        DANGER.includes(action as Action)
                            ? 'destructive'
                            : 'default'
                    }
                    disabled={!ready || busy}
                    data-test="bulk-apply"
                    onClick={() =>
                        DANGER.includes(action as Action)
                            ? setAsking(true)
                            : apply()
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
            {asking && (
                <ConfirmDialog
                    title={t(`assets.bulk.action.${action}`)}
                    description={t(`assets.bulk.confirm.${action}`, { count })}
                    confirm={t('assets.bulk.apply', { count })}
                    onClose={() => setAsking(false)}
                    onConfirm={apply}
                />
            )}
        </div>
    );
}
