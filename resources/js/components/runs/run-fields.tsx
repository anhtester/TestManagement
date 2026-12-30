import TokenField from '@/components/assets/token-field';
import RichText from '@/components/editor/rich-text';
import InputError from '@/components/input-error';
import DeviceDialog from '@/components/runs/device-dialog';
import MoreFields from '@/components/more-fields';
import { Combobox } from '@/components/ui/combobox';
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

/** Màn tạo: chọn được nhiều môi trường, thiết bị; mỗi tổ hợp một lần chạy */
export type RunChoices = Partial<
    Record<
        'environment' | 'browser' | 'mobile',
        { value: string[]; suggestions: string[] }
    >
>;

/** Thông tin của lần chạy, dùng chung cho màn tạo và hộp sửa */
export default function RunFields({
    values,
    errors,
    modules,
    choices,
    onChoose,
    onChange,
}: {
    values: RunValues;
    errors: Record<string, string | undefined>;
    modules: ModuleRef[];
    /** Không truyền (hộp sửa) thì mỗi ô là một dòng chữ */
    choices?: RunChoices;
    onChoose?: (kind: keyof RunChoices, value: string[]) => void;
    onChange: (next: Partial<RunValues>) => void;
}) {
    const t = useT();

    return (
        <>
            <div className="grid gap-5 sm:grid-cols-2">
                <div className="field">
                    <Label htmlFor="run-name">{t('runs.name')}</Label>
                    <Textarea
                        id="run-name"
                        rows={1}
                        autosize
                        required
                        maxLength={255}
                        value={values.name}
                        placeholder={t('runs.name_placeholder')}
                        aria-invalid={errors.name ? true : undefined}
                        onChange={(e) =>
                            // tên là một dòng: dán nhiều dòng thì nối lại
                            onChange({
                                name: e.target.value.replace(/\n+/g, ' '),
                            })
                        }
                        onKeyDown={(e) => {
                            if (
                                e.key === 'Enter' &&
                                !e.nativeEvent.isComposing
                            ) {
                                e.preventDefault();
                                e.currentTarget.form?.requestSubmit();
                            }
                        }}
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
                {choices &&
                    (['environment', 'browser', 'mobile'] as const).map(
                        (kind) =>
                            choices[kind] && (
                                <div className="field" key={kind}>
                                    <Label htmlFor={`run-${kind}`}>
                                        {t(
                                            kind === 'environment'
                                                ? 'runs.environment'
                                                : `devices.${kind}`,
                                        )}
                                    </Label>
                                    <TokenField
                                        id={`run-${kind}`}
                                        value={choices[kind].value}
                                        complete={/\S/}
                                        suggestions={choices[
                                            kind
                                        ].suggestions.map((value) => ({
                                            value,
                                        }))}
                                        placeholder={t(
                                            kind === 'environment'
                                                ? 'runs.environment_placeholder'
                                                : `devices.${kind}_placeholder`,
                                        )}
                                        onChange={(value) =>
                                            onChoose?.(kind, value)
                                        }
                                    />
                                    {kind === 'mobile' && (
                                        <DeviceDialog
                                            onAdd={(label) =>
                                                onChoose?.(kind, [
                                                    ...new Set([
                                                        ...(choices.mobile
                                                            ?.value ?? []),
                                                        label,
                                                    ]),
                                                ])
                                            }
                                        />
                                    )}
                                </div>
                            ),
                    )}
                {(choices
                    ? (['build'] as const)
                    : (['environment', 'device', 'build'] as const)
                ).map((name) => (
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
                        <InputError message={errors[name]} />
                    </div>
                ))}
            </div>
            <MoreFields
                name="run"
                remember={!!choices}
                filled={values.note !== ''}
                error={!!errors.note}
            >
                <RichText
                    id="run-note"
                    label={t('runs.note')}
                    rows={3}
                    maxLength={20000}
                    value={values.note}
                    placeholder={t('runs.note_placeholder')}
                    error={errors.note}
                    onChange={(note) => onChange({ note })}
                />
            </MoreFields>
        </>
    );
}
