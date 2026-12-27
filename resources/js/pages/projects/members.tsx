import { Form, Head, router } from '@inertiajs/react';
import HScroll from '@/components/h-scroll';
import { useSortedRows } from '@/hooks/use-sort';
import SortTh from '@/components/sort-th';
import { tableWidth } from '@/lib/utils';
import {
    KeyRound,
    MailPlus,
    Pencil,
    Plus,
    RotateCcw,
    Send,
    UserMinus,
} from 'lucide-react';
import { useState } from 'react';
import FilterBar from '@/components/filter-bar';
import FilterSelect from '@/components/filter-select';
import InputError from '@/components/input-error';
import NoManagerNote from '@/components/no-manager-note';
import RolePill from '@/components/role-pill';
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
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { useFilters } from '@/hooks/use-filters';
import { useInitials } from '@/hooks/use-initials';
import ProjectLayout from '@/layouts/project-layout';
import { useT } from '@/lib/i18n';
import { personOption } from '@/lib/people';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';

type Permission = { default: boolean; effective: boolean; grantable: boolean };
type Member = {
    id: number;
    name: string;
    email: string;
    avatar: string | null;
    job_title: string | null;
    disabled: boolean;
    /** Đã gửi lời mời, chưa đặt mật khẩu */
    invited: boolean;
    roles: string[];
    /** Đang là Project Manager duy nhất */
    last_manager: boolean;
    permissions: Record<string, Permission> | null;
};

type Props = {
    project: ProjectSummary;
    can: ProjectAbilities;
    filters: Record<'q' | 'role' | 'status', string>;
    members: Member[];
    roles: string[];
    permissions: string[];
    candidates: { id: number; name: string; email: string }[];
    /** Mời được cả người chưa có tài khoản */
    canInvite: boolean;
    me: number;
};

function IconAction({
    label,
    children,
}: {
    label: string;
    children: React.ReactElement;
}) {
    return (
        <Tooltip>
            <TooltipTrigger asChild>{children}</TooltipTrigger>
            <TooltipContent>{label}</TooltipContent>
        </Tooltip>
    );
}

