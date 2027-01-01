import { Head, Link, useForm } from '@inertiajs/react';
import { X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { CaseActionPill } from '@/components/change-pills';
import CodeText from '@/components/code-text';
import Heading from '@/components/heading';
import RichText from '@/components/editor/rich-text';
import InputError from '@/components/input-error';
import SecretWarning from '@/components/tickets/secret-warning';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import { DatePicker } from '@/components/ui/date-picker';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import ProjectLayout from '@/layouts/project-layout';
import { editMarks } from '@/lib/changed-fields';
import type { Seen } from '@/lib/changed-fields';
import { postJson } from '@/lib/http';
import { useT } from '@/lib/i18n';
import type { RequirementStatus } from '@/types/asset';
import { CHANGE_KINDS } from '@/types/change';
import type { ChangeKind, ChangeRequest, ImpactRow } from '@/types/change';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';
import type { ModuleRef } from '@/types/ticket';

type Option = {
    key: string;
    title: string | null;
    module: string;
    status: RequirementStatus;
};

/** Test case sẽ bị đánh dấu, tính lại mỗi khi đổi requirement */
function Impact({
    url,
    requirements,
}: {
    url: string;
    requirements: Record<string, ChangeKind>;
}) {
    const t = useT();
    const wanted = JSON.stringify(requirements);
    const [found, setFound] = useState<{ for: string; rows: ImpactRow[] }>({
        for: '',
        rows: [],
    });

    useEffect(() => {
        let active = true;
        const timer = setTimeout(
            () =>
                void postJson<{ data: ImpactRow[] }>(url, {
                    requirements: JSON.parse(wanted),
                }).then((res) => {
                    if (active && res.ok) {
                        setFound({ for: wanted, rows: res.data.data });
                    }
                }),
            250,
        );

        return () => {
            active = false;
            clearTimeout(timer);
        };
    }, [url, wanted]);

    if (found.for !== wanted) {
        return (
            <p className="muted flex items-center gap-2" role="status">
                <Spinner />
                {t('common.loading')}
            </p>
        );
    }

    return found.rows.length === 0 ? (
        <p className="muted">{t('changes.no_impact')}</p>
    ) : (
        <ul className="grid gap-3" data-test="impact">
            {found.rows.map((row) => (
                <li
                    key={row.tc_key ?? 'new'}
                    className="flex flex-wrap items-center gap-x-3 gap-y-1"
                >
                    <CaseActionPill action={row.action} />
                    {row.tc_key && (
                        <span className="code-chip">{row.tc_key}</span>
                    )}
                    <span className="[overflow-wrap:anywhere] text-[var(--muted)]">
                        {row.requirements}
                    </span>
                </li>
            ))}
        </ul>
    );
}

export default function ChangeRequestEdit({
    project,
    can,
    modules,
    change,
    options,
    seen,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    modules: ModuleRef[];
    change:
        | (ChangeRequest & {
              module_id: number | null;
              description: string | null;
              ticket: string;
              requirements: Record<string, ChangeKind>;
          })
        | null;
    options: Option[];
    seen: Seen | null;
}) {
    const t = useT();
    const base = `/projects/${project.code}/requirements/change-requests`;
    const back = change ? `${base}/${change.id}` : base;
    // bản lúc mở form: lưu bị từ chối thì trang tải bản mới về, form vẫn so với bản người dùng đã thấy
    const [marks] = useState(seen);
    const [opened] = useState(() => ({
        code: change?.code ?? '',
        title: change?.title ?? '',
        module_id: change?.module_id ?? null,
        ticket: change?.ticket ?? '',
        changed_on: change?.changed_on ?? '',
        description: change?.description ?? '',
        requirements: { ...change?.requirements } as Record<string, ChangeKind>,
    }));
    const form = useForm(opened);
    const { data, setData } = form;
    const errors = form.errors as Record<string, string | undefined>;
    const chosen = Object.keys(data.requirements);
    const prefix = modules.find((m) => m.id === data.module_id)?.prefix;
    const available = options.filter(
        (o) =>
            !(o.key in data.requirements) && (!prefix || o.module === prefix),
    );
    const submit = (accept = false) => {
        form.transform((draft) => ({
            ...draft,
            ...editMarks(opened, draft, marks),
            ...(accept ? { accept_secret: true } : {}),
        }));

        if (change) {
            form.patch(`${base}/${change.id}`);
        } else {
            form.post(base);
        }
    };
    const set = (key: string, kind: ChangeKind | null) => {
        const { [key]: _, ...others } = data.requirements;
        setData(
            'requirements',
            kind === null ? others : { ...data.requirements, [key]: kind },
        );
    };

    return (
        <>
            <Head
                title={`${t(change ? 'changes.edit' : 'changes.create')} · ${project.code}`}
            />
            <ProjectLayout project={project} can={can} back={back}>
                <form
                    noValidate
                    className="grid gap-6"
                    onSubmit={(e) => {
                        e.preventDefault();
                        submit();
                    }}
                >
                    <section className="card grid gap-5">
                        <Heading
                            variant="small"
                            title={t(
                                change ? 'changes.edit' : 'changes.create',
                            )}
                            description={t('changes.form_help')}
                        />
                        <div className="grid gap-5 sm:grid-cols-2">
                            <div className="field">
                                <Label htmlFor="cr-code">
                                    {t('changes.code')}
                                </Label>
                                <Input
                                    id="cr-code"
                                    required
                                    maxLength={100}
                                    className="font-mono"
                                    value={data.code}
                                    placeholder="PO-2026-12-22"
                                    aria-describedby="cr-code-help"
                                    aria-invalid={
                                        errors.code ? true : undefined
                                    }
                                    onChange={(e) =>
                                        setData('code', e.target.value)
                                    }
                                />
                                <p id="cr-code-help" className="help">
                                    <CodeText text={t('changes.code_help')} />
                                </p>
                                <InputError message={errors.code} />
                            </div>
                            <div className="field">
                                <Label htmlFor="cr-date">
                                    {t('changes.date')}
                                </Label>
                                <DatePicker
                                    id="cr-date"
                                    value={data.changed_on}
                                    onChange={(value) =>
                                        setData('changed_on', value)
                                    }
                                />
                                <InputError message={errors.changed_on} />
                            </div>
                            <div className="field sm:col-span-2">
                                <Label htmlFor="cr-title">
                                    {t('changes.name')}
                                </Label>
                                <Textarea
                                    rows={1}
                                    autosize
                                    id="cr-title"
                                    required
                                    maxLength={500}
                                    value={data.title}
                                    placeholder={t('changes.name_placeholder')}
                                    aria-invalid={
                                        errors.title ? true : undefined
                                    }
                                    onChange={(e) =>
                                        setData(
                                            'title',
                                            e.target.value.replace(/\n+/g, ' '),
                                        )
                                    }
                                />
                                <InputError message={errors.title} />
                            </div>
                            <div className="field">
                                <Label htmlFor="cr-module">
                                    {t('assets.module')}
                                </Label>
                                <Combobox
                                    id="cr-module"
                                    searchable
                                    value={String(data.module_id ?? '')}
                                    options={[
                                        {
                                            value: '',
                                            label: t('runs.many_modules'),
                                        },
                                        ...modules.map((m) => ({
                                            value: String(m.id),
                                            label: `${m.prefix} · ${m.name}`,
                                        })),
                                    ]}
                                    onChange={(id) =>
                                        setData(
                                            'module_id',
                                            id ? Number(id) : null,
                                        )
                                    }
                                />
                                <InputError message={errors.module_id} />
                            </div>
                            <div className="field">
                                <Label htmlFor="cr-ticket">
                                    {t('changes.ticket')}
                                </Label>
                                <Input
                                    id="cr-ticket"
                                    maxLength={30}
                                    className="font-mono"
                                    value={data.ticket}
                                    placeholder={`${project.code}-12`}
                                    aria-invalid={
                                        errors.ticket ? true : undefined
                                    }
                                    onChange={(e) =>
                                        setData('ticket', e.target.value)
                                    }
                                />
                                <InputError message={errors.ticket} />
                            </div>
                        </div>
                        <RichText
                            id="cr-description"
                            rows={4}
                            maxLength={20000}
                            label={t('changes.description')}
                            value={data.description}
                            placeholder={t('changes.description_placeholder')}
                            error={errors.description}
                            onChange={(v) => setData('description', v)}
                        />
                    </section>
                    <section className="card grid gap-5">
                        <Heading
                            variant="small"
                            title={t('changes.requirements')}
                            description={t('changes.requirements_help')}
                        />
                        <Combobox
                            id="cr-add"
                            searchable
                            value=""
                            placeholder={t('changes.pick')}
                            options={available.map((o) => ({
                                value: o.key,
                                label: `${o.key} · ${o.title ?? ''}`,
                            }))}
                            onChange={(key) => set(key, 'changed')}
                        />
                        {chosen.length > 0 && (
                            <ul className="grid gap-0" data-test="chosen">
                                {chosen.map((key) => (
                                    <li
                                        key={key}
                                        className="grid items-center gap-3 border-t border-[var(--border)] py-3 first:border-t-0 lg:grid-cols-[minmax(0,1fr)_auto_auto]"
                                    >
                                        <span className="grid gap-1">
                                            <span className="code-chip justify-self-start">
                                                {key}
                                            </span>
                                            {
                                                options.find(
                                                    (o) => o.key === key,
                                                )?.title
                                            }
                                        </span>
                                        <span
                                            className="flex flex-wrap gap-2"
                                            role="group"
                                            aria-label={key}
                                        >
                                            {CHANGE_KINDS.map((kind) => (
                                                <button
                                                    key={kind}
                                                    type="button"
                                                    className="chip"
                                                    aria-pressed={
                                                        data.requirements[
                                                            key
                                                        ] === kind
                                                    }
                                                    onClick={() =>
                                                        set(key, kind)
                                                    }
                                                >
                                                    {t(`changes.kind.${kind}`)}
                                                </button>
                                            ))}
                                        </span>
                                        <Button
                                            type="button"
                                            variant="ghost-danger"
                                            size="icon-sm"
                                            aria-label={t('changes.remove', {
                                                key,
                                            })}
                                            onClick={() => set(key, null)}
                                        >
                                            <X />
                                        </Button>
                                    </li>
                                ))}
                            </ul>
                        )}
                        <InputError message={errors.requirements} />
                    </section>
                    <section className="card grid gap-5">
                        <Heading
                            variant="small"
                            title={t('changes.impact')}
                            description={t('changes.impact_help')}
                        />
                        {chosen.length === 0 ? (
                            <p className="muted">{t('changes.pick_first')}</p>
                        ) : (
                            <Impact
                                url={`${base}/preview`}
                                requirements={data.requirements}
                            />
                        )}
                        <InputError message={errors.form} />
                        <SecretWarning
                            message={errors.secret}
                            disabled={form.processing}
                            onAccept={() => submit(true)}
                        />
                        <div className="form-actions">
                            <Button variant="neutral" asChild>
                                <Link href={back}>{t('common.cancel')}</Link>
                            </Button>
                            <Button
                                disabled={
                                    form.processing || chosen.length === 0
                                }
                                data-test="save-change"
                            >
                                {form.processing && <Spinner />}
                                {t(change ? 'common.save' : 'changes.create')}
                            </Button>
                        </div>
                    </section>
                </form>
            </ProjectLayout>
        </>
    );
}

ChangeRequestEdit.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
