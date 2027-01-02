import { Form, Head, Link, router } from '@inertiajs/react';
import HScroll from '@/components/h-scroll';
import { useSortedRows } from '@/hooks/use-sort';
import SortTh from '@/components/sort-th';
import { tableWidth } from '@/lib/utils';
import {
    Ban,
    CircleCheck,
    Eye,
    EyeOff,
    KeyRound,
    Mail,
    MoreHorizontal,
    Pencil,
    Shield,
    ShieldOff,
    UserPlus,
} from 'lucide-react';
import { useState } from 'react';
import ConfirmDialog from '@/components/confirm-dialog';
import FilterBar from '@/components/filter-bar';
import FilterSelect from '@/components/filter-select';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import RolePill from '@/components/role-pill';
import UserRolesDialog from '@/components/user-roles-dialog';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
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
    DialogTrigger,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useFilters } from '@/hooks/use-filters';
import { useInitials } from '@/hooks/use-initials';
import { formatDate, useLocale, useT } from '@/lib/i18n';

type UserRow = {
    id: number;
    name: string;
    email: string;
    avatar: string | null;
    is_admin: boolean;
    can_view_all: boolean;
    status: 'active' | 'invited' | 'disabled';
    invited_at: string | null;
    projects: {
        id: number;
        code: string;
        name: string;
        roles: string[];
        last_manager: boolean;
    }[];
    is_self: boolean;
};

type ProjectOption = { id: number; code: string; name: string };

const STATUS_DOT = {
    active: 'status-dot--on',
    invited: 'status-dot--wait',
    disabled: 'status-dot--off',
} as const;

