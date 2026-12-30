import { usePage } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import CodeText from '@/components/code-text';
import InputError from '@/components/input-error';
import ModuleDialog from '@/components/module-dialog';
import { Combobox } from '@/components/ui/combobox';
import { Label } from '@/components/ui/label';
import { useT } from '@/lib/i18n';
import type { ProjectAbilities } from '@/types/project';

/**
 * Ô chọn module khi tạo test case, requirement. Chưa có module cần dùng thì thêm luôn tại đây rồi tự chọn, không phải bỏ dở
 * form để sang trang Tổng quan (người dùng yêu cầu 30-12-2026: mọi việc nằm trên một màn hình).
 */
export default function ModuleField({
    id,
    project,
    value,
    modules,
    error,
    onChange,
}: {
    id: string;
    project: string;
    value: string;
    modules: { prefix: string; name: string }[];
    error?: string;
    onChange: (prefix: string) => void;
}) {
    const t = useT();
    const { can } = usePage<{ can?: ProjectAbilities }>().props;
    const known = useRef(modules.map((m) => m.prefix));
    const pick = useRef(onChange);

    useEffect(() => {
        pick.current = onChange;
    });

    // vừa thêm một module: chọn sẵn nó
    useEffect(() => {
        const added = modules.filter((m) => !known.current.includes(m.prefix));
        known.current = modules.map((m) => m.prefix);

        if (added.length === 1) {
            pick.current(added[0].prefix);
        }
    }, [modules]);

    return (
        <div className="field">
            <Label htmlFor={id}>{t('assets.module')}</Label>
            <Combobox
                id={id}
                searchable
                value={value}
                placeholder={t('common.choose')}
                options={modules.map((m) => ({
                    value: m.prefix,
                    label: `${m.prefix} · ${m.name}`,
                }))}
                onChange={onChange}
            />
            <InputError message={error} />
            <p className="help">{t('assets.id_auto')}</p>
            {can?.manageModules ? (
                // form thêm module nằm trong form này: gửi nó thì không được gửi luôn form ngoài
                <div onSubmit={(e) => e.stopPropagation()}>
                    <ModuleDialog small project={project} />
                </div>
            ) : (
                modules.length === 0 && (
                    <div className="callout callout-amber">
                        <CodeText text={t('assets.no_modules')} />
                    </div>
                )
            )}
        </div>
    );
}
