import { router } from '@inertiajs/react';
import { Pencil, Plus, X } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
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
import { useT } from '@/lib/i18n';

export type RunEnvironment = {
    id: number;
    kind: 'environment' | 'device';
    name: string;
};

const KINDS = ['environment', 'device'] as const;

/** Danh sách môi trường, thiết bị lưu sẵn của dự án: là phần gợi ý khi tạo lần chạy, sửa trong hộp này */
export default function EnvironmentList({
    project,
    environments,
}: {
    project: string;
    environments: RunEnvironment[];
}) {
    const t = useT();
    const [drafts, setDrafts] = useState({ environment: '', device: '' });
    const [errors, setErrors] = useState<Record<string, string | undefined>>(
        {},
    );
    const url = `/projects/${project}/run-environments`;
    const visit = {
        preserveScroll: true,
        preserveState: true,
        only: ['environments'],
    };

    const add = (kind: (typeof KINDS)[number]) => {
        const name = drafts[kind].trim();

        if (name === '') {
            return;
        }

        router.post(
            url,
            { kind, name },
            {
                ...visit,
                onSuccess: () => {
                    setDrafts((d) => ({ ...d, [kind]: '' }));
                    setErrors({});
                },
                onError: (e) => setErrors({ [kind]: e.name }),
            },
        );
    };

    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    data-test="manage-configs"
                >
                    <Pencil />
                    {t('runs.configs_manage')}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>{t('runs.configs')}</DialogTitle>
                <DialogDescription>{t('runs.configs_help')}</DialogDescription>
                {KINDS.map((kind) => (
                    <div className="field" key={kind}>
                        <Label htmlFor={`config-${kind}`}>
                            {t(`runs.${kind}`)}
                        </Label>
                        <div className="flex items-start gap-2">
                            <Input
                                id={`config-${kind}`}
                                maxLength={120}
                                value={drafts[kind]}
                                placeholder={t(`runs.configs_new_${kind}`)}
                                aria-invalid={errors[kind] ? true : undefined}
                                data-test={`config-new-${kind}`}
                                onChange={(e) => {
                                    setDrafts((d) => ({
                                        ...d,
                                        [kind]: e.target.value,
                                    }));
                                    setErrors({});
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
                        <InputError message={errors[kind]} />
                        <ul className="flex flex-wrap gap-2">
                            {environments
                                .filter((e) => e.kind === kind)
                                .map((e) => (
                                    <li
                                        key={e.id}
                                        className="pill pill-no-dot pill-accent"
                                    >
                                        <span className="[overflow-wrap:anywhere]">
                                            {e.name}
                                        </span>
                                        <button
                                            type="button"
                                            className="token__remove"
                                            aria-label={t(
                                                'runs.configs_remove',
                                                { name: e.name },
                                            )}
                                            onClick={() =>
                                                router.delete(
                                                    `${url}/${e.id}`,
                                                    visit,
                                                )
                                            }
                                        >
                                            <X
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                        </button>
                                    </li>
                                ))}
                        </ul>
                    </div>
                ))}
            </DialogContent>
        </Dialog>
    );
}
