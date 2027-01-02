import { Form, Head, Link, router, usePage } from '@inertiajs/react';
import {
    Boxes,
    FileText,
    FlaskConical,
    FolderKanban,
    ListChecks,
    Plus,
    Search,
    Users,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import CodeText from '@/components/code-text';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import RolePill from '@/components/role-pill';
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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import { matches } from '@/lib/search';

type ProjectRow = {
    code: string;
    name: string;
    namespace: string | null;
    description: string | null;
    modules_count: number;
    requirements_count: number;
    test_cases_count: number;
    members_count: number;
    my_roles: string[];
};

/** Bốn số liệu trên thẻ dự án; requirement và test case cùng màu với thẻ số liệu trong dự án */
const STATS = [
    { key: 'modules', icon: Boxes, tone: 'tone-purple' },
    { key: 'members', icon: Users, tone: 'tone-orange' },
    { key: 'requirements', icon: FileText, tone: 'tone-teal' },
    { key: 'test_cases', icon: ListChecks, tone: 'tone-blue' },
] as const;

type UserOption = { id: number; name: string; email: string };

/** Dự án mẫu để xem thử, chỉ hiện cho Admin khi hệ thống còn trống */
function DemoButton() {
    const t = useT();
    const [busy, setBusy] = useState(false);

    return (
        <Button
            variant="outline"
            disabled={busy}
            data-test="create-demo"
            onClick={() =>
                router.post(
                    '/admin/demo',
                    {},
                    {
                        onStart: () => setBusy(true),
                        onFinish: () => setBusy(false),
                    },
                )
            }
        >
            {busy ? <Spinner /> : <FlaskConical />}
            {t(busy ? 'admin.demo.creating' : 'admin.demo.create')}
        </Button>
    );
}

function CreateProjectDialog({ users }: { users: UserOption[] }) {
    const t = useT();
    const [open, setOpen] = useState(false);
    const [managers, setManagers] = useState<number[]>([]);
    const [search, setSearch] = useState('');
    const shown = useMemo(
        () => users.filter((u) => matches(search, u.name, u.email)),
        [users, search],
    );

    const toggle = (next: boolean) => {
        if (next) {
            setManagers([]);
            setSearch('');
        }

        setOpen(next);
    };

    return (
        <Dialog open={open} onOpenChange={toggle}>
            <DialogTrigger asChild>
                <Button data-test="create-project">
                    <Plus />
                    {t('projects.create')}
                </Button>
            </DialogTrigger>
            <DialogContent className="sm:max-w-2xl">
                <DialogTitle>{t('projects.create')}</DialogTitle>
                <DialogDescription>
                    <CodeText text={t('projects.create_description')} />
                </DialogDescription>
                <Form
                    noValidate
                    action="/projects"
                    method="post"
                    transform={(data) => ({ ...data, manager_ids: managers })}
                    onSuccess={() => setOpen(false)}
                    className="grid gap-5"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-5 sm:grid-cols-2">
                                <div className="field">
                                    <Label htmlFor="code">
                                        {t('projects.code')}
                                    </Label>
                                    <Input
                                        id="code"
                                        name="code"
                                        required
                                        maxLength={20}
                                        placeholder="CRM"
                                        className="font-mono uppercase"
                                        aria-describedby="code-help"
                                        aria-invalid={
                                            errors.code ? true : undefined
                                        }
                                    />
                                    <p id="code-help" className="help">
                                        <CodeText
                                            text={t('projects.code_help')}
                                        />
                                    </p>
                                    <InputError message={errors.code} />
                                </div>
                                <div className="field">
                                    <Label htmlFor="name">
                                        {t('projects.name')}
                                    </Label>
                                    <Input
                                        id="name"
                                        name="name"
                                        required
                                        maxLength={255}
                                        placeholder="Perfex CRM"
                                        aria-invalid={
                                            errors.name ? true : undefined
                                        }
                                    />
                                    <InputError message={errors.name} />
                                </div>
                                <div className="field sm:col-span-2">
                                    <Label htmlFor="namespace">
                                        {t('projects.namespace')}{' '}
                                        <span className="font-normal text-[var(--muted)]">
                                            ({t('settings.profile.optional')})
                                        </span>
                                    </Label>
                                    <Input
                                        id="namespace"
                                        name="namespace"
                                        maxLength={100}
                                        placeholder="book-api"
                                        className="font-mono"
                                        aria-describedby="ns-help"
                                        aria-invalid={
                                            errors.namespace ? true : undefined
                                        }
                                    />
                                    <p id="ns-help" className="help">
                                        <CodeText
                                            text={t('projects.namespace_help')}
                                        />
                                    </p>
                                    <InputError message={errors.namespace} />
                                </div>
                                <div className="field sm:col-span-2">
                                    <Label htmlFor="description">
                                        {t('projects.description')}{' '}
                                        <span className="font-normal text-[var(--muted)]">
                                            ({t('settings.profile.optional')})
                                        </span>
                                    </Label>
                                    <Textarea
                                        id="description"
                                        name="description"
                                        rows={2}
                                        maxLength={2000}
                                    />
                                </div>
                            </div>

                            <fieldset className="field">
                                <legend className="label mb-2">
                                    {t('projects.managers')}{' '}
                                    <span className="font-normal text-[var(--muted)]">
                                        ({t('settings.profile.optional')})
                                    </span>
                                </legend>
                                <p className="help mb-2">
                                    {t('projects.managers_help')}
                                </p>
                                <div className="input-icon">
                                    <Search className="i" aria-hidden="true" />
                                    <Input
                                        type="search"
                                        value={search}
                                        onChange={(e) =>
                                            setSearch(e.target.value)
                                        }
                                        placeholder={t('common.search_people')}
                                        aria-label={t('common.search_people')}
                                    />
                                </div>
                                <div className="mt-2 grid max-h-56 gap-1 overflow-y-auto rounded-[var(--radius-md)] border border-[var(--border)] p-2">
                                    {shown.map((u) => (
                                        <label
                                            key={u.id}
                                            className="check rounded-[8px] px-2 py-1.5 hover:bg-[var(--sunken)]"
                                        >
                                            <Checkbox
                                                checked={managers.includes(
                                                    u.id,
                                                )}
                                                onCheckedChange={(c) =>
                                                    setManagers((m) =>
                                                        c
                                                            ? [...m, u.id]
                                                            : m.filter(
                                                                  (id) =>
                                                                      id !==
                                                                      u.id,
                                                              ),
                                                    )
                                                }
                                            />
                                            <span>
                                                {u.name}{' '}
                                                <span className="text-[var(--muted)]">
                                                    {u.email}
                                                </span>
                                            </span>
                                        </label>
                                    ))}
                                    {shown.length === 0 && (
                                        <p className="muted px-2">
                                            {t('common.no_results')}
                                        </p>
                                    )}
                                </div>
                                <InputError
                                    message={
                                        errors.manager_ids ??
                                        errors['manager_ids.0']
                                    }
                                />
                            </fieldset>

                            <DialogFooter className="gap-2">
                                <DialogClose asChild>
                                    <Button type="button" variant="neutral">
                                        {t('common.cancel')}
                                    </Button>
                                </DialogClose>
                                <Button type="submit" disabled={processing}>
                                    {processing && <Spinner />}
                                    {t('projects.create')}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

export default function ProjectsIndex({
    projects,
    can,
    users,
}: {
    projects: ProjectRow[];
    can: { create: boolean };
    users: UserOption[];
}) {
    const t = useT();
    const locale = useLocale();
    const isAdmin = Boolean(usePage().props.auth.user?.is_admin);
    const [query, setQuery] = useState('');
    const shown = projects.filter((p) =>
        matches(query, p.code, p.name, p.namespace, p.description),
    );

    return (
        <>
            <Head title={t('nav.projects')} />
            <div className="p-4 md:p-6">
                <Heading
                    title={t('nav.projects')}
                    description={t('projects.description_page')}
                    action={
                        can.create ? (
                            <CreateProjectDialog users={users} />
                        ) : undefined
                    }
                />

                {projects.length === 0 ? (
                    <div className="section-card">
                        <div className="section-card__body">
                            <div className="empty">
                                <span
                                    className="stat__icon tone-blue"
                                    aria-hidden="true"
                                >
                                    <FolderKanban />
                                </span>
                                <strong className="text-[var(--text)]">
                                    {t('projects.empty_title')}
                                </strong>
                                <span>
                                    {t(
                                        can.create
                                            ? 'projects.empty_admin'
                                            : 'projects.empty_member',
                                    )}
                                </span>
                                {can.create && <DemoButton />}
                            </div>
                        </div>
                    </div>
                ) : (
                    <>
                        <div className="mb-4 flex flex-wrap items-center gap-x-4 gap-y-2">
                            <div className="input-icon w-full sm:max-w-md">
                                <Search className="i" aria-hidden="true" />
                                <Input
                                    type="search"
                                    data-test="project-search"
                                    aria-label={t('projects.search')}
                                    placeholder={t('projects.search')}
                                    value={query}
                                    onChange={(e) => setQuery(e.target.value)}
                                />
                            </div>
                            <span role="status" className="muted">
                                {t('projects.search_count', {
                                    shown: formatNumber(shown.length, locale),
                                    total: formatNumber(
                                        projects.length,
                                        locale,
                                    ),
                                })}
                            </span>
                        </div>
                        {shown.length === 0 && (
                            <div className="empty">
                                <strong className="text-[var(--text)]">
                                    {t('projects.search_empty')}
                                </strong>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() => setQuery('')}
                                >
                                    {t('audit.clear')}
                                </Button>
                            </div>
                        )}
                        <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                            {shown.map((p) => (
                                <Link
                                    key={p.code}
                                    href={`/projects/${p.code}`}
                                    className="card flex flex-col gap-3 text-[var(--text)] no-underline transition-shadow hover:shadow-[var(--shadow-lg)]"
                                    data-test={`project-${p.code}`}
                                >
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="code-chip">
                                            {p.code}
                                        </span>
                                        <strong className="text-lg">
                                            {p.name}
                                        </strong>
                                    </div>
                                    {p.description && (
                                        <p className="muted">{p.description}</p>
                                    )}
                                    <dl className="tally">
                                        {STATS.map(
                                            ({ key, icon: Icon, tone }) => (
                                                <div
                                                    key={key}
                                                    className="tally__item"
                                                >
                                                    <span
                                                        className={`stat__icon ${tone}`}
                                                        aria-hidden="true"
                                                    >
                                                        <Icon />
                                                    </span>
                                                    <dt>
                                                        {t(
                                                            `projects.stat.${key}`,
                                                        )}
                                                    </dt>
                                                    <dd>
                                                        {formatNumber(
                                                            p[`${key}_count`],
                                                            locale,
                                                        )}
                                                    </dd>
                                                </div>
                                            ),
                                        )}
                                    </dl>
                                    {p.my_roles.length === 0 && !isAdmin && (
                                        <span className="pill pill-no-dot pill-teal self-start justify-self-start">
                                            {t('projects.view_only')}
                                        </span>
                                    )}
                                    {p.my_roles.length > 0 && (
                                        <div className="flex flex-wrap gap-2">
                                            {p.my_roles.map((r) => (
                                                <RolePill key={r} role={r} />
                                            ))}
                                        </div>
                                    )}
                                </Link>
                            ))}
                        </div>
                    </>
                )}
            </div>
        </>
    );
}

ProjectsIndex.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
