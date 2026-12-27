import { Form, Link } from '@inertiajs/react';
import { KeyRound, Undo2, UserMinus } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import NoManagerNote from '@/components/no-manager-note';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Combobox } from '@/components/ui/combobox';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useT } from '@/lib/i18n';

type Project = { id: number; code: string; name: string };
type Row = Project & {
    roles: string[];
    /** Vai trò đang có; rỗng là dự án vừa thêm trong hộp này */
    saved: string[];
    /** Đang là Project Manager duy nhất */
    last_manager: boolean;
    removing: boolean;
};

const same = (a: string[], b: string[]) =>
    a.length === b.length && a.every((x) => b.includes(x));

/** Quản trị → Người dùng: vai trò của một người ở mọi dự án, lưu một lần */
export default function UserRolesDialog({
    user,
    projects,
    roles,
    onClose,
}: {
    user: {
        id: number;
        name: string;
        email: string;
        is_admin: boolean;
        projects: (Project & { roles: string[]; last_manager: boolean })[];
    };
    projects: Project[];
    roles: string[];
    onClose: () => void;
}) {
    const t = useT();
    const [rows, setRows] = useState<Row[]>(() =>
        user.projects.map((p) => ({ ...p, saved: p.roles, removing: false })),
    );
    const change = (id: number, next: Partial<Row>) =>
        setRows((all) => all.map((r) => (r.id === id ? { ...r, ...next } : r)));
    const others = projects.filter((p) => !rows.some((r) => r.id === p.id));
    // chỉ gửi dự án có thay đổi: không đè lên việc người khác vừa làm ở dự án kia
    const changed = rows.filter((r) => r.removing || !same(r.roles, r.saved));
    const missing = rows.some((r) => !r.removing && r.roles.length === 0);

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="sm:max-w-2xl" data-test="user-roles">
                <DialogTitle>{t('projects.member_roles_edit')}</DialogTitle>
                <DialogDescription>
                    {t('admin.users.roles_help', { name: user.name })}
                </DialogDescription>
                {user.is_admin && (
                    <p className="callout callout-blue">
                        {t('admin.users.roles_admin')}
                    </p>
                )}
                <Form
                    noValidate
                    action={`/admin/users/${user.id}/projects`}
                    method="put"
                    transform={() => ({
                        projects: changed.map((r) => ({
                            id: r.id,
                            roles: r.removing ? [] : r.roles,
                        })),
                    })}
                    onSuccess={onClose}
                    options={{ preserveScroll: true }}
                    className="grid gap-5"
                >
                    {({ processing, errors }) => (
                        <>
                            {rows.length === 0 && (
                                <p className="text-[var(--muted)]">
                                    {t('admin.users.roles_none')}
                                </p>
                            )}
                            {rows.map((r) => {
                                const at = changed.indexOf(r);

                                return (
                                    <fieldset
                                        key={r.id}
                                        className="grid gap-3 rounded-[var(--radius-md)] border border-[var(--border)] p-4"
                                        data-test={`user-roles-${r.code}`}
                                    >
                                        <legend className="sr-only">
                                            {t('admin.users.roles_of', {
                                                project: r.code,
                                            })}
                                        </legend>
                                        <div className="flex items-center gap-3">
                                            <span className="flex min-w-0 flex-1 flex-wrap items-center gap-2 font-semibold">
                                                <span className="code-chip">
                                                    {r.code}
                                                </span>
                                                {r.name}
                                            </span>
                                            <span className="flex flex-none gap-1">
                                                {/* Project Manager có đủ quyền, không bật tắt từng quyền */}
                                                {!r.removing &&
                                                    r.saved.length > 0 &&
                                                    !r.saved.includes(
                                                        'project_manager',
                                                    ) && (
                                                        <Button
                                                            asChild
                                                            variant="ghost"
                                                            size="icon"
                                                        >
                                                            <Link
                                                                href={`/projects/${r.code}/members?q=${encodeURIComponent(user.name)}`}
                                                                aria-label={t(
                                                                    'admin.users.roles_detail',
                                                                    {
                                                                        project:
                                                                            r.code,
                                                                    },
                                                                )}
                                                                data-tip={t(
                                                                    'admin.users.roles_detail',
                                                                    {
                                                                        project:
                                                                            r.code,
                                                                    },
                                                                )}
                                                            >
                                                                <KeyRound />
                                                            </Link>
                                                        </Button>
                                                    )}
                                                <Button
                                                    type="button"
                                                    variant={
                                                        r.removing
                                                            ? 'ghost'
                                                            : 'ghost-danger'
                                                    }
                                                    size="icon"
                                                    aria-label={t(
                                                        r.removing
                                                            ? 'admin.users.roles_undo'
                                                            : 'admin.users.roles_remove',
                                                        { project: r.code },
                                                    )}
                                                    data-tip={t(
                                                        r.removing
                                                            ? 'admin.users.roles_undo'
                                                            : 'admin.users.roles_remove',
                                                        { project: r.code },
                                                    )}
                                                    data-test={`user-roles-remove-${r.code}`}
                                                    onClick={() =>
                                                        r.saved.length === 0
                                                            ? setRows((all) =>
                                                                  all.filter(
                                                                      (x) =>
                                                                          x.id !==
                                                                          r.id,
                                                                  ),
                                                              )
                                                            : change(r.id, {
                                                                  removing:
                                                                      !r.removing,
                                                                  roles: r.saved,
                                                              })
                                                    }
                                                >
                                                    {r.removing ? (
                                                        <Undo2 />
                                                    ) : (
                                                        <UserMinus />
                                                    )}
                                                </Button>
                                            </span>
                                        </div>
                                        {r.removing && (
                                            <span className="pill pill-red pill-no-dot justify-self-start">
                                                {t(
                                                    'admin.users.roles_removing',
                                                )}
                                            </span>
                                        )}
                                        {!r.removing && (
                                            <div className="flex flex-wrap gap-x-6 gap-y-2">
                                                {roles.map((role) => (
                                                    <label
                                                        key={role}
                                                        className="check"
                                                        data-tip={t(
                                                            `roles.${role}_help`,
                                                        )}
                                                    >
                                                        <Checkbox
                                                            checked={r.roles.includes(
                                                                role,
                                                            )}
                                                            onCheckedChange={(
                                                                on,
                                                            ) =>
                                                                change(r.id, {
                                                                    roles: on
                                                                        ? [
                                                                              ...r.roles,
                                                                              role,
                                                                          ]
                                                                        : r.roles.filter(
                                                                              (
                                                                                  x,
                                                                              ) =>
                                                                                  x !==
                                                                                  role,
                                                                          ),
                                                                })
                                                            }
                                                        />
                                                        <span>
                                                            {t(`roles.${role}`)}
                                                        </span>
                                                    </label>
                                                ))}
                                            </div>
                                        )}
                                        {r.last_manager &&
                                            (r.removing ||
                                                (r.roles.length > 0 &&
                                                    !r.roles.includes(
                                                        'project_manager',
                                                    ))) && <NoManagerNote />}
                                        <InputError
                                            message={
                                                !r.removing &&
                                                r.roles.length === 0
                                                    ? t(
                                                          'admin.users.roles_empty',
                                                      )
                                                    : at >= 0
                                                      ? (errors[
                                                            `projects.${at}.roles`
                                                        ] ??
                                                        errors[
                                                            `projects.${at}.id`
                                                        ])
                                                      : undefined
                                            }
                                        />
                                    </fieldset>
                                );
                            })}
                            {others.length > 0 && (
                                <div className="field">
                                    <Label htmlFor="user-roles-add">
                                        {t('admin.users.roles_add')}
                                    </Label>
                                    <Combobox
                                        id="user-roles-add"
                                        searchable
                                        value=""
                                        placeholder={t(
                                            'admin.users.roles_pick',
                                        )}
                                        options={others.map((p) => ({
                                            value: String(p.id),
                                            label: `${p.code} · ${p.name}`,
                                        }))}
                                        onChange={(id) => {
                                            const p = others.find(
                                                (x) => String(x.id) === id,
                                            );

                                            if (p) {
                                                setRows((all) => [
                                                    ...all,
                                                    {
                                                        ...p,
                                                        roles: ['qa'],
                                                        saved: [],
                                                        last_manager: false,
                                                        removing: false,
                                                    },
                                                ]);
                                            }
                                        }}
                                    />
                                </div>
                            )}
                            <DialogFooter className="gap-2">
                                <DialogClose asChild>
                                    <Button type="button" variant="neutral">
                                        {t('common.cancel')}
                                    </Button>
                                </DialogClose>
                                <Button
                                    type="submit"
                                    data-test="user-roles-save"
                                    disabled={
                                        processing ||
                                        changed.length === 0 ||
                                        missing
                                    }
                                >
                                    {processing && <Spinner />}
                                    {t('common.save')}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
