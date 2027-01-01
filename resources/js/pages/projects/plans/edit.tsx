import { Head, Link, useForm } from '@inertiajs/react';
import { Plus, X } from 'lucide-react';
import { useState } from 'react';
import CodeText from '@/components/code-text';
import Heading from '@/components/heading';
import MoreFields from '@/components/more-fields';
import RichText from '@/components/editor/rich-text';
import InputError from '@/components/input-error';
import SecretWarning from '@/components/tickets/secret-warning';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Combobox } from '@/components/ui/combobox';
import { DatePicker } from '@/components/ui/date-picker';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import ProjectLayout from '@/layouts/project-layout';
import { editMarks } from '@/lib/changed-fields';
import type { Seen } from '@/lib/changed-fields';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import type { Platform } from '@/types/asset';
import type { Criterion, Milestone, MilestoneStatus } from '@/types/plan';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';
import type { ModuleRef } from '@/types/ticket';

const PLATFORMS: Platform[] = ['web', 'mobile', 'api'];
const COUNTS = ['critical_bugs', 'major_bugs'];

type Pair = { module_id: number; platform: Platform };
type Draft = {
    name: string;
    slug: string;
    version: string;
    status: MilestoneStatus;
    starts_on: string;
    due_on: string;
    description: string;
    objectives: string;
    out_of_scope: string;
    scope: Pair[];
    criteria: Criterion[];
};