function RoleChecks({
    roles,
    value,
    onChange,
    allowManager,
}: {
    roles: string[];
    value: string[];
    onChange: (v: string[]) => void;
    allowManager: boolean;
}) {
    const t = useT();

    return (
        <div className="grid gap-2 sm:grid-cols-2">
            {roles
                .filter((r) => allowManager || r !== 'project_manager')
                .map((r) => (
                    <label key={r} className="check">
                        <Checkbox
                            checked={value.includes(r)}
                            onCheckedChange={(c) =>
                                onChange(
                                    c
                                        ? [...value, r]
                                        : value.filter((x) => x !== r),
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
    );
}

function AddMemberDialog({
    project,
    roles,
    candidates,
    allowManager,
}: Pick<Props, 'project' | 'roles' | 'candidates'> & {
    allowManager: boolean;
}) {
    const t = useT();
    const [open, setOpen] = useState(false);
    const [userId, setUserId] = useState('');
    const [selected, setSelected] = useState<string[]>(['qa']);
    const toggle = (next: boolean) => {
        if (next) {
            setUserId('');
            setSelected(['qa']);
        }

        setOpen(next);
    };

    return (
        <Dialog open={open} onOpenChange={toggle}>
            <DialogTrigger asChild>
                <Button data-test="add-member">
                    <Plus />
                    {t('projects.member_add')}
                </Button>
            </DialogTrigger>
            <DialogContent className="sm:max-w-xl">
                <DialogTitle>{t('projects.member_add')}</DialogTitle>
                <DialogDescription>
                    {t('projects.member_add_help')}
                </DialogDescription>
                <Form
                    noValidate
                    action={`/projects/${project.code}/members`}
                    method="post"
                    transform={() => ({
                        user_id: Number(userId) || null,
                        roles: selected,
                    })}
                    onSuccess={() => setOpen(false)}
                    options={{ preserveScroll: true }}
                    className="grid gap-5"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="field">
                                <Label htmlFor="member-user">
                                    {t('projects.member_user')}
                                </Label>
                                <Combobox
                                    id="member-user"
                                    searchable
                                    value={userId}
                                    onChange={setUserId}
                                    placeholder={t('projects.member_pick')}
                                    options={candidates.map((u) =>
                                        personOption(u, t),
                                    )}
                                />
                                {candidates.length === 0 && (
                                    <p className="help">
                                        {t('projects.member_no_candidates')}
                                    </p>
                                )}
                                <InputError message={errors.user_id} />
                            </div>
                            <fieldset className="field">
                                <legend className="label mb-2">
                                    {t('projects.roles')}
                                </legend>
                                <RoleChecks
                                    roles={roles}
                                    value={selected}
                                    onChange={setSelected}
                                    allowManager={allowManager}
                                />
                                <InputError
                                    message={errors.roles ?? errors['roles.0']}
                                />
                            </fieldset>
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
                                        userId === '' ||
                                        selected.length === 0
                                    }
                                >
                                    {processing && <Spinner />}
                                    {t('projects.member_add')}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

/** Mời bằng email, nhiều người một lần */
function InviteDialog({
    project,
    roles,
    allowManager,
    canInvite,
}: Pick<Props, 'project' | 'roles' | 'canInvite'> & {
    allowManager: boolean;
}) {
    const t = useT();
    const [open, setOpen] = useState(false);
    const [emails, setEmails] = useState('');
    const [selected, setSelected] = useState<string[]>(['qa']);
    const toggle = (next: boolean) => {
        if (next) {
            setEmails('');
            setSelected(['qa']);
        }

        setOpen(next);
    };

    return (
        <Dialog open={open} onOpenChange={toggle}>
            <DialogTrigger asChild>
                <Button
                    variant="outline"
                    data-test="invite-members"
                    data-tour="member-invite"
                >
                    <MailPlus />
                    {t('projects.invite')}
                </Button>
            </DialogTrigger>
            <DialogContent className="sm:max-w-xl">
                <DialogTitle>{t('projects.invite')}</DialogTitle>
                <DialogDescription>
                    {t(
                        canInvite
                            ? 'projects.invite_help'
                            : 'projects.invite_help_known',
                    )}
                </DialogDescription>
                <Form
                    noValidate
                    action={`/projects/${project.code}/members/invite`}
                    method="post"
                    transform={() => ({ emails, roles: selected })}
                    onSuccess={() => setOpen(false)}
                    options={{ preserveScroll: true }}
                    className="grid gap-5"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="field">
                                <Label htmlFor="invite-emails">
                                    {t('projects.invite_emails')}
                                </Label>
                                <Textarea
                                    autosize
                                    rows={2}
                                    id="invite-emails"
                                    autoComplete="off"
                                    spellCheck={false}
                                    value={emails}
                                    placeholder="lan@congty.vn, minh@congty.vn"
                                    aria-describedby="invite-emails-help"
                                    aria-invalid={
                                        errors.emails ? true : undefined
                                    }
                                    onChange={(e) => setEmails(e.target.value)}
                                />
                                <p id="invite-emails-help" className="help">
                                    {t('projects.invite_emails_help')}
                                </p>
                                <InputError message={errors.emails} />
                            </div>
                            <fieldset className="field">
                                <legend className="label mb-2">
                                    {t('projects.roles')}
                                </legend>
                                <RoleChecks
                                    roles={roles}
                                    value={selected}
                                    onChange={setSelected}
                                    allowManager={allowManager}
                                />
                                <InputError
                                    message={errors.roles ?? errors['roles.0']}
                                />
                            </fieldset>
                            <DialogFooter className="gap-2">
                                <DialogClose asChild>
                                    <Button type="button" variant="neutral">
                                        {t('common.cancel')}
                                    </Button>
                                </DialogClose>
                                <Button
                                    type="submit"
                                    data-test="invite-send"
                                    disabled={
                                        processing ||
                                        emails.trim() === '' ||
                                        selected.length === 0
                                    }
                                >
                                    {processing && <Spinner />}
                                    {t('projects.invite_send')}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

function EditRolesDialog({
    project,
    member,
    roles,
    allowManager,
}: {
    project: ProjectSummary;
    member: Member;
    roles: string[];
    allowManager: boolean;
}) {
    const t = useT();
    const [open, setOpen] = useState(false);
    const [selected, setSelected] = useState<string[]>(member.roles);

    return (
        <Dialog
            open={open}
            onOpenChange={(o) => {
                setOpen(o);
                setSelected(member.roles);
            }}
        >
            <IconAction label={t('projects.member_roles_edit')}>
                <DialogTrigger asChild>
                    <Button
                        variant="ghost"
                        size="icon"
                        aria-label={t('projects.member_roles_edit')}
                    >
                        <Pencil />
                    </Button>
                </DialogTrigger>
            </IconAction>
            <DialogContent className="sm:max-w-xl">
                <DialogTitle>{t('projects.member_roles_edit')}</DialogTitle>
                <DialogDescription>
                    {member.name} · {member.email}
                </DialogDescription>
                <Form
                    noValidate
                    action={`/projects/${project.code}/members/${member.id}`}
                    method="patch"
                    transform={() => ({ roles: selected })}
                    onSuccess={() => setOpen(false)}
                    options={{ preserveScroll: true }}
                    className="grid gap-5"
                >
                    {({ processing, errors }) => (
                        <>
                            <RoleChecks
                                roles={roles}
                                value={selected}
                                onChange={setSelected}
                                allowManager={allowManager}
                            />
                            {member.last_manager &&
                                selected.length > 0 &&
                                !selected.includes('project_manager') && (
                                    <NoManagerNote />
                                )}
                            <InputError
                                message={errors.roles ?? errors['roles.0']}
                            />
                            <DialogFooter className="gap-2">
                                <DialogClose asChild>
                                    <Button type="button" variant="neutral">
                                        {t('common.cancel')}
                                    </Button>
                                </DialogClose>
                                <Button
                                    type="submit"
                                    disabled={
                                        processing || selected.length === 0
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

function PermissionsDialog({
    project,
    member,
    permissions,
}: {
    project: ProjectSummary;
    member: Member;
    permissions: string[];
}) {
    const t = useT();
    const matrix = member.permissions ?? {};
    const changed = permissions.filter(
        (p) => matrix[p] && matrix[p].effective !== matrix[p].default,
    ).length;

    const toggle = (permission: string, allowed: boolean) =>
        router.post(
            `/projects/${project.code}/members/${member.id}/permission`,
            { permission, allowed },
            { preserveScroll: true, preserveState: true },
        );

    return (
        <Dialog>
            <IconAction label={t('projects.permissions')}>
                <DialogTrigger asChild>
                    <Button
                        variant="ghost"
                        size="icon"
                        aria-label={t('projects.permissions')}
                        data-test={`permissions-${member.id}`}
                    >
                        <KeyRound />
                    </Button>
                </DialogTrigger>
            </IconAction>
            <DialogContent className="sm:max-w-2xl">
                <DialogTitle>
                    {t('projects.permissions_of', { name: member.name })}
                </DialogTitle>
                <DialogDescription>
                    {t('projects.permissions_help')}
                </DialogDescription>
                {permissions.some(
                    (p) =>
                        matrix[p] &&
                        !matrix[p].effective &&
                        !matrix[p].grantable,
                ) && <p className="help">{t('projects.perm_locked')}</p>}
                <div className="grid max-h-[55vh] gap-1 overflow-y-auto pr-1">
                    {permissions.map((p) => {
                        const state = matrix[p];

                        if (!state) {
                            return null;
                        }

                        const custom = state.effective !== state.default;

                        return (
                            <div
                                key={p}
                                className="flex items-start justify-between gap-2 rounded-[8px] px-2 py-1.5 hover:bg-[var(--sunken)]"
                            >
                                <Switch
                                    checked={state.effective}
                                    disabled={
                                        !state.effective && !state.grantable
                                    }
                                    onChange={(v) => toggle(p, v)}
                                    className="flex-1 text-left"
                                    label={
                                        <>
                                            {t(`perm.${p}`)}
                                            <span className="help block">
                                                {t(`perm.${p}_help`)}
                                            </span>
                                        </>
                                    }
                                    data-test={`perm-${p}`}
                                />
                                {custom && (
                                    <span className="pill pill-amber pill-no-dot">
                                        {t(
                                            state.effective
                                                ? 'projects.perm_added'
                                                : 'projects.perm_removed',
                                        )}
                                    </span>
                                )}
                            </div>
                        );
                    })}
                </div>
                <DialogFooter className="gap-2">
                    {changed > 0 && (
                        <Button
                            type="button"
                            variant="outline"
                            className="sm:mr-auto"
                            onClick={() =>
                                router.post(
                                    `/projects/${project.code}/members/${member.id}/reset`,
                                    {},
                                    {
                                        preserveScroll: true,
                                        preserveState: true,
                                    },
                                )
                            }
                        >
                            <RotateCcw />
                            {t('projects.permissions_reset_button')}
                        </Button>
                    )}
                    <DialogClose asChild>
                        <Button type="button" variant="neutral">
                            {t('common.close')}
                        </Button>
                    </DialogClose>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function RemoveMemberDialog({
    project,
    member,
}: {
    project: ProjectSummary;
    member: Member;
}) {
    const t = useT();
    const [processing, setProcessing] = useState(false);

    return (
        <Dialog>
            <IconAction label={t('projects.member_remove')}>
                <DialogTrigger asChild>
                    <Button
                        variant="ghost-danger"
                        size="icon"
                        aria-label={t('projects.member_remove')}
                    >
                        <UserMinus />
                    </Button>
                </DialogTrigger>
            </IconAction>
            <DialogContent>
                <DialogTitle>{`${t('projects.member_remove')}?`}</DialogTitle>
                <DialogDescription>
                    {t('projects.member_remove_text', {
                        name: member.name,
                        project: project.code,
                    })}
                </DialogDescription>
                {member.last_manager && <NoManagerNote />}
                <DialogFooter className="gap-2">
                    <DialogClose asChild>
                        <Button type="button" variant="neutral">
                            {t('common.cancel')}
                        </Button>
                    </DialogClose>
                    <Button
                        variant="destructive"
                        disabled={processing}
                        onClick={() =>
                            router.delete(
                                `/projects/${project.code}/members/${member.id}`,
                                {
                                    preserveScroll: true,
                                    onStart: () => setProcessing(true),
                                    onFinish: () => setProcessing(false),
                                },
                            )
                        }
                    >
                        {processing && <Spinner />}
                        {t('projects.member_remove')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

export default function ProjectMembers({
    project,
    can,
    filters,
    members,
    roles,
    permissions,
    candidates,
    canInvite,
    me,
}: Props) {
    const t = useT();
    const getInitials = useInitials();
    const f = useFilters(`/projects/${project.code}/members`, filters);
    const rows = useSortedRows(members, {
        member: (m) => m.name,
        roles: (m) => m.roles.join(' '),
    });

    return (
        <>
            <Head title={`${t('projects.tab.members')} · ${project.code}`} />
            <ProjectLayout
                project={project}
                can={can}
                action={
                    can.manageMembers ? (
                        <>
                            <InviteDialog
                                project={project}
                                roles={roles}
                                allowManager={can.assignManager}
                                canInvite={canInvite}
                            />
                            <AddMemberDialog
                                project={project}
                                roles={roles}
                                candidates={candidates}
                                allowManager={can.assignManager}
                            />
                        </>
                    ) : undefined
                }
            >
                <section className="card grid gap-4">
                    <FilterBar
                        id="members"
                        search={{
                            id: 'member-q',
                            value: f.q,
                            placeholder: t('common.search_people'),
                            onChange: f.setQ,
                            onSubmit: () => f.apply({}),
                        }}
                        active={f.active}
                        onClear={f.filtered ? f.clear : undefined}
                    >
                        <FilterSelect
                            id="members-role"
                            label={t('projects.roles')}
                            value={filters.role}
                            options={roles.map((value) => ({
                                value,
                                label: t(`roles.${value}`),
                            }))}
                            onChange={(role) => f.apply({ role })}
                        />
                        <FilterSelect
                            id="members-status"
                            label={t('admin.users.status_col')}
                            value={filters.status}
                            options={['active', 'disabled'].map((value) => ({
                                value,
                                label: t(`admin.users.status.${value}`),
                            }))}
                            onChange={(status) => f.apply({ status })}
                        />
                    </FilterBar>
                    <HScroll className="table-wrap">
                        <table
                            className="table"
                            style={{ minWidth: tableWidth(640) }}
                        >
                            <thead>
                                <tr>
                                    <SortTh column="member" local>
                                        {t('projects.member')}
                                    </SortTh>
                                    <SortTh column="roles" local>
                                        {t('projects.roles')}
                                    </SortTh>
                                    {can.manageMembers && (
                                        <th scope="col" className="text-right">
                                            <span className="sr-only">
                                                {t('common.actions')}
                                            </span>
                                        </th>
                                    )}
                                </tr>
                            </thead>
                            <tbody>
                                {rows.map((m) => {
                                    const isManager =
                                        m.roles.includes('project_manager');
                                    const editable =
                                        can.manageMembers &&
                                        (can.assignManager ||
                                            (m.id !== me && !isManager));
                                    const overrides = m.permissions
                                        ? Object.values(m.permissions).filter(
                                              (p) => p.effective !== p.default,
                                          ).length
                                        : 0;

                                    return (
                                        <tr
                                            key={m.id}
                                            data-test={`member-${m.id}`}
                                        >
                                            <td className="min-w-[18em]">
                                                <div className="flex items-center gap-3">
                                                    <Avatar className="size-9 flex-none rounded-full">
                                                        {m.avatar && (
                                                            <AvatarImage
                                                                src={m.avatar}
                                                                alt={m.name}
                                                            />
                                                        )}
                                                        <AvatarFallback className="rounded-full bg-[var(--accent-bg)] font-semibold text-[var(--accent)]">
                                                            {getInitials(
                                                                m.name,
                                                            )}
                                                        </AvatarFallback>
                                                    </Avatar>
                                                    <div className="grid min-w-0">
                                                        <span className="font-semibold break-words">
                                                            {m.name}
                                                            {m.id === me && (
                                                                <span className="text-[var(--muted)]">
                                                                    {' '}
                                                                    (
                                                                    {t(
                                                                        'projects.you',
                                                                    )}
                                                                    )
                                                                </span>
                                                            )}
                                                        </span>
                                                        <span className="break-all text-[var(--muted)]">
                                                            {m.email}
                                                        </span>
                                                    </div>
                                                    {m.invited &&
                                                        !m.disabled && (
                                                            <span className="status-dot status-dot--wait">
                                                                {t(
                                                                    'projects.invite_waiting',
                                                                )}
                                                            </span>
                                                        )}
                                                    {m.disabled && (
                                                        <span className="status-dot status-dot--off">
                                                            {t(
                                                                'admin.users.status.disabled',
                                                            )}
                                                        </span>
                                                    )}
                                                </div>
                                            </td>
                                            <td>
                                                <div className="flex flex-wrap items-center gap-2">
                                                    {m.roles.map((r) => (
                                                        <RolePill
                                                            key={r}
                                                            role={r}
                                                        />
                                                    ))}
                                                    {overrides > 0 && (
                                                        <span className="pill pill-amber pill-no-dot">
                                                            {t(
                                                                'projects.overrides',
                                                                {
                                                                    count: overrides,
                                                                },
                                                            )}
                                                        </span>
                                                    )}
                                                </div>
                                            </td>
                                            {can.manageMembers && (
                                                <td>
                                                    {editable && (
                                                        <div className="flex justify-end gap-1">
                                                            {canInvite &&
                                                                m.invited &&
                                                                !m.disabled && (
                                                                    <IconAction
                                                                        label={t(
                                                                            'projects.invite_resend',
                                                                        )}
                                                                    >
                                                                        <Button
                                                                            variant="ghost"
                                                                            size="icon"
                                                                            aria-label={t(
                                                                                'projects.invite_resend',
                                                                            )}
                                                                            data-test={`resend-${m.id}`}
                                                                            onClick={() =>
                                                                                router.post(
                                                                                    `/projects/${project.code}/members/${m.id}/invite`,
                                                                                    {},
                                                                                    {
                                                                                        preserveScroll: true,
                                                                                    },
                                                                                )
                                                                            }
                                                                        >
                                                                            <Send />
                                                                        </Button>
                                                                    </IconAction>
                                                                )}
                                                            <EditRolesDialog
                                                                project={
                                                                    project
                                                                }
                                                                member={m}
                                                                roles={roles}
                                                                allowManager={
                                                                    can.assignManager
                                                                }
                                                            />
                                                            {!isManager && (
                                                                <PermissionsDialog
                                                                    project={
                                                                        project
                                                                    }
                                                                    member={m}
                                                                    permissions={
                                                                        permissions
                                                                    }
                                                                />
                                                            )}
                                                            <RemoveMemberDialog
                                                                project={
                                                                    project
                                                                }
                                                                member={m}
                                                            />
                                                        </div>
                                                    )}
                                                </td>
                                            )}
                                        </tr>
                                    );
                                })}
                                {members.length === 0 && (
                                    <tr>
                                        <td colSpan={can.manageMembers ? 3 : 2}>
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
            </ProjectLayout>
        </>
    );
}

ProjectMembers.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
