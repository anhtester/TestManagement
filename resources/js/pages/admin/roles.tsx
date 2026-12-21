import { Head, router, usePage } from '@inertiajs/react';
import {
    Copy,
    Lock,
    Pencil,
    Plus,
    RotateCcw,
    Trash2,
    TriangleAlert,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import Heading from '@/components/heading';
import RoleFormDialog, { roleInUrl } from '@/components/role-form-dialog';
import RolePill from '@/components/role-pill';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Combobox } from '@/components/ui/combobox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { RoleRow } from '@/types/role';

type Panel = 'create' | 'duplicate' | 'edit' | 'delete' | null;

const sameSet = (a: string[], b: string[]) =>
    a.length === b.length && a.every((x) => b.includes(x));

/** Có quyền thao tác trên requirement / test case thì phải có quyền xem (server cũng áp luật này) */
const areaOf = (permission: string) =>
    ['requirement', 'test_case'].find((a) => permission.startsWith(`${a}.`));

/** Ô chọn cả nhóm: đủ thì tick, một phần thì gạch ngang */
function CheckAll({
    label,
    items,
    selected,
    disabled,
    onChange,
    test,
}: {
    label: string;
    items: string[];
    selected: string[];
    disabled: boolean;
    onChange: (on: boolean) => void;
    test: string;
}) {
    const count = items.filter((p) => selected.includes(p)).length;
    const all = items.length > 0 && count === items.length;

    return (
        <label className="check font-semibold">
            <Checkbox
                data-test={test}
                checked={all ? true : count > 0 ? 'indeterminate' : false}
                disabled={disabled || items.length === 0}
                onCheckedChange={() => onChange(!all)}
            />
            <span>{label}</span>
        </label>
    );
}