/** Tạo hoặc sửa mốc release: thông tin, phạm vi module × nền tảng, tiêu chí exit */
export default function MilestoneEdit({
    project,
    can,
    modules,
    milestone,
    criteria,
    seen,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    modules: (ModuleRef & { cases: Partial<Record<Platform, number>> })[];
    milestone:
        | (Milestone & {
              description: string | null;
              objectives: string | null;
              out_of_scope: string | null;
              scope: Pair[];
          })
        | null;
    criteria: Criterion[];
    seen: Seen | null;
}) {
    const t = useT();
    const locale = useLocale();
    const base = `/projects/${project.code}/plans`;
    const back = milestone ? `${base}/${milestone.slug}` : base;
    // bản lúc mở form: lưu bị từ chối thì trang tải bản mới về, form vẫn so với bản người dùng đã thấy
    const [marks] = useState(seen);
    const [opened] = useState<Draft>(() => ({
        name: milestone?.name ?? '',
        slug: milestone?.slug ?? '',
        version: milestone?.version ?? '',
        status: milestone?.status ?? 'planned',
        starts_on: milestone?.starts_on ?? '',
        due_on: milestone?.due_on ?? '',
        description: milestone?.description ?? '',
        objectives: milestone?.objectives ?? '',
        out_of_scope: milestone?.out_of_scope ?? '',
        scope: milestone?.scope ?? [],
        criteria,
    }));
    const form = useForm<Draft>(opened);
    const { data, setData } = form;
    const errors = form.errors as Record<string, string | undefined>;
    const submit = (accept = false) => {
        form.transform((draft) => ({
            ...draft,
            ...editMarks(opened, draft, marks),
            ...(accept ? { accept_secret: true } : {}),
        }));

        if (milestone) {
            form.patch(`${base}/${milestone.slug}`);
        } else {
            form.post(base);
        }
    };
    const has = (pair: Pair) =>
        data.scope.some(
            (p) =>
                p.module_id === pair.module_id && p.platform === pair.platform,
        );
    const toggle = (pair: Pair) =>
        setData(
            'scope',
            has(pair)
                ? data.scope.filter(
                      (p) =>
                          p.module_id !== pair.module_id ||
                          p.platform !== pair.platform,
                  )
                : [...data.scope, pair],
        );
    const change = (id: string, next: Partial<Criterion>) =>
        setData(
            'criteria',
            data.criteria.map((c) => (c.id === id ? { ...c, ...next } : c)),
        );
    // lỗi server trả theo vị trí trong danh sách: criteria.0.threshold
    const rowError = (id: string) => {
        const at = data.criteria.findIndex((c) => c.id === id);

        return Object.entries(errors as Record<string, string>).find(([key]) =>
            key.startsWith(`criteria.${at}.`),
        )?.[1];
    };
    const defaults = data.criteria.filter((c) => c.text === null);
    const custom = data.criteria.filter((c) => c.text !== null);
    const area = (name: 'objectives' | 'out_of_scope' | 'description') => (
        <RichText
            id={`m-${name}`}
            rows={3}
            maxLength={20000}
            label={t(`plans.${name}`)}
            value={data[name]}
            placeholder={t(`plans.${name}_placeholder`)}
            error={errors[name]}
            onChange={(v) => setData(name, v)}
        />
    );

    return (
        <>
            <Head
                title={`${t(milestone ? 'plans.edit' : 'plans.create')} · ${project.code}`}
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
                            title={t(milestone ? 'plans.edit' : 'plans.create')}
                            description={t('plans.form_help')}
                        />
                        <div className="grid gap-5 md:grid-cols-2">
                            <div className="field">
                                <Label htmlFor="m-name">
                                    {t('plans.name')}
                                </Label>
                                <Input
                                    id="m-name"
                                    required
                                    maxLength={255}
                                    value={data.name}
                                    placeholder="Release 2.0"
                                    aria-invalid={
                                        errors.name ? true : undefined
                                    }
                                    onChange={(e) =>
                                        setData('name', e.target.value)
                                    }
                                />
                                <InputError message={errors.name} />
                            </div>
                            <div className="field">
                                <Label htmlFor="m-version">
                                    {t('plans.version')}
                                </Label>
                                <Input
                                    id="m-version"
                                    maxLength={100}
                                    value={data.version}
                                    placeholder="v2.0.0"
                                    onChange={(e) =>
                                        setData('version', e.target.value)
                                    }
                                />
                                <InputError message={errors.version} />
                            </div>
                            <div className="field">
                                <Label htmlFor="m-status">
                                    {t('audit.field.status')}
                                </Label>
                                <Combobox
                                    id="m-status"
                                    value={data.status}
                                    options={['planned', 'active', 'done'].map(
                                        (value) => ({
                                            value,
                                            label: t(`plans.status.${value}`),
                                        }),
                                    )}
                                    onChange={(value) =>
                                        setData(
                                            'status',
                                            value as MilestoneStatus,
                                        )
                                    }
                                />
                                <InputError message={errors.status} />
                            </div>
                            <div className="field">
                                <Label htmlFor="m-starts">
                                    {t('plans.starts_on')}
                                </Label>
                                <DatePicker
                                    id="m-starts"
                                    max={data.due_on || undefined}
                                    value={data.starts_on}
                                    onChange={(value) =>
                                        setData('starts_on', value)
                                    }
                                />
                                <p className="help">
                                    {t('plans.starts_on_help')}
                                </p>
                                <InputError message={errors.starts_on} />
                            </div>
                            <div className="field">
                                <Label htmlFor="m-due">
                                    {t('plans.due_on')}
                                </Label>
                                <DatePicker
                                    id="m-due"
                                    min={data.starts_on || undefined}
                                    value={data.due_on}
                                    onChange={(value) =>
                                        setData('due_on', value)
                                    }
                                />
                                <InputError message={errors.due_on} />
                            </div>
                        </div>
                        {area('objectives')}
                        <MoreFields
                            name="milestone"
                            remember={!milestone}
                            filled={data.slug !== ''}
                            error={!!errors.slug}
                        >
                            <div className="field">
                                <Label htmlFor="m-slug">
                                    {t('plans.slug')}
                                </Label>
                                <Input
                                    id="m-slug"
                                    maxLength={60}
                                    value={data.slug}
                                    placeholder="release_2.0"
                                    className="font-mono"
                                    aria-describedby="m-slug-help"
                                    aria-invalid={
                                        errors.slug ? true : undefined
                                    }
                                    onChange={(e) =>
                                        setData('slug', e.target.value)
                                    }
                                />
                                <p id="m-slug-help" className="help">
                                    <CodeText text={t('plans.slug_help')} />
                                </p>
                                <InputError message={errors.slug} />
                            </div>
                        </MoreFields>
                    </section>

                    <section className="card grid gap-5">
                        <Heading
                            variant="small"
                            title={t('plans.scope')}
                            description={t('plans.scope_help')}
                        />
                        {modules.length === 0 ? (
                            <div className="empty">
                                {t('projects.modules_empty')}
                            </div>
                        ) : (
                            <ul className="grid gap-0" data-test="scope">
                                {modules.map((m) => (
                                    <li
                                        key={m.id}
                                        className="flex flex-wrap items-center justify-between gap-x-6 gap-y-3 border-t border-[var(--border)] py-3 first:border-t-0"
                                    >
                                        <span className="flex flex-wrap items-center gap-3">
                                            <span className="code-chip">
                                                {m.prefix}
                                            </span>
                                            {m.name}
                                        </span>
                                        <span className="flex flex-wrap gap-2">
                                            {PLATFORMS.map((platform) => (
                                                <button
                                                    key={platform}
                                                    type="button"
                                                    className="chip"
                                                    aria-pressed={has({
                                                        module_id: m.id,
                                                        platform,
                                                    })}
                                                    data-test={`scope-${m.prefix}-${platform}`}
                                                    onClick={() =>
                                                        toggle({
                                                            module_id: m.id,
                                                            platform,
                                                        })
                                                    }
                                                >
                                                    {t('plans.scope_option', {
                                                        platform: t(
                                                            `assets.platform.${platform}`,
                                                        ),
                                                        count: formatNumber(
                                                            m.cases[platform] ??
                                                                0,
                                                            locale,
                                                        ),
                                                    })}
                                                </button>
                                            ))}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                        <InputError message={errors.scope} />
                        {area('out_of_scope')}
                    </section>

                    <section className="card grid gap-5">
                        <Heading
                            variant="small"
                            title={t('plans.criteria')}
                            description={t('plans.criteria_help')}
                        />
                        {milestone && milestone.status !== 'planned' && (
                            <div className="callout callout-amber">
                                <span>{t('plans.criteria_late')}</span>
                            </div>
                        )}
                        <ul className="grid gap-0" data-test="criteria">
                            {defaults.map((c) => (
                                <li
                                    key={c.id}
                                    className="grid items-center gap-3 border-t border-[var(--border)] py-3 first:border-t-0 sm:grid-cols-[minmax(0,1fr)_auto]"
                                >
                                    <label className="check">
                                        <Checkbox
                                            checked={c.on}
                                            onCheckedChange={(on) =>
                                                change(c.id, {
                                                    on: on === true,
                                                })
                                            }
                                        />
                                        <span>
                                            {t(`plans.criterion.${c.id}`)}
                                        </span>
                                    </label>
                                    <span className="flex items-center gap-2">
                                        <Input
                                            type="number"
                                            inputMode="decimal"
                                            min={0}
                                            max={
                                                COUNTS.includes(c.id)
                                                    ? 1000
                                                    : 100
                                            }
                                            step={
                                                COUNTS.includes(c.id) ? 1 : 0.1
                                            }
                                            className="w-24 text-right"
                                            disabled={!c.on}
                                            aria-label={t(
                                                'plans.threshold_of',
                                                {
                                                    name: t(
                                                        `plans.criterion.${c.id}`,
                                                    ),
                                                },
                                            )}
                                            value={c.threshold ?? 0}
                                            onChange={(e) =>
                                                change(c.id, {
                                                    threshold: Number(
                                                        e.target.value,
                                                    ),
                                                })
                                            }
                                        />
                                        <span className="w-10 text-[var(--muted)]">
                                            {COUNTS.includes(c.id)
                                                ? t('plans.unit_bug')
                                                : '%'}
                                        </span>
                                    </span>
                                    <InputError
                                        className="sm:col-span-2"
                                        message={rowError(c.id)}
                                    />
                                </li>
                            ))}
                        </ul>
                        <div className="grid gap-3">
                            <strong>{t('plans.custom_criteria')}</strong>
                            <p className="help">
                                {t('plans.custom_criteria_help')}
                            </p>
                            {custom.map((c) => (
                                <span key={c.id} className="flex gap-2">
                                    <Textarea
                                        rows={1}
                                        autosize
                                        maxLength={500}
                                        value={c.text ?? ''}
                                        placeholder={t(
                                            'plans.custom_placeholder',
                                        )}
                                        aria-label={t('plans.custom_criteria')}
                                        onChange={(e) =>
                                            change(c.id, {
                                                text: e.target.value,
                                            })
                                        }
                                    />
                                    <Button
                                        type="button"
                                        variant="ghost-danger"
                                        size="icon"
                                        aria-label={t('common.delete')}
                                        onClick={() =>
                                            setData(
                                                'criteria',
                                                data.criteria.filter(
                                                    (x) => x.id !== c.id,
                                                ),
                                            )
                                        }
                                    >
                                        <X />
                                    </Button>
                                </span>
                            ))}
                            <Button
                                type="button"
                                variant="outline"
                                className="justify-self-start"
                                data-test="add-criterion"
                                onClick={() =>
                                    setData('criteria', [
                                        ...data.criteria,
                                        {
                                            id: `new${Date.now()}`,
                                            on: true,
                                            threshold: null,
                                            text: '',
                                        },
                                    ])
                                }
                            >
                                <Plus />
                                {t('plans.add_criterion')}
                            </Button>
                        </div>
                        <InputError
                            message={
                                errors.criteria ??
                                custom.map((c) => rowError(c.id)).find(Boolean)
                            }
                        />
                    </section>

                    <section className="card grid gap-5">
                        {area('description')}
                        <InputError message={errors.form} />
                        <SecretWarning
                            message={errors.secret}
                            disabled={form.processing}
                            onAccept={() => submit(true)}
                        />
                        <div className="form-actions">
                            <Button type="button" variant="neutral" asChild>
                                <Link href={back}>{t('common.cancel')}</Link>
                            </Button>
                            <Button
                                disabled={form.processing}
                                data-test="save-milestone"
                            >
                                {form.processing && <Spinner />}
                                {t(milestone ? 'common.save' : 'plans.create')}
                            </Button>
                        </div>
                    </section>
                </form>
            </ProjectLayout>
        </>
    );
}

MilestoneEdit.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
