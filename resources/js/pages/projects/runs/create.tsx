import { Head, Link, useForm } from '@inertiajs/react';
import { Globe, Smartphone, Webhook } from 'lucide-react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { PlatformLabel } from '@/components/asset-pills';
import CasePicker from '@/components/runs/case-picker';
import EnvironmentList from '@/components/runs/environment-list';
import type { RunEnvironment } from '@/components/runs/environment-list';
import RunFields from '@/components/runs/run-fields';
import MilestoneSelect from '@/components/plans/milestone-select';
import type { RunValues } from '@/components/runs/run-fields';
import SecretWarning from '@/components/tickets/secret-warning';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import ProjectLayout from '@/layouts/project-layout';
import { deviceLabel, parseDevice } from '@/lib/device';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import { cleanSuggestions, configsOf } from '@/lib/run-configs';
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
    platforms: Platform[];
    assignee_id: number | null;
    milestone_id: number | null;
};

/** Test case đã chọn, tách theo nền tảng: bỏ chọn một nền tảng thì phần của nó cũng bỏ */
type Chosen = Partial<Record<Platform, number[]>>;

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
    devices,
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
    /** Thiết bị mobile khai trong capabilities.json của máy runner */
    devices: string[];
    /** Mở từ bộ test hoặc từ mốc release: điền sẵn */
    preset: Partial<
        Pick<Draft, 'name' | 'milestone_id'> & {
            platform: Platform;
            test_cases: number[];
        }
    > | null;
}) {
    const t = useT();
    const locale = useLocale();
    const base = `/projects/${project.code}/runs`;
    const {
        platform: presetPlatform = 'web',
        test_cases: presetCases = [],
        ...presetFields
    } = preset ?? {};
    const form = useForm<Draft>({
        name: '',
        platforms: [presetPlatform],
        module_id: null,
        environment: '',
        build: '',
        device: '',
        note: '',
        assignee_id: null,
        milestone_id: null,
        ...presetFields,
    });
    const [chosen, setChosen] = useState<Chosen>({
        [presetPlatform]: presetCases,
    });
    const { data, setData } = form;
    const errors = form.errors as Record<string, string | undefined>;
    const cases = data.platforms.flatMap((p) => chosen[p] ?? []);
    const tooMany = cases.length > max;
    const [picked, setPicked] = useState<
        Record<'environment' | 'browser' | 'mobile', string[]>
    >({ environment: [], browser: [], mobile: [] });
    // nền tảng chưa chọn test case nào thì không thành lần chạy
    const platforms = data.platforms.filter((p) => chosen[p]?.length);
    // web có trình duyệt, mobile có thiết bị, api chỉ có môi trường
    const configs = platforms.flatMap((platform) =>
        configsOf(
            picked.environment,
            platform === 'web'
                ? picked.browser
                : platform === 'mobile'
                  ? picked.mobile
                  : [],
        ).map((config) => ({ ...config, platform })),
    );
    const count = platforms.reduce(
        (sum, p) =>
            sum + Math.max(1, configs.filter((c) => c.platform === p).length),
        0,
    );
    const saved = (kind: RunEnvironment['kind']) =>
        environments.filter((e) => e.kind === kind).map((e) => e.name);
    const used = recent.device ?? [];
    const unique = (list: string[]) => [...new Set(list)];
    const suggestions = {
        environment: unique([
            ...saved('environment'),
            ...cleanSuggestions('environment', recent.environment ?? []),
        ]),
        browser: unique([
            ...saved('device').filter((d) => parseDevice(d) === null),
            ...cleanSuggestions(
                'device',
                used.filter((d) => parseDevice(d) === null),
            ),
        ]),
        mobile: unique([
            ...devices,
            ...saved('device').filter((d) => parseDevice(d) !== null),
            ...used.flatMap((d) => {
                const device = parseDevice(d);

                return device ? [deviceLabel(device)] : [];
            }),
        ]),
    };
    const submit = (accept = false) => {
        form.transform((draft) => ({
            ...draft,
            platforms,
            test_cases: cases,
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
                                            type="checkbox"
                                            name="platforms"
                                            value={value}
                                            checked={data.platforms.includes(
                                                value,
                                            )}
                                            data-test={`platform-${value}`}
                                            onChange={() =>
                                                setData(
                                                    'platforms',
                                                    PLATFORMS.map(
                                                        ([p]) => p,
                                                    ).filter(
                                                        (p) =>
                                                            data.platforms.includes(
                                                                p,
                                                            ) !==
                                                            (p === value),
                                                    ),
                                                )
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
                            choices={Object.fromEntries(
                                (['environment', 'browser', 'mobile'] as const)
                                    .filter(
                                        (kind) =>
                                            kind === 'environment' ||
                                            data.platforms.includes(
                                                kind === 'browser'
                                                    ? 'web'
                                                    : 'mobile',
                                            ),
                                    )
                                    .map((kind) => [
                                        kind,
                                        {
                                            value: picked[kind],
                                            suggestions: suggestions[kind],
                                        },
                                    ]),
                            )}
                            onChoose={(kind, value) =>
                                setPicked((p) => ({ ...p, [kind]: value }))
                            }
                            onChange={(next) =>
                                setData((d) => ({ ...d, ...next }))
                            }
                        />
                        <div className="flex flex-wrap items-center gap-3">
                            <span className="help">
                                {t('runs.configs_hint')}
                            </span>
                            <EnvironmentList
                                project={project.code}
                                environments={environments}
                            />
                        </div>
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
                    <section className="card grid gap-5">
                        <Heading
                            variant="small"
                            title={t('runs.choose_cases')}
                            description={t('runs.choose_cases_help')}
                        />
                        {data.platforms.map((platform) => (
                            <div
                                key={platform}
                                className="grid gap-3"
                                data-test={`cases-${platform}`}
                            >
                                {data.platforms.length > 1 && (
                                    <h3 className="text-lg">
                                        <PlatformLabel platform={platform} />
                                    </h3>
                                )}
                                <CasePicker
                                    project={project.code}
                                    platform={platform}
                                    modules={modules}
                                    tags={tags}
                                    value={new Set(chosen[platform])}
                                    onChange={(ids) =>
                                        setChosen((c) => ({
                                            ...c,
                                            [platform]: [...ids],
                                        }))
                                    }
                                />
                            </div>
                        ))}
                        <InputError
                            message={
                                tooMany
                                    ? t('runs.error.too_many', {
                                          max: formatNumber(max, locale),
                                      })
                                    : count > maxConfigs
                                      ? t('runs.configs_too_many', {
                                            count: formatNumber(count, locale),
                                            max: formatNumber(
                                                maxConfigs,
                                                locale,
                                            ),
                                        })
                                      : (errors.test_cases ?? errors.configs)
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
                                    cases.length === 0 ||
                                    tooMany ||
                                    count > maxConfigs
                                }
                                data-test="save-run"
                            >
                                {form.processing && <Spinner />}
                                {count > 1
                                    ? t('runs.create_many', {
                                          count: formatNumber(count, locale),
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
