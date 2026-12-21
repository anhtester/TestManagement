import { Head, Link, useForm } from '@inertiajs/react';
import CodeText from '@/components/code-text';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PlatformCards from '@/components/platform-cards';
import CasePicker from '@/components/runs/case-picker';
import SecretWarning from '@/components/tickets/secret-warning';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import ProjectLayout from '@/layouts/project-layout';
import { useT } from '@/lib/i18n';
import type { Platform } from '@/types/asset';
import { CHECKLIST_TYPES } from '@/types/plan';
import type { ChecklistType } from '@/types/plan';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';
import type { ModuleRef } from '@/types/ticket';

/** Tạo checklist: mỗi test case thành một mục, thêm được mục gõ tay */
export default function ChecklistNew({
    project,
    can,
    modules,
    tags,
    max,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    modules: ModuleRef[];
    tags: string[];
    max: number;
}) {
    const t = useT();
    const base = `/projects/${project.code}/plans/checklists`;
    const form = useForm({
        type: 'smoke' as ChecklistType,
        platform: 'web' as Platform,
        module_id: null as number | null,
        title: '',
        scope: '',
        test_cases: [] as number[],
        lines: '',
    });
    const { data, setData } = form;
    const errors = form.errors as Record<string, string | undefined>;
    const tooMany = data.test_cases.length > max;
    const submit = (accept = false) => {
        form.transform((draft) => ({
            ...draft,
            ...(accept ? { accept_secret: true } : {}),
        }));
        form.post(base);
    };

    return (
        <>
            <Head title={`${t('checklists.create')} · ${project.code}`} />
            <ProjectLayout project={project} can={can} back={base}>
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
                            title={t('checklists.create')}
                            description={t('checklists.form_help')}
                        />
                        <PlatformCards
                            value={data.platform}
                            onChange={(platform) =>
                                setData({ ...data, platform, test_cases: [] })
                            }
                        />
                        <div className="grid gap-5 sm:grid-cols-2">
                            <div className="field">
                                <Label htmlFor="cl-type">
                                    {t('checklists.type')}
                                </Label>
                                <Combobox
                                    id="cl-type"
                                    value={data.type}
                                    options={CHECKLIST_TYPES.map((value) => ({
                                        value,
                                        label: t(`checklists.type.${value}`),
                                    }))}
                                    onChange={(value) =>
                                        setData('type', value as ChecklistType)
                                    }
                                />
                                <p className="help">
                                    {t(`checklists.type_help.${data.type}`)}
                                </p>
                                <InputError message={errors.type} />
                            </div>
                            <div className="field">
                                <Label htmlFor="cl-module">
                                    {t('assets.module')}
                                </Label>
                                <Combobox
                                    id="cl-module"
                                    searchable
                                    value={String(data.module_id ?? '')}
                                    options={[
                                        {
                                            value: '',
                                            label: t('checklists.whole_system'),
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
                        </div>
                        <div className="field">
                            <Label htmlFor="cl-title">
                                {t('checklists.name')}
                            </Label>
                            <Textarea
                                rows={1}
                                autosize
                                id="cl-title"
                                required
                                maxLength={500}
                                value={data.title}
                                placeholder={t('checklists.name_placeholder')}
                                aria-invalid={errors.title ? true : undefined}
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
                            <Label htmlFor="cl-scope">
                                {t('checklists.scope')}
                            </Label>
                            <Textarea
                                id="cl-scope"
                                rows={2}
                                autosize
                                maxLength={5000}
                                value={data.scope}
                                placeholder={t('checklists.scope_placeholder')}
                                onChange={(e) =>
                                    setData('scope', e.target.value)
                                }
                            />
                            <InputError message={errors.scope} />
                        </div>
                    </section>
                    <section className="card grid gap-5">
                        <Heading
                            variant="small"
                            title={t('checklists.items')}
                            description={t('checklists.items_help')}
                        />
                        <CasePicker
                            key={data.platform}
                            project={project.code}
                            platform={data.platform}
                            modules={modules}
                            tags={tags}
                            value={new Set(data.test_cases)}
                            onChange={(ids) => setData('test_cases', [...ids])}
                        />
                        <div className="field">
                            <Label htmlFor="cl-lines">
                                {t('checklists.lines')}
                            </Label>
                            <Textarea
                                id="cl-lines"
                                rows={4}
                                maxLength={20000}
                                value={data.lines}
                                placeholder={t('checklists.lines_placeholder')}
                                onChange={(e) =>
                                    setData('lines', e.target.value)
                                }
                            />
                            <p className="help">
                                <CodeText text={t('checklists.lines_help')} />
                            </p>
                            <InputError message={errors.lines} />
                        </div>
                        <InputError
                            message={
                                tooMany
                                    ? t('checklists.error.too_many', { max })
                                    : errors.test_cases
                            }
                        />
                        <SecretWarning
                            message={errors.secret}
                            disabled={form.processing}
                            onAccept={() => submit(true)}
                        />
                        <div className="form-actions">
                            <Button variant="neutral" asChild>
                                <Link href={base}>{t('common.cancel')}</Link>
                            </Button>
                            <Button
                                disabled={
                                    form.processing ||
                                    tooMany ||
                                    (data.test_cases.length === 0 &&
                                        data.lines.trim() === '')
                                }
                                data-test="save-checklist"
                            >
                                {form.processing && <Spinner />}
                                {t('checklists.create')}
                            </Button>
                        </div>
                    </section>
                </form>
            </ProjectLayout>
        </>
    );
}

ChecklistNew.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