/** Hộp hỏi lại trước khi làm việc không quay lại được */
function ConfirmDialog({
    title,
    description,
    confirm,
    disabled,
    onConfirm,
    onClose,
}: {
    title: string;
    description: string;
    confirm: string;
    disabled?: boolean;
    onConfirm: () => void;
    onClose: () => void;
}) {
    const t = useT();

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogTitle>{title}</DialogTitle>
                <DialogDescription>{description}</DialogDescription>
                <DialogFooter className="gap-2">
                    <Button variant="neutral" onClick={onClose}>
                        {t('common.cancel')}
                    </Button>
                    <Button
                        variant="destructive"
                        data-test="confirm"
                        disabled={disabled}
                        onClick={onConfirm}
                    >
                        {confirm}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

/**
 * Vai trò và quyền (docs/PLAN.md mục 9.1): danh sách vai trò bên trái, quyền của vai trò đang chọn bên phải.
 * Sửa trên trang trước, bấm Lưu mới áp dụng cho mọi project; sửa dở nhiều vai trò thì lưu một lượt.
 */
export default function AdminRoles({
    roles,
    groups,
    locked,
    dangerous,
}: {
    roles: RoleRow[];
    groups: Record<string, string[]>;
    locked: string[];
    dangerous: string[];
}) {
    const t = useT();
    const locale = useLocale();
    const { url } = usePage();
    const [current, setCurrent] = useState(roleInUrl(url) ?? '');
    const [edits, setEdits] = useState<Record<string, string[]>>({});
    const [panel, setPanel] = useState<Panel>(null);
    const [saving, setSaving] = useState(false);
    const [leaveTo, setLeaveTo] = useState<URL | null>(null);
    const allowLeave = useRef(false);

    const role = roles.find((r) => r.name === current) ?? roles[0];
    const permissionsOf = (r: RoleRow) => edits[r.name] ?? r.permissions;
    const isChanged = (r: RoleRow) => !sameSet(permissionsOf(r), r.permissions);
    const changed = roles.filter(isChanged);
    const dirty = changed.length > 0;
    const selected = permissionsOf(role);
    const all = Object.values(groups).flat();
    const editable = (items: string[]) =>
        items.filter((p) => !locked.includes(p));
    const name = (r: RoleRow) => t(`roles.${r.name}`);
    const close = () => setPanel(null);

    // rời trang khi chưa lưu thì hỏi lại
    useEffect(() => {
        if (!dirty) {
            return;
        }

        const stop = router.on('before', (event) => {
            const { visit } = event.detail;

            if (
                allowLeave.current ||
                visit.method !== 'get' ||
                visit.prefetch
            ) {
                return;
            }

            event.preventDefault();
            setLeaveTo(visit.url);
        });
        const warn = (e: BeforeUnloadEvent) => e.preventDefault();
        window.addEventListener('beforeunload', warn);

        return () => {
            stop();
            window.removeEventListener('beforeunload', warn);
        };
    }, [dirty]);

    const setSelected = (next: string[]) =>
        setEdits((e) => ({ ...e, [role.name]: next }));

    const toggleOne = (permission: string, on: boolean) => {
        const area = areaOf(permission);

        if (on) {
            const add = area ? [permission, `${area}.view`] : [permission];
            setSelected([...new Set([...selected, ...add])]);

            return;
        }

        // bỏ quyền xem thì bỏ luôn các quyền thao tác của phần đó
        const dropArea = area !== undefined && permission === `${area}.view`;
        setSelected(
            selected.filter((p) =>
                dropArea ? areaOf(p) !== area : p !== permission,
            ),
        );
    };

    const toggleMany = (items: string[], on: boolean) => {
        const target = editable(items);

        setSelected(
            on
                ? [...new Set([...selected, ...target])]
                : selected.filter((p) => !target.includes(p)),
        );
    };

    const save = () =>
        router.patch(
            '/admin/roles',
            {
                roles: Object.fromEntries(
                    changed.map((r) => [r.name, permissionsOf(r)]),
                ),
            },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: () => setEdits({}),
            },
        );

    const remove = () => {
        close();
        router.delete(`/admin/roles/${role.id}`, {
            preserveState: true,
            onSuccess: () =>
                setEdits((e) =>
                    Object.fromEntries(
                        Object.entries(e).filter(([k]) => k !== role.name),
                    ),
                ),
        });
    };

    const count = (r: RoleRow) =>
        t('admin.roles.granted_count', {
            count: permissionsOf(r).length,
            total: all.length,
        });

    return (
        <>
            <Head title={t('nav.roles')} />
            <div className="p-4 md:p-6">
                <Heading
                    title={t('nav.roles')}
                    description={t('admin.roles.description')}
                    action={
                        <Button
                            variant="outline"
                            data-test="add-role"
                            onClick={() => setPanel('create')}
                        >
                            <Plus />
                            {t('admin.roles.add')}
                        </Button>
                    }
                />
                <div className="grid items-start gap-6 lg:grid-cols-[300px_minmax(0,1fr)]">
                    <div className="field lg:hidden">
                        <Label htmlFor="role-shown">
                            {t('admin.roles.list')}
                        </Label>
                        <Combobox
                            id="role-shown"
                            value={role.name}
                            onChange={setCurrent}
                            options={roles.map((r) => ({
                                value: r.name,
                                label: isChanged(r)
                                    ? `${name(r)} (${t('admin.roles.unsaved')})`
                                    : name(r),
                            }))}
                        />
                    </div>
                    <nav
                        className="card hidden gap-1 !p-3 lg:sticky lg:top-20 lg:grid lg:max-h-[calc(100svh-6rem)] lg:overflow-y-auto"
                        aria-label={t('admin.roles.list')}
                    >
                        {roles.map((r) => (
                            <button
                                key={r.name}
                                type="button"
                                data-test={`role-${r.name}`}
                                aria-current={r.name === role.name || undefined}
                                onClick={() => setCurrent(r.name)}
                                className="grid cursor-pointer justify-items-start gap-1 rounded-[10px] p-3 text-left hover:bg-[var(--sunken)] aria-[current]:bg-[var(--accent-bg)]"
                            >
                                <RolePill role={r.name} />
                                <span className="text-[var(--muted)]">
                                    {t('admin.roles.members', {
                                        count: formatNumber(r.members, locale),
                                    })}
                                    {' · '}
                                    {count(r)}
                                </span>
                                {isChanged(r) && (
                                    <span className="font-semibold">
                                        {t('admin.roles.unsaved')}
                                    </span>
                                )}
                            </button>
                        ))}
                    </nav>

                    <section
                        className="card grid gap-5"
                        data-test="role-detail"
                    >
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <div className="grid min-w-0 gap-1">
                                <h3 className="flex flex-wrap items-center gap-2 break-words">
                                    {name(role)}
                                    <span className="tag">
                                        {t(
                                            role.built_in
                                                ? 'admin.roles.built_in'
                                                : 'admin.roles.custom',
                                        )}
                                    </span>
                                </h3>
                                <p className="muted break-words">
                                    {t(`roles.${role.name}_help`)}
                                </p>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    data-test="duplicate-role"
                                    onClick={() => setPanel('duplicate')}
                                >
                                    <Copy />
                                    {t('admin.roles.duplicate')}
                                </Button>
                                {role.defaults !== null ? (
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        data-test="reset-role"
                                        disabled={
                                            saving ||
                                            sameSet(selected, role.defaults)
                                        }
                                        onClick={() =>
                                            setSelected(role.defaults ?? [])
                                        }
                                    >
                                        <RotateCcw />
                                        {t('admin.roles.reset')}
                                    </Button>
                                ) : (
                                    <>
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            data-test="edit-role"
                                            onClick={() => setPanel('edit')}
                                        >
                                            <Pencil />
                                            {t('admin.roles.edit')}
                                        </Button>
                                        <Button
                                            variant="ghost-danger"
                                            size="sm"
                                            data-test="delete-role"
                                            onClick={() => setPanel('delete')}
                                        >
                                            <Trash2 />
                                            {t('admin.roles.delete')}
                                        </Button>
                                    </>
                                )}
                            </div>
                        </div>

                        <div className="flex flex-wrap items-center justify-between gap-3 border-y border-[var(--border)] py-3">
                            <CheckAll
                                test="check-all"
                                label={t('admin.roles.all')}
                                items={editable(all)}
                                selected={selected}
                                disabled={saving}
                                onChange={(on) => toggleMany(all, on)}
                            />
                            <span className="text-[var(--muted)]">
                                {count(role)}
                            </span>
                        </div>

                        {Object.entries(groups).map(([group, items]) => (
                            <fieldset
                                key={group}
                                className="grid gap-3 border-b border-[var(--border)] pb-5"
                            >
                                <legend className="sr-only">
                                    {t(`perm.group.${group}`)}
                                </legend>
                                <CheckAll
                                    test={`group-${group}`}
                                    label={t(`perm.group.${group}`)}
                                    items={editable(items)}
                                    selected={selected}
                                    disabled={saving}
                                    onChange={(on) => toggleMany(items, on)}
                                />
                                <div className="grid gap-x-6 gap-y-3 pl-8 md:grid-cols-2">
                                    {items.map((p) => (
                                        <label
                                            key={p}
                                            className={cn(
                                                'check',
                                                dangerous.includes(p) &&
                                                    'text-[var(--fail)]',
                                            )}
                                        >
                                            <Checkbox
                                                data-test={p}
                                                checked={selected.includes(p)}
                                                disabled={
                                                    locked.includes(p) || saving
                                                }
                                                onCheckedChange={(on) =>
                                                    toggleOne(p, on === true)
                                                }
                                            />
                                            <span>
                                                {t(`perm.${p}`)}
                                                {dangerous.includes(p) && (
                                                    <TriangleAlert
                                                        className="ml-2 inline size-4 text-[var(--fail)]"
                                                        aria-label={t(
                                                            'admin.roles.dangerous',
                                                        )}
                                                    />
                                                )}
                                                {locked.includes(p) && (
                                                    <Lock
                                                        className="ml-2 inline size-4 text-[var(--muted)]"
                                                        aria-label={t(
                                                            'admin.roles.locked',
                                                        )}
                                                    />
                                                )}
                                            </span>
                                        </label>
                                    ))}
                                </div>
                            </fieldset>
                        ))}

                        <div className="muted grid gap-1">
                            <p className="flex items-start gap-2">
                                <TriangleAlert
                                    className="mt-1 size-4 shrink-0 text-[var(--fail)]"
                                    aria-hidden="true"
                                />
                                {t('admin.roles.dangerous_help')}
                            </p>
                            <p className="flex items-start gap-2">
                                <Lock
                                    className="mt-1 size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                {t('admin.roles.locked_help')}
                            </p>
                            <p>{t('admin.roles.help')}</p>
                        </div>

                        {/* danh sách dài: hàng nút luôn nằm trong tầm mắt */}
                        <div className="form-actions sticky bottom-0 z-10 border-t border-[var(--border)] bg-[var(--surface)] py-3">
                            {dirty && (
                                <>
                                    <span
                                        role="status"
                                        className="font-semibold"
                                    >
                                        {t('admin.roles.pending', {
                                            names: changed.map(name).join(', '),
                                        })}
                                    </span>
                                    <Button
                                        variant="neutral"
                                        data-test="discard-roles"
                                        disabled={saving}
                                        onClick={() => setEdits({})}
                                    >
                                        {t('admin.roles.discard')}
                                    </Button>
                                </>
                            )}
                            <Button
                                data-test="save-roles"
                                disabled={!dirty || saving}
                                onClick={save}
                            >
                                {saving && <Spinner />}
                                {t('common.save')}
                            </Button>
                        </div>
                    </section>
                </div>
            </div>

            {(panel === 'create' ||
                panel === 'duplicate' ||
                panel === 'edit') && (
                <RoleFormDialog
                    editing={panel === 'edit' ? role : undefined}
                    source={panel === 'duplicate' ? role : undefined}
                    roles={roles}
                    onClose={close}
                    onCreated={setCurrent}
                />
            )}
            {panel === 'delete' && (
                <ConfirmDialog
                    title={t('admin.roles.delete')}
                    description={
                        role.members > 0
                            ? t('admin.roles.in_use')
                            : t('admin.roles.delete_confirm', {
                                  name: name(role),
                              })
                    }
                    confirm={t('admin.roles.delete')}
                    disabled={role.members > 0}
                    onConfirm={remove}
                    onClose={close}
                />
            )}
            {leaveTo && (
                <ConfirmDialog
                    title={t('admin.roles.leave_title')}
                    description={t('admin.roles.leave')}
                    confirm={t('admin.roles.discard')}
                    onConfirm={() => {
                        allowLeave.current = true;
                        router.visit(leaveTo);
                    }}
                    onClose={() => setLeaveTo(null)}
                />
            )}
        </>
    );
}

AdminRoles.layout = {
    breadcrumbs: [{ title: 'nav.roles', href: '/admin/roles' }],
};
