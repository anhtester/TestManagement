import { useForm } from '@inertiajs/react';
import { RotateCcw } from 'lucide-react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatNumber, useLocale, useT } from '@/lib/i18n';

const FIELDS = [
    'deprecated_rows',
    'updated_rows',
    'module_percent',
    'module_min_rows',
] as const;

type Field = (typeof FIELDS)[number];

export type Limits = Record<Field, number>;

function toText(limits: Limits): Record<Field, string> {
    return {
        deprecated_rows: String(limits.deprecated_rows),
        updated_rows: String(limits.updated_rows),
        module_percent: String(limits.module_percent),
        module_min_rows: String(limits.module_min_rows),
    };
}

/** Ngưỡng chờ duyệt của dự án: Project Manager sửa, người khác chỉ xem */
export default function ReviewLimits({
    project,
    limits,
    defaults,
    ranges,
    canEdit,
}: {
    project: string;
    limits: Limits;
    defaults: Limits;
    /** Khoảng cho phép [nhỏ nhất, lớn nhất] của từng ngưỡng */
    ranges: Record<Field, [number, number]>;
    canEdit: boolean;
}) {
    const t = useT();
    const locale = useLocale();
    const form = useForm(toText(limits));
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.patch(`/projects/${project}/review-limits`, {
            preserveScroll: true,
        });
    };

    return (
        <section className="card grid gap-5" data-test="review-limits">
            <Heading
                variant="small"
                title={t('tokens.limits')}
                description={t('tokens.limits_help')}
            />
            {canEdit ? (
                <form onSubmit={submit} className="grid gap-5" noValidate>
                    <div className="grid gap-5 md:grid-cols-2">
                        {FIELDS.map((field) => (
                            <div key={field} className="field">
                                <Label htmlFor={`limit-${field}`}>
                                    {t(`tokens.limits.${field}`)}
                                </Label>
                                <Input
                                    id={`limit-${field}`}
                                    required
                                    data-range={ranges[field].join('-')}
                                    inputMode="numeric"
                                    maxLength={6}
                                    value={form.data[field]}
                                    onChange={(e) =>
                                        form.setData(field, e.target.value)
                                    }
                                    aria-invalid={
                                        form.errors[field] ? true : undefined
                                    }
                                />
                                <InputError message={form.errors[field]} />
                            </div>
                        ))}
                    </div>
                    <p className="help">{t('tokens.limits.module_help')}</p>
                    <div className="form-actions">
                        <Button
                            type="button"
                            variant="neutral"
                            onClick={() => {
                                form.clearErrors();
                                form.setData(toText(defaults));
                            }}
                        >
                            <RotateCcw />
                            {t('tokens.limits.reset')}
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && <Spinner />}
                            {t('common.save')}
                        </Button>
                    </div>
                </form>
            ) : (
                <>
                    <dl className="facts">
                        {FIELDS.map((field) => (
                            <div key={field}>
                                <dt>{t(`tokens.limits.${field}`)}</dt>
                                <dd>{formatNumber(limits[field], locale)}</dd>
                            </div>
                        ))}
                    </dl>
                    <p className="help">{t('tokens.limits.module_help')}</p>
                </>
            )}
        </section>
    );
}
