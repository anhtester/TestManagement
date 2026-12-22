import { Head, Link, useForm } from '@inertiajs/react';
import { Globe, Smartphone, Webhook } from 'lucide-react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import CasePicker from '@/components/runs/case-picker';
import ConfigPicker, { configsOf } from '@/components/runs/config-picker';
import type { RunEnvironment } from '@/components/runs/config-picker';
import RunFields from '@/components/runs/run-fields';
import MilestoneSelect from '@/components/plans/milestone-select';
import type { RunValues } from '@/components/runs/run-fields';
import SecretWarning from '@/components/tickets/secret-warning';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import ProjectLayout from '@/layouts/project-layout';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import { useState } from 'react';
import { personOption } from '@/lib/people';
import type { Platform } from '@/types/asset';
import type { MilestoneRef } from '@/types/plan';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';
import type { Member, ModuleRef } from '@/types/ticket';

const PLATFORMS = [
    ['web', Globe],
    ['mobile', Smartphone],
    ['api', Webhook],
] as const;

type Draft = RunValues & {
    platform: Platform;
    assignee_id: number | null;
    milestone_id: number | null;
    test_cases: number[];
};

export default function RunCreate({
    project,
    can,
    members,
    modules,
    tags,
    recent,
    max,
    milestones,
    preset,
    environments,
    maxConfigs,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    members: Member[];
    modules: ModuleRef[];
    tags: string[];
    recent: Partial<Record<'environment' | 'device' | 'build', string[]>>;
    max: number;
    milestones: MilestoneRef[];
    environments: RunEnvironment[];
    maxConfigs: number;
    /** Mở từ bộ test hoặc từ mốc release: điền sẵn */
    preset: Partial<
        Pick<Draft, 'name' | 'platform' | 'test_cases' | 'milestone_id'>
    > | null;
}) {
    const t = useT();
    const locale = useLocale();
    const base = `/projects/${project.code}/runs`;
    const form = useForm<Draft>({
        name: '',
        platform: 'web',
        module_id: null,
        environment: '',
        build: '',
        device: '',
        note: '',
        assignee_id: null,
        milestone_id: null,
        test_cases: [],
        ...preset,
    });
    const { data, setData } = form;
    const errors = form.errors as Record<string, string | undefined>;
    const tooMany = data.test_cases.length > max;
    const [picked, setPicked] = useState<
        Record<'environment' | 'device', string[]>
    >({ environment: [], device: [] });
    const configs = configsOf(picked);
    const submit = (accept = false) => {
        form.transform((draft) => ({
            ...draft,
            ...(configs.length > 0 ? { configs } : {}),
            ...(accept ? { accept_secret: true } : {}),
        }));
        form.post(base);
    };

    return (
        <>
            <Head title={`${t('runs.create')} · ${project.code}`} />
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
                            title={t('runs.create')}
                            description={t('runs.create_help')}
                        />
                        <fieldset className="grid gap-2">
                            <legend className="label mb-2">
                                {t('audit.field.platform')}
                            </legend>
                            <div className="select-cards">
                                {PLATFORMS.map(([value, Icon]) => (
                                    <label key={value} className="select-card">
                                        <input
                                            type="radio"
                                            name="platform"
                                            value={value}
                                            checked={data.platform === value}
                                            data-test={`platform-${value}`}
                                            onChange={() =>
                                                // test case của nền tảng cũ không chạy được ở nền tảng mới
                                                setData({
                                                    ...data,
                                                    platform: value,
                                                    test_cases: [],
                                                })
                                            }
                                        />
                                        <span
                                            className="select-card__icon"
                                            aria-hidden="true"
                                        >
                                            <Icon />
                                        </span>
                                        <span className="select-card__name">
                                            {t(`assets.platform.${value}`)}
                                        </span>
                                    </label>
                                ))}
                            </div>
                        </fieldset>
                        <RunFields
                            values={data}
                            errors={errors}
                            modules={modules}
                            recent={recent}
                            onChange={(next) =>
                                setData((d) => ({ ...d, ...next }))
                            }
                        />
                        <div className="grid gap-5 sm:grid-cols-2">
                            <div className="field">
                                <Label htmlFor="run-assignee">
                                    {t('runs.assignee')}
                                </Label>
                                <Combobox
                                    id="run-assignee"
                                    searchable
                                    value={String(data.assignee_id ?? '')}
                                    options={[
                                        {
                                            value: '',
                                            label: t('tickets.unassigned'),
                                        },
                                        ...members.map((m) =>
                                            personOption(m, t),
                                        ),
                                    ]}
                                    onChange={(id) =>
                                        setData(
                                            'assignee_id',
                                            id ? Number(id) : null,
                                        )
                                    }
                                />
                                <InputError message={errors.assignee_id} />
                            </div>
                            <MilestoneSelect
                                value={data.milestone_id}
                                milestones={milestones}
                                error={errors.milestone_id}
                                onChange={(id) => setData('milestone_id', id)}
                            />
                        </div>
                    </section>
                    <ConfigPicker
                        project={project.code}
                        environments={environments}
                        picked={picked}
                        max={maxConfigs}
                        onChange={setPicked}
                    />
                    <section className="card grid gap-5">
                        <Heading
                            variant="small"
                            title={t('runs.choose_cases')}
                            description={t('runs.choose_cases_help')}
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
                        <InputError
                            message={
                                tooMany
                                    ? t('runs.error.too_many', {
                                          max: formatNumber(max, locale),
                                      })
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
                                    data.test_cases.length === 0 ||
                                    tooMany ||
                                    configs.length > maxConfigs
                                }
                                data-test="save-run"
                            >
                                {form.processing && <Spinner />}
                                {configs.length > 1
                                    ? t('runs.create_many', {
                                          count: formatNumber(
                                              configs.length,
                                              locale,
                                          ),
                                      })
                                    : t('runs.create')}
                            </Button>
                        </div>
                    </section>
                </form>
            </ProjectLayout>
        </>
    );
}

RunCreate.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
