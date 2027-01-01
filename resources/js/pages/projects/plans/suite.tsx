import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PlatformCards from '@/components/platform-cards';
import CasePicker from '@/components/runs/case-picker';
import SecretWarning from '@/components/tickets/secret-warning';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import ProjectLayout from '@/layouts/project-layout';
import { editMarks } from '@/lib/changed-fields';
import type { Seen } from '@/lib/changed-fields';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import type { Platform } from '@/types/asset';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';
import type { ModuleRef } from '@/types/ticket';

type Draft = {
    name: string;
    platform: Platform;
    description: string;
    test_cases: number[];
};

/** Tạo hoặc sửa một bộ test */
export default function SuiteEdit({
    project,
    can,
    modules,
    tags,
    max,
    suite,
    copy,
    seen,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    modules: ModuleRef[];
    tags: string[];
    max: number;
    suite: (Draft & { id: number; description: string | null }) | null;
    /** Nhân bản: điền sẵn từ bộ test khác, lưu thành bộ mới */
    copy: (Draft & { description: string | null }) | null;
    seen: Seen | null;
}) {
    const t = useT();
    const locale = useLocale();
    const base = `/projects/${project.code}/plans/suites`;
    const from = suite ?? copy;
    // bản lúc mở form: lưu bị từ chối thì trang tải bản mới về, form vẫn so với bản người dùng đã thấy
    const [marks] = useState(seen);
    const [opened] = useState<Draft>(() => ({
        name: from?.name ?? '',
        platform: from?.platform ?? 'web',
        description: from?.description ?? '',
        test_cases: from?.test_cases ?? [],
    }));
    const form = useForm<Draft>(opened);
    const { data, setData } = form;
    const errors = form.errors as Record<string, string | undefined>;
    const tooMany = data.test_cases.length > max;
    const submit = (accept = false) => {
        form.transform((draft) => ({
            ...draft,
            ...editMarks(opened, draft, marks),
            ...(accept ? { accept_secret: true } : {}),
        }));

        if (suite) {
            form.patch(`${base}/${suite.id}`);
        } else {
            form.post(base);
        }
    };

    return (
        <>
            <Head
                title={`${t(suite ? 'suites.edit' : 'suites.create')} · ${project.code}`}
            />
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
                            title={t(suite ? 'suites.edit' : 'suites.create')}
                            description={t('suites.form_help')}
                        />
                        <PlatformCards
                            value={data.platform}
                            onChange={(platform) =>
                                // test case của nền tảng cũ không dùng được
                                setData({ ...data, platform, test_cases: [] })
                            }
                        />
                        <div className="field">
                            <Label htmlFor="suite-name">
                                {t('suites.name')}
                            </Label>
                            <Textarea
                                rows={1}
                                autosize
                                id="suite-name"
                                required
                                maxLength={255}
                                value={data.name}
                                placeholder={t('suites.name_placeholder')}
                                aria-invalid={errors.name ? true : undefined}
                                onChange={(e) =>
                                    setData(
                                        'name',
                                        e.target.value.replace(/\n+/g, ' '),
                                    )
                                }
                            />
                            <InputError message={errors.name} />
                        </div>
                        <div className="field">
                            <Label htmlFor="suite-description">
                                {t('projects.description')}
                            </Label>
                            <Textarea
                                id="suite-description"
                                rows={2}
                                autosize
                                maxLength={5000}
                                value={data.description}
                                placeholder={t(
                                    'suites.description_placeholder',
                                )}
                                onChange={(e) =>
                                    setData('description', e.target.value)
                                }
                            />
                            <InputError message={errors.description} />
                        </div>
                    </section>
                    <section className="card grid gap-5">
                        <Heading
                            variant="small"
                            title={t('runs.choose_cases')}
                            description={t('suites.choose_help')}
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
                        <InputError message={errors.form} />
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
                                    tooMany
                                }
                                data-test="save-suite"
                            >
                                {form.processing && <Spinner />}
                                {t(suite ? 'common.save' : 'suites.create')}
                            </Button>
                        </div>
                    </section>
                </form>
            </ProjectLayout>
        </>
    );
}

SuiteEdit.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
