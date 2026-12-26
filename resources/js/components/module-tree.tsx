import { ChevronRight } from 'lucide-react';
import { useState } from 'react';
import FilterSelect from '@/components/filter-select';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import type { TreeGroup, TreeModule } from '@/types/asset';

type Props = {
    tree: TreeModule[];
    module: string;
    group: string;
    onSelect: (module: string, group: string) => void;
    /** Chữ cho nhóm không có tên: "Chưa chia nhóm", "Chưa gắn User Story" */
    noGroup: string;
};

function groupLabel(group: TreeGroup, noGroup: string): string {
    return [group.code, group.name].filter(Boolean).join(' · ') || noGroup;
}

/**
 * Module chưa có mục nào thì không liệt kê (người dùng báo 27-12-2026); đang chọn nó (mở từ link) thì vẫn hiện để biết đang ở
 * đâu. Form tạo mới lấy danh sách module riêng nên vẫn chọn được module trống.
 */
const filled = (tree: TreeModule[], module: string) =>
    tree.filter((m) => m.count > 0 || m.prefix === module);

/** Cây module → nhóm (hoặc User Story) ở màn rộng */
export function ModuleTree({
    tree,
    module,
    group,
    onSelect,
    noGroup,
    label,
}: Props & { label: string }) {
    const t = useT();
    const locale = useLocale();
    // người dùng tự đóng / mở; module đang chọn thì mở sẵn
    const [toggled, setToggled] = useState<Record<string, boolean>>({});
    const total = tree.reduce((n, m) => n + m.count, 0);
    const item = (
        name: string,
        count: number,
        current: boolean,
        onClick: () => void,
    ) => (
        <button
            type="button"
            className="tree__item"
            aria-current={current || undefined}
            onClick={onClick}
        >
            <span className="tree__name">{name}</span>
            <span className="tree__count">{formatNumber(count, locale)}</span>
        </button>
    );

    return (
        <nav aria-label={label} data-test="tree">
            <ul className="tree">
                <li>
                    {item(t('assets.all_modules'), total, module === '', () =>
                        onSelect('', ''),
                    )}
                </li>
                {filled(tree, module).map((m) => {
                    const open = toggled[m.prefix] ?? m.prefix === module;

                    return (
                        <li key={m.prefix}>
                            <div className="tree__row">
                                <button
                                    type="button"
                                    className="tree__toggle"
                                    aria-expanded={open}
                                    aria-label={t(
                                        open
                                            ? 'assets.collapse'
                                            : 'assets.expand',
                                        { name: m.name },
                                    )}
                                    disabled={m.groups.length === 0}
                                    onClick={() =>
                                        setToggled((s) => ({
                                            ...s,
                                            [m.prefix]: !open,
                                        }))
                                    }
                                >
                                    {m.groups.length > 0 && (
                                        <ChevronRight className="size-4" />
                                    )}
                                </button>
                                {item(
                                    m.name,
                                    m.count,
                                    module === m.prefix && group === '',
                                    () => {
                                        setToggled((s) => ({
                                            ...s,
                                            [m.prefix]: true,
                                        }));
                                        onSelect(m.prefix, '');
                                    },
                                )}
                            </div>
                            {open && m.groups.length > 0 && (
                                <ul>
                                    {m.groups.map((g) => (
                                        <li key={g.key}>
                                            {item(
                                                groupLabel(g, noGroup),
                                                g.count,
                                                module === m.prefix &&
                                                    group === g.key,
                                                () => onSelect(m.prefix, g.key),
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </li>
                    );
                })}
            </ul>
        </nav>
    );
}

/** Cùng việc với ModuleTree, dạng hai dropdown cho màn hẹp */
export function ModuleSelects({
    tree,
    module,
    group,
    onSelect,
    noGroup,
    groupTitle,
}: Props & { groupTitle: string }) {
    const t = useT();
    const groups = tree.find((m) => m.prefix === module)?.groups ?? [];

    return (
        <div className="split__compact">
            <FilterSelect
                id="asset-module"
                searchable
                label={t('assets.module')}
                value={module}
                options={filled(tree, module).map((m) => ({
                    value: m.prefix,
                    label: `${m.name} (${m.count})`,
                }))}
                onChange={(next) => onSelect(next, '')}
            />
            {groups.length > 0 && (
                <FilterSelect
                    id="asset-group"
                    searchable
                    label={groupTitle}
                    value={group}
                    options={groups.map((g) => ({
                        value: g.key,
                        label: `${groupLabel(g, noGroup)} (${g.count})`,
                    }))}
                    onChange={(next) => onSelect(module, next)}
                />
            )}
        </div>
    );
}
