import { Form, Head, router } from '@inertiajs/react';
import { KeyRound, Pencil, Plus, RotateCcw, UserMinus } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import RolePill from '@/components/role-pill';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { useInitials } from '@/hooks/use-initials';
import ProjectLayout from '@/layouts/project-layout';
import { useT } from '@/lib/i18n';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';

type Permission = { default: boolean; effective: boolean };
type Member = {
    id: number;
    name: string;
    email: string;
    avatar: string | null;
    job_title: string | null;
    disabled: boolean;
    roles: string[];
    permissions: Record<string, Permission> | null;
};

type Props = {
    project: ProjectSummary;
    can: ProjectAbilities;
    members: Member[];
    roles: string[];
    permissions: string[];
    candidates: { id: number; name: string; email: string }[];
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

    return (
        <Dialog open={open} onOpenChange={setOpen}>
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
                    action={`/projects/${project.code}/members`}
                    method="post"
                    transform={() => ({
                        user_id: Number(userId),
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
                                <Select
                                    value={userId}
                                    onValueChange={setUserId}
                                >
                                    <SelectTrigger
                                        id="member-user"
                                        className="w-full"
                                    >
                                        <SelectValue
                                            placeholder={t(
                                                'projects.member_pick',
                                            )}
                                        />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {candidates.map((u) => (
                                            <SelectItem
                                                key={u.id}
                                                value={String(u.id)}
                                            >
                                                {u.name} · {u.email}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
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
                                    <Button type="button" variant="outline">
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
                            <InputError
                                message={errors.roles ?? errors['roles.0']}
                            />
                            <DialogFooter className="gap-2">
                                <DialogClose asChild>
                                    <Button type="button" variant="outline">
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
                                className="flex flex-wrap items-center justify-between gap-2 rounded-[8px] px-2 py-1.5 hover:bg-[var(--sunken)]"
                            >
                                <Switch
                                    checked={state.effective}
                                    onChange={(v) => toggle(p, v)}
                                    label={t(`perm.${p}`)}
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
                        <Button type="button" variant="outline">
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
                <DialogTitle>{t('projects.member_remove')}</DialogTitle>
                <DialogDescription>
                    {t('projects.member_remove_text', {
                        name: member.name,
                        project: project.code,
                    })}
                </DialogDescription>
                <DialogFooter className="gap-2">
                    <DialogClose asChild>
                        <Button type="button" variant="outline">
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
    members,
    roles,
    permissions,
    candidates,
    me,
}: Props) {
    const t = useT();
    const getInitials = useInitials();

    return (
        <>
            <Head title={`${t('projects.tab.members')} · ${project.code}`} />
            <ProjectLayout
                project={project}
                can={can}
                action={
                    can.manageMembers ? (
                        <AddMemberDialog
                            project={project}
                            roles={roles}
                            candidates={candidates}
                            allowManager={can.assignManager}
                        />
                    ) : undefined
                }
            >
                <section className="card grid gap-4">
                    <div className="table-wrap">
                        <table className="table" style={{ minWidth: 640 }}>
                            <thead>
                                <tr>
                                    <th scope="col">{t('projects.member')}</th>
                                    <th scope="col">{t('projects.roles')}</th>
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
                                {members.map((m) => {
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
                                            <td>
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
                                                    {m.disabled && (
                                                        <span className="pill pill-red pill-no-dot">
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
                            </tbody>
                        </table>
                    </div>
                </section>
            </ProjectLayout>
        </>
    );
}

ProjectMembers.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