function CreateUserDialog({
    projects,
    roles,
    passwordRules,
}: {
    projects: ProjectOption[];
    roles: string[];
    passwordRules: string;
}) {
    const t = useT();
    const [open, setOpen] = useState(false);
    // '' là chưa vào dự án nào: thêm sau, hoặc không bao giờ (ví dụ CEO)
    const [projectId, setProjectId] = useState('');
    const [selected, setSelected] = useState<string[]>(['qa']);
    // có mật khẩu thì tài khoản dùng được ngay; để trống thì gửi email mời
    const [password, setPassword] = useState('');
    const [viewAll, setViewAll] = useState(false);
    const ready = password !== '';
    const toggle = (next: boolean) => {
        setOpen(next);
        setPassword('');
        setProjectId('');
        setViewAll(false);
    };

    return (
        <Dialog open={open} onOpenChange={toggle}>
            <DialogTrigger asChild>
                <Button data-test="create-user">
                    <UserPlus />
                    {t('admin.users.create')}
                </Button>
            </DialogTrigger>
            <DialogContent className="sm:max-w-xl">
                <DialogTitle>{t('admin.users.create')}</DialogTitle>
                <DialogDescription>
                    {t('admin.users.create_help')}
                </DialogDescription>
                <Form
                    noValidate
                    action="/admin/users"
                    method="post"
                    transform={(data) => ({
                        ...data,
                        project_id: Number(projectId) || null,
                        roles: projectId === '' ? [] : selected,
                        can_view_all: viewAll,
                    })}
                    onSuccess={() => toggle(false)}
                    resetOnSuccess
                    className="grid gap-5"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-5 sm:grid-cols-2">
                                <div className="field">
                                    <Label htmlFor="u-name">
                                        {t('auth.name')}
                                    </Label>
                                    <Input
                                        id="u-name"
                                        name="name"
                                        required
                                        maxLength={255}
                                        placeholder={t('auth.name_placeholder')}
                                        aria-invalid={
                                            errors.name ? true : undefined
                                        }
                                    />
                                    <InputError message={errors.name} />
                                </div>
                                <div className="field">
                                    <Label htmlFor="u-email">
                                        {t('auth.email')}
                                    </Label>
                                    <Input
                                        id="u-email"
                                        name="email"
                                        type="email"
                                        required
                                        maxLength={255}
                                        placeholder="email@example.com"
                                        aria-invalid={
                                            errors.email ? true : undefined
                                        }
                                    />
                                    <InputError message={errors.email} />
                                </div>
                            </div>
                            {projects.length > 0 && (
                                <div className="field">
                                    <Label htmlFor="u-project">
                                        {t('admin.users.project')}{' '}
                                        <span className="font-normal text-[var(--muted)]">
                                            ({t('settings.profile.optional')})
                                        </span>
                                    </Label>
                                    <Combobox
                                        id="u-project"
                                        searchable
                                        value={projectId}
                                        onChange={setProjectId}
                                        options={[
                                            {
                                                value: '',
                                                label: t(
                                                    'admin.users.no_project',
                                                ),
                                            },
                                            ...projects.map((p) => ({
                                                value: String(p.id),
                                                label: `${p.code} · ${p.name}`,
                                            })),
                                        ]}
                                    />
                                    <InputError message={errors.project_id} />
                                </div>
                            )}
                            {projectId !== '' && (
                                <fieldset className="field">
                                    <legend className="label mb-2">
                                        {t('projects.roles')}
                                    </legend>
                                    <div className="grid gap-2 sm:grid-cols-2">
                                        {roles.map((r) => (
                                            <label key={r} className="check">
                                                <Checkbox
                                                    checked={selected.includes(
                                                        r,
                                                    )}
                                                    onCheckedChange={(c) =>
                                                        setSelected((s) =>
                                                            c
                                                                ? [...s, r]
                                                                : s.filter(
                                                                      (x) =>
                                                                          x !==
                                                                          r,
                                                                  ),
                                                        )
                                                    }
                                                />
                                                <span>
                                                    <span className="font-semibold">
                                                        {t(`roles.${r}`)}
                                                    </span>
                                                    <span className="block text-[var(--muted)]">
                                                        {t(`roles.${r}_help`)}
                                                    </span>
                                                </span>
                                            </label>
                                        ))}
                                    </div>
                                    <InputError
                                        message={
                                            errors.roles ?? errors['roles.0']
                                        }
                                    />
                                </fieldset>
                            )}
                            <label className="check">
                                <Checkbox
                                    checked={viewAll}
                                    data-test="u-view-all"
                                    onCheckedChange={(c) =>
                                        setViewAll(c === true)
                                    }
                                />
                                <span>
                                    <span className="font-semibold">
                                        {t('roles.view_all')}
                                    </span>
                                    <span className="block text-[var(--muted)]">
                                        {t('roles.view_all_help')}
                                    </span>
                                </span>
                            </label>
                            <div className="field">
                                <Label htmlFor="u-password">
                                    {t('admin.users.password')}
                                </Label>
                                <PasswordInput
                                    id="u-password"
                                    name="password"
                                    value={password}
                                    onChange={(e) =>
                                        setPassword(e.target.value)
                                    }
                                    autoComplete="new-password"
                                    passwordrules={passwordRules}
                                    placeholder={t(
                                        'admin.users.password_placeholder',
                                    )}
                                    aria-describedby="u-password-note"
                                    aria-invalid={
                                        errors.password ? true : undefined
                                    }
                                />
                                <InputError message={errors.password} />
                            </div>
                            <p
                                id="u-password-note"
                                className="callout callout-blue"
                            >
                                {ready ? (
                                    <KeyRound
                                        className="size-5 flex-none"
                                        aria-hidden="true"
                                    />
                                ) : (
                                    <Mail
                                        className="size-5 flex-none"
                                        aria-hidden="true"
                                    />
                                )}
                                {t(
                                    ready
                                        ? 'admin.users.password_note'
                                        : 'admin.users.invite_note',
                                )}
                            </p>
                            <DialogFooter className="gap-2">
                                <DialogClose asChild>
                                    <Button type="button" variant="neutral">
                                        {t('common.cancel')}
                                    </Button>
                                </DialogClose>
                                <Button
                                    type="submit"
                                    disabled={
                                        processing ||
                                        (projectId !== '' &&
                                            selected.length === 0)
                                    }
                                >
                                    {processing && <Spinner />}
                                    {t(
                                        ready
                                            ? 'admin.users.create'
                                            : 'admin.users.create_submit',
                                    )}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

export default function AdminUsers({
    users,
    projects,
    roles,
    filters,
    passwordRules,
}: {
    users: UserRow[];
    projects: ProjectOption[];
    roles: string[];
    filters: Record<'q' | 'status' | 'project' | 'role', string>;
    passwordRules: string;
}) {
    const t = useT();
    const locale = useLocale();
    const getInitials = useInitials();
    const rows = useSortedRows(users, {
        user: (u) => u.name,
        status: (u) => t(`admin.users.status.${u.status}`),
    });
    const f = useFilters('/admin/users', filters);
    const post = (url: string) =>
        router.post(url, {}, { preserveScroll: true });
    const setViewAll = (id: number, allowed: boolean) =>
        router.put(
            `/admin/users/${id}/view-all`,
            { allowed },
            { preserveScroll: true },
        );
    // cấp, gỡ quyền Admin và khoá tài khoản tác động ngay: hỏi lại trước
    const [confirming, setConfirming] = useState<{
        action: 'make_admin' | 'remove_admin' | 'grant_view_all' | 'disable';
        user: (typeof users)[number];
    } | null>(null);
    const [editing, setEditing] = useState<UserRow | null>(null);

    return (
        <>
            <Head title={t('nav.users')} />
            <div className="p-4 md:p-6">
                <Heading
                    title={t('nav.users')}
                    description={t('admin.users.description')}
                    action={
                        <CreateUserDialog
                            projects={projects}
                            roles={roles}
                            passwordRules={passwordRules}
                        />
                    }
                />
                <section className="card grid gap-4">
                    <FilterBar
                        id="users"
                        search={{
                            id: 'user-q',
                            value: f.q,
                            placeholder: t('common.search_people'),
                            onChange: f.setQ,
                            onSubmit: () => f.apply({}),
                        }}
                        active={f.active}
                        onClear={f.filtered ? f.clear : undefined}
                    >
                        <FilterSelect
                            id="users-status"
                            label={t('admin.users.status_col')}
                            value={filters.status}
                            options={Object.keys(STATUS_DOT).map((value) => ({
                                value,
                                label: t(`admin.users.status.${value}`),
                            }))}
                            onChange={(status) => f.apply({ status })}
                        />
                        <FilterSelect
                            id="users-project"
                            searchable
                            label={t('admin.users.project')}
                            value={filters.project}
                            options={[
                                {
                                    value: 'none',
                                    label: t('admin.users.no_project'),
                                },
                                ...projects.map((p) => ({
                                    value: p.code,
                                    label: `${p.code} · ${p.name}`,
                                })),
                            ]}
                            onChange={(project) => f.apply({ project })}
                        />
                        <FilterSelect
                            id="users-role"
                            label={t('projects.roles')}
                            value={filters.role}
                            options={['admin', 'view_all', ...roles].map(
                                (value) => ({
                                    value,
                                    label: t(`roles.${value}`),
                                }),
                            )}
                            onChange={(role) => f.apply({ role })}
                        />
                    </FilterBar>
                    <HScroll className="table-wrap">
                        <table
                            className="table"
                            style={{ minWidth: tableWidth(760) }}
                        >
                            <thead>
                                <tr>
                                    <SortTh column="user" local>
                                        {t('admin.users.user')}
                                    </SortTh>
                                    <SortTh column="status" local>
                                        {t('admin.users.status_col')}
                                    </SortTh>
                                    <th scope="col">
                                        {t('admin.users.projects')}
                                    </th>
                                    <th scope="col">
                                        <span className="sr-only">
                                            {t('common.actions')}
                                        </span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {rows.map((u) => (
                                    <tr key={u.id} data-test={`user-${u.id}`}>
                                        <td className="min-w-[18em]">
                                            <div className="flex items-center gap-3">
                                                <Avatar className="size-9 flex-none rounded-full">
                                                    {u.avatar && (
                                                        <AvatarImage
                                                            src={u.avatar}
                                                            alt={u.name}
                                                        />
                                                    )}
                                                    <AvatarFallback className="rounded-full bg-[var(--accent-bg)] font-semibold text-[var(--accent)]">
                                                        {getInitials(u.name)}
                                                    </AvatarFallback>
                                                </Avatar>
                                                <div className="grid min-w-0">
                                                    <span className="flex flex-wrap items-center gap-2 font-semibold">
                                                        {u.name}
                                                        {u.is_admin && (
                                                            <RolePill role="admin" />
                                                        )}
                                                        {u.can_view_all && (
                                                            <RolePill role="view_all" />
                                                        )}
                                                    </span>
                                                    <span className="break-all text-[var(--muted)]">
                                                        {u.email}
                                                    </span>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <span
                                                className={`status-dot ${STATUS_DOT[u.status]}`}
                                            >
                                                {t(
                                                    `admin.users.status.${u.status}`,
                                                )}
                                            </span>
                                            {u.status === 'invited' &&
                                                u.invited_at && (
                                                    <span className="block text-[var(--muted)]">
                                                        {t(
                                                            'admin.users.invited_on',
                                                            {
                                                                date: formatDate(
                                                                    u.invited_at,
                                                                    locale,
                                                                ),
                                                            },
                                                        )}
                                                    </span>
                                                )}
                                        </td>
                                        <td>
                                            <div className="grid gap-1">
                                                {u.projects.length === 0 && (
                                                    <span className="text-[var(--muted)]">
                                                        -
                                                    </span>
                                                )}
                                                {u.projects.map((p) => (
                                                    <div
                                                        key={p.code}
                                                        className="flex flex-wrap items-center gap-2"
                                                    >
                                                        <Link
                                                            href={`/projects/${p.code}/members`}
                                                            className="code-chip"
                                                        >
                                                            {p.code}
                                                        </Link>
                                                        {p.roles.map((r) => (
                                                            <RolePill
                                                                key={r}
                                                                role={r}
                                                            />
                                                        ))}
                                                    </div>
                                                ))}
                                            </div>
                                        </td>
                                        <td>
                                            <div className="flex justify-end gap-1">
                                                {projects.length > 0 && (
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        aria-label={t(
                                                            'projects.member_roles_edit',
                                                        )}
                                                        data-tip={t(
                                                            'projects.member_roles_edit',
                                                        )}
                                                        data-test={`user-roles-${u.id}`}
                                                        data-tour="user-roles"
                                                        onClick={() =>
                                                            setEditing(u)
                                                        }
                                                    >
                                                        <Pencil />
                                                    </Button>
                                                )}
                                                {!u.is_self && (
                                                    <DropdownMenu>
                                                        <DropdownMenuTrigger
                                                            asChild
                                                        >
                                                            <Button
                                                                variant="ghost"
                                                                size="icon"
                                                                aria-label={t(
                                                                    'common.actions',
                                                                )}
                                                                data-test={`user-actions-${u.id}`}
                                                                data-tour="user-actions"
                                                            >
                                                                <MoreHorizontal />
                                                            </Button>
                                                        </DropdownMenuTrigger>
                                                        <DropdownMenuContent
                                                            align="end"
                                                            collisionPadding={8}
                                                        >
                                                            {u.status ===
                                                                'invited' && (
                                                                <DropdownMenuItem
                                                                    onSelect={() =>
                                                                        post(
                                                                            `/admin/users/${u.id}/resend`,
                                                                        )
                                                                    }
                                                                >
                                                                    <Mail />
                                                                    {t(
                                                                        'admin.users.resend',
                                                                    )}
                                                                </DropdownMenuItem>
                                                            )}
                                                            {!u.is_admin && (
                                                                <DropdownMenuItem
                                                                    data-test="user-view-all"
                                                                    onSelect={() =>
                                                                        u.can_view_all
                                                                            ? setViewAll(
                                                                                  u.id,
                                                                                  false,
                                                                              )
                                                                            : setConfirming(
                                                                                  {
                                                                                      action: 'grant_view_all',
                                                                                      user: u,
                                                                                  },
                                                                              )
                                                                    }
                                                                >
                                                                    {u.can_view_all ? (
                                                                        <EyeOff />
                                                                    ) : (
                                                                        <Eye />
                                                                    )}
                                                                    {t(
                                                                        u.can_view_all
                                                                            ? 'admin.users.revoke_view_all'
                                                                            : 'admin.users.grant_view_all',
                                                                    )}
                                                                </DropdownMenuItem>
                                                            )}
                                                            <DropdownMenuItem
                                                                onSelect={() =>
                                                                    setConfirming(
                                                                        {
                                                                            action: u.is_admin
                                                                                ? 'remove_admin'
                                                                                : 'make_admin',
                                                                            user: u,
                                                                        },
                                                                    )
                                                                }
                                                            >
                                                                {u.is_admin ? (
                                                                    <ShieldOff />
                                                                ) : (
                                                                    <Shield />
                                                                )}
                                                                {t(
                                                                    u.is_admin
                                                                        ? 'admin.users.remove_admin'
                                                                        : 'admin.users.make_admin',
                                                                )}
                                                            </DropdownMenuItem>
                                                            <DropdownMenuItem
                                                                variant={
                                                                    u.status ===
                                                                    'disabled'
                                                                        ? 'default'
                                                                        : 'destructive'
                                                                }
                                                                onSelect={() =>
                                                                    u.status ===
                                                                    'disabled'
                                                                        ? post(
                                                                              `/admin/users/${u.id}/toggle-disabled`,
                                                                          )
                                                                        : setConfirming(
                                                                              {
                                                                                  action: 'disable',
                                                                                  user: u,
                                                                              },
                                                                          )
                                                                }
                                                            >
                                                                {u.status ===
                                                                'disabled' ? (
                                                                    <CircleCheck />
                                                                ) : (
                                                                    <Ban />
                                                                )}
                                                                {t(
                                                                    u.status ===
                                                                        'disabled'
                                                                        ? 'admin.users.enable'
                                                                        : 'admin.users.disable',
                                                                )}
                                                            </DropdownMenuItem>
                                                        </DropdownMenuContent>
                                                    </DropdownMenu>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                                {users.length === 0 && (
                                    <tr>
                                        <td colSpan={4}>
                                            <div className="empty">
                                                {t('common.no_results')}
                                            </div>
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </HScroll>
                </section>
            </div>
            {editing && (
                <UserRolesDialog
                    user={editing}
                    projects={projects}
                    roles={roles}
                    onClose={() => setEditing(null)}
                />
            )}
            {confirming && (
                <ConfirmDialog
                    title={t(`admin.users.${confirming.action}`)}
                    description={t(`admin.users.${confirming.action}_confirm`, {
                        email: confirming.user.email,
                    })}
                    confirm={t(`admin.users.${confirming.action}`)}
                    variant={
                        confirming.action === 'make_admin' ||
                        confirming.action === 'grant_view_all'
                            ? 'success'
                            : 'destructive'
                    }
                    onClose={() => setConfirming(null)}
                    onConfirm={() => {
                        if (confirming.action === 'grant_view_all') {
                            setViewAll(confirming.user.id, true);
                        } else {
                            post(
                                `/admin/users/${confirming.user.id}/toggle-${confirming.action === 'disable' ? 'disabled' : 'admin'}`,
                            );
                        }
                        setConfirming(null);
                    }}
                />
            )}
        </>
    );
}

AdminUsers.layout = {
    breadcrumbs: [{ title: 'nav.users', href: '/admin/users' }],
};
