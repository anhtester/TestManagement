import { router } from '@inertiajs/react';
import { Pencil, Plus, X } from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatNumber, useLocale, useT } from '@/lib/i18n';

export type RunEnvironment = {
    id: number;
    kind: 'environment' | 'device';
    name: string;
};

export type RunConfig = { environment: string | null; device: string | null };

const KINDS = ['environment', 'device'] as const;

/** Tổ hợp môi trường × thiết bị đã tích: mỗi tổ hợp một lần chạy */
export function configsOf(
    picked: Record<'environment' | 'device', string[]>,
): RunConfig[] {
    const envs = picked.environment.length > 0 ? picked.environment : [null];
    const devices = picked.device.length > 0 ? picked.device : [null];

    if (picked.environment.length === 0 && picked.device.length === 0) {
        return [];
    }

    return envs.flatMap((environment) =>
        devices.map((device) => ({ environment, device })),
    );
}

/**
 * Danh sách môi trường, thiết bị của dự án (như Configuration của TestRail):
 * tích để tạo mỗi tổ hợp một lần chạy, sửa danh sách ngay tại chỗ.
 */
export default function ConfigPicker({
    project,
    environments,
    picked,
    max,
    onChange,
}: {
    project: string;
    environments: RunEnvironment[];
    picked: Record<'environment' | 'device', string[]>;
    max: number;
    onChange: (next: Record<'environment' | 'device', string[]>) => void;
}) {
    const t = useT();
    const locale = useLocale();
    const [managing, setManaging] = useState(false);
    const [drafts, setDrafts] = useState({ environment: '', device: '' });
    const [errors, setErrors] = useState<Record<string, string | undefined>>(
        {},
    );
    const url = `/projects/${project}/run-environments`;
    const count = configsOf(picked).length;

    const toggle = (kind: (typeof KINDS)[number], name: string) =>
        onChange({
            ...picked,
            [kind]: picked[kind].includes(name)
                ? picked[kind].filter((n) => n !== name)
                : [...picked[kind], name],
        });

    const add = (kind: (typeof KINDS)[number]) => {
        const name = drafts[kind].trim();

        if (name === '') {
            return;
        }

        router.post(
            url,
            { kind, name },
            {
                preserveScroll: true,
                preserveState: true,
                only: ['environments'],
                onSuccess: () => {
                    setDrafts((d) => ({ ...d, [kind]: '' }));
                    setErrors((e) => ({ ...e, [kind]: undefined }));
                    onChange({ ...picked, [kind]: [...picked[kind], name] });
                },
                onError: (e) => setErrors((x) => ({ ...x, [kind]: e.name })),
            },
        );
    };

    const remove = (env: RunEnvironment) =>
        router.delete(`${url}/${env.id}`, {
            preserveScroll: true,
            preserveState: true,
            only: ['environments'],
            onSuccess: () =>
                onChange({
                    ...picked,
                    [env.kind]: picked[env.kind].filter((n) => n !== env.name),
                }),
        });

    return (
        <section className="card grid gap-5" data-test="run-configs">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <Heading
                    variant="small"
                    title={t('runs.configs')}
                    description={t('runs.configs_help')}
                />
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    aria-pressed={managing}
                    data-test="manage-configs"
                    onClick={() => {
                        setManaging((m) => !m);
                        setErrors({});
                    }}
                >
                    <Pencil />
                    {t(managing ? 'runs.configs_done' : 'runs.configs_manage')}
                </Button>
            </div>
            {KINDS.map((kind) => {
                const items = environments.filter((e) => e.kind === kind);

                return (
                    <div className="field" key={kind}>
                        <span className="label" id={`config-${kind}`}>
                            {t(`runs.${kind}`)}
                        </span>
                        <div
                            className="flex flex-wrap items-center gap-2"
                            role="group"
                            aria-labelledby={`config-${kind}`}
                        >
                            {items.length === 0 && !managing && (
                                <span className="muted">
                                    {t('runs.configs_empty')}
                                </span>
                            )}
                            {items.map((env) => (
                                <span
                                    key={env.id}
                                    className="inline-flex items-center gap-1"
                                >
                                    <button
                                        type="button"
                                        className="chip [overflow-wrap:anywhere]"
                                        aria-pressed={picked[kind].includes(
                                            env.name,
                                        )}
                                        data-test={`config-${kind}`}
                                        onClick={() => toggle(kind, env.name)}
                                    >
                                        {env.name}
                                    </button>
                                    {managing && (
                                        <Button
                                            type="button"
                                            variant="ghost-danger"
                                            size="icon-sm"
                                            aria-label={t(
                                                'runs.configs_remove',
                                                { name: env.name },
                                            )}
                                            data-tip={t('runs.configs_remove', {
                                                name: env.name,
                                            })}
                                            onClick={() => remove(env)}
                                        >
                                            <X />
                                        </Button>
                                    )}
                                </span>
                            ))}
                        </div>
                        {managing && (
                            <div className="flex flex-wrap items-start gap-2">
                                <Input
                                    className="max-w-sm"
                                    maxLength={120}
                                    value={drafts[kind]}
                                    aria-label={t(`runs.configs_new_${kind}`)}
                                    placeholder={t(`runs.configs_new_${kind}`)}
                                    aria-invalid={
                                        errors[kind] ? true : undefined
                                    }
                                    data-test={`config-new-${kind}`}
                                    onChange={(e) => {
                                        setDrafts((d) => ({
                                            ...d,
                                            [kind]: e.target.value,
                                        }));
                                        setErrors((x) => ({
                                            ...x,
                                            [kind]: undefined,
                                        }));
                                    }}
                                    onKeyDown={(e) => {
                                        if (e.key === 'Enter') {
                                            e.preventDefault();
                                            add(kind);
                                        }
                                    }}
                                />
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={drafts[kind].trim() === ''}
                                    data-test={`config-add-${kind}`}
                                    onClick={() => add(kind)}
                                >
                                    <Plus />
                                    {t('runs.configs_add')}
                                </Button>
                            </div>
                        )}
                        <InputError message={errors[kind]} />
                    </div>
                );
            })}
            {count > max ? (
                <InputError
                    data-test="config-count"
                    message={t('runs.configs_too_many', {
                        count: formatNumber(count, locale),
                        max: formatNumber(max, locale),
                    })}
                />
            ) : (
                count > 0 && (
                    <p className="help" data-test="config-count">
                        {t('runs.configs_count', {
                            count: formatNumber(count, locale),
                        })}
                    </p>
                )
            )}
        </section>
    );
}
