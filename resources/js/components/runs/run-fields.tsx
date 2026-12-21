import InputError from '@/components/input-error';
import { Combobox } from '@/components/ui/combobox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useT } from '@/lib/i18n';
import type { ModuleRef } from '@/types/ticket';

export type RunValues = {
    name: string;
    module_id: number | null;
    environment: string;
    build: string;
    device: string;
    note: string;
};

type Recent = Partial<Record<'environment' | 'build' | 'device', string[]>>;

/** Thông tin của lần chạy, dùng chung cho màn tạo và hộp sửa */
export default function RunFields({
    values,
    errors,
    modules,
    recent = {},
    onChange,
}: {
    values: RunValues;
    errors: Record<string, string | undefined>;
    modules: ModuleRef[];
    /** Giá trị của các lần chạy gần đây, bấm để điền nhanh */
    recent?: Recent;
    onChange: (next: Partial<RunValues>) => void;
}) {
    const t = useT();

    return (
        <>
            <div className="grid gap-5 sm:grid-cols-2">
                <div className="field">
                    <Label htmlFor="run-name">{t('runs.name')}</Label>
                    <Input
                        id="run-name"
                        required
                        maxLength={255}
                        value={values.name}
                        placeholder={t('runs.name_placeholder')}
                        aria-invalid={errors.name ? true : undefined}
                        onChange={(e) => onChange({ name: e.target.value })}
                    />
                    <InputError message={errors.name} />
                </div>
                <div className="field">
                    <Label htmlFor="run-module-id">{t('assets.module')}</Label>
                    <Combobox
                        id="run-module-id"
                        searchable
                        value={String(values.module_id ?? '')}
                        options={[
                            { value: '', label: t('runs.many_modules') },
                            ...modules.map((m) => ({
                                value: String(m.id),
                                label: `${m.prefix} · ${m.name}`,
                            })),
                        ]}
                        onChange={(id) =>
                            onChange({ module_id: id ? Number(id) : null })
                        }
                    />
                    <InputError message={errors.module_id} />
                </div>
                {(['environment', 'device', 'build'] as const).map((name) => (
                    <div className="field" key={name}>
                        <Label htmlFor={`run-${name}`}>
                            {t(`runs.${name}`)}
                        </Label>
                        <Textarea
                            rows={1}
                            autosize
                            id={`run-${name}`}
                            maxLength={name === 'build' ? 255 : 500}
                            value={values[name]}
                            placeholder={t(`runs.${name}_placeholder`)}
                            aria-invalid={errors[name] ? true : undefined}
                            onChange={(e) =>
                                onChange({
                                    [name]: e.target.value.replace(/\n+/g, ' '),
                                })
                            }
                        />
                        {values[name] === '' &&
                            (recent[name]?.length ?? 0) > 0 && (
                                <span className="flex flex-wrap gap-2">
                                    {recent[name]?.slice(0, 3).map((value) => (
                                        <button
                                            key={value}
                                            type="button"
                                            className="chip text-left [overflow-wrap:anywhere]"
                                            onClick={() =>
                                                onChange({ [name]: value })
                                            }
                                        >
                                            {value}
                                        </button>
                                    ))}
                                </span>
                            )}
                        <InputError message={errors[name]} />
                    </div>
                ))}
            </div>
            <div className="field">
                <Label htmlFor="run-note">{t('runs.note')}</Label>
                <Textarea
                    id="run-note"
                    rows={3}
                    maxLength={20000}
                    value={values.note}
                    placeholder={t('runs.note_placeholder')}
                    onChange={(e) => onChange({ note: e.target.value })}
                />
                <InputError message={errors.note} />
            </div>
        </>
    );
}
