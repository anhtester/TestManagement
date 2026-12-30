import { Form, Head, Link, router } from '@inertiajs/react';
import HScroll from '@/components/h-scroll';
import DownloadButton from '@/components/download-button';
import { tableWidth } from '@/lib/utils';
import { Boxes, Upload } from 'lucide-react';
import { useRef } from 'react';
import BugDefaults from '@/components/bug-defaults';
import type { BugDefaultsData } from '@/components/bug-defaults';
import CodeText from '@/components/code-text';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import ModuleDialog from '@/components/module-dialog';
import type { ModuleRow } from '@/components/module-dialog';
import Progress from '@/components/runs/progress';
import type { OpenBugs, ProjectProgress } from '@/components/runs/progress';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import ProjectLayout from '@/layouts/project-layout';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import { oneLine } from '@/lib/one-line';
import { handOver } from '@/lib/pending-files';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';

/** Số lượng của module, bấm vào thì mở danh sách đã lọc theo module đó */
function CountLink({ count, href }: { count: number; href: string | null }) {
    const text = formatNumber(count, useLocale());

    return href && count > 0 ? (
        <Link href={href} className="text-link">
            {text}
        </Link>
    ) : (
        <>{text}</>
    );
}

export default function ProjectShow({
    project,
    modules,
    can,
    progress,
    coverage,
    bugs,
    bugDefaults,
}: {
    project: ProjectSummary;
    modules: ModuleRow[];
    can: ProjectAbilities;
    progress: ProjectProgress | null;
    coverage: { total: number; covered: number } | null;
    bugs: OpenBugs;
    bugDefaults: BugDefaultsData | null;
}) {
    const t = useT();
    const packageFile = useRef<HTMLInputElement>(null);

    return (
        <>
            <Head title={`${project.code} · ${project.name}`} />
            <ProjectLayout
                project={project}
                can={can}
                action={
                    <>
                        {can.import && (
                            <>
                                <input
                                    ref={packageFile}
                                    type="file"
                                    hidden
                                    accept=".zip"
                                    data-test="project-zip"
                                    onChange={(e) => {
                                        const files = [
                                            ...(e.target.files ?? []),
                                        ];
                                        e.target.value = ''; // chọn lại đúng file đó vẫn được

                                        if (files.length > 0) {
                                            handOver(files);
                                            router.visit(
                                                `/projects/${project.code}/imports/new`,
                                            );
                                        }
                                    }}
                                />
                                <Button
                                    variant="outline"
                                    data-tip={t('projects.import_all_help')}
                                    data-test="import-project"
                                    onClick={() => packageFile.current?.click()}
                                >
                                    <Upload />
                                    {t('projects.import_all')}
                                </Button>
                            </>
                        )}
                        {/* một file zip đúng cây docs/ của repo skills */}
                        <DownloadButton
                            variant="outline"
                            href={`/projects/${project.code}/export.zip`}
                            data-tip={t('projects.export_all_help')}
                            data-test="export-project"
                        >
                            {t('projects.export_all')}
                        </DownloadButton>
                    </>
                }
            >
                <Progress
                    project={project.code}
                    progress={progress}
                    coverage={coverage}
                    bugs={bugs}
                />
                {can.update && (
                    <section
                        className="card grid gap-5"
                        data-tour="project-info"
                    >
                        <Heading
                            variant="small"
                            title={t('projects.info_title')}
                            description={t('projects.info_description')}
                        />
                        <Form
                            noValidate
                            action={`/projects/${project.code}`}
                            method="patch"
                            options={{ preserveScroll: true }}
                            className="grid gap-5"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <div className="grid gap-5 md:grid-cols-2">
                                        <div className="field">
                                            <Label htmlFor="p-name">
                                                {t('projects.name')}
                                            </Label>
                                            <Textarea
                                                rows={1}
                                                autosize
                                                id="p-name"
                                                name="name"
                                                required
                                                maxLength={255}
                                                defaultValue={project.name}
                                                onKeyDown={oneLine}
                                                aria-invalid={
                                                    errors.name
                                                        ? true
                                                        : undefined
                                                }
                                            />
                                            <InputError message={errors.name} />
                                        </div>
                                        <div className="field">
                                            <Label htmlFor="p-namespace">
                                                {t('projects.namespace')}
                                            </Label>
                                            <Input
                                                // lưu xong thì hiện đúng tên đã lưu (có dấu _ tự thêm)
                                                key={project.namespace}
                                                id="p-namespace"
                                                name="namespace"
                                                maxLength={100}
                                                defaultValue={
                                                    project.namespace ?? ''
                                                }
                                                placeholder="book-api"
                                                className="font-mono"
                                                aria-describedby="p-namespace-help"
                                                aria-invalid={
                                                    errors.namespace
                                                        ? true
                                                        : undefined
                                                }
                                            />
                                            <p
                                                id="p-namespace-help"
                                                className="help"
                                            >
                                                <CodeText
                                                    text={t(
                                                        'projects.namespace_help',
                                                    )}
                                                />
                                            </p>
                                            <InputError
                                                message={errors.namespace}
                                            />
                                        </div>
                                        <div className="field md:col-span-2">
                                            <Label htmlFor="p-description">
                                                {t('projects.description')}
                                            </Label>
                                            <Textarea
                                                id="p-description"
                                                name="description"
                                                rows={2}
                                                maxLength={2000}
                                                defaultValue={
                                                    project.description ?? ''
                                                }
                                            />
                                            <InputError
                                                message={errors.description}
                                            />
                                        </div>
                                    </div>
                                    <div className="form-actions">
                                        <Button disabled={processing}>
                                            {processing && <Spinner />}
                                            {t('common.save')}
                                        </Button>
                                    </div>
                                </>
                            )}
                        </Form>
                    </section>
                )}

                <section
                    className="card grid gap-5"
                    data-tour="project-modules"
                >
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div className="min-w-0 flex-[1_1_300px]">
                            <Heading
                                variant="small"
                                title={t('projects.modules_title')}
                                description={t('projects.modules_description')}
                            />
                        </div>
                        {can.manageModules && (
                            <ModuleDialog project={project.code} />
                        )}
                    </div>

                    {modules.length === 0 ? (
                        <div className="empty">
                            <span
                                className="stat__icon tone-teal"
                                aria-hidden="true"
                            >
                                <Boxes />
                            </span>
                            <strong className="text-[var(--text)]">
                                {t('projects.modules_empty')}
                            </strong>
                        </div>
                    ) : (
                        <HScroll className="table-wrap">
                            <table
                                className="table"
                                style={{ minWidth: tableWidth(640) }}
                            >
                                <thead>
                                    <tr>
                                        <th scope="col">
                                            {t('projects.prefix')}
                                        </th>
                                        <th scope="col">
                                            {t('projects.module_name')}
                                        </th>
                                        <th scope="col">
                                            {t('projects.folder')}
                                        </th>
                                        <th scope="col" className="text-right">
                                            {t('projects.stat.requirements')}
                                        </th>
                                        <th scope="col" className="text-right">
                                            {t('projects.stat.test_cases')}
                                        </th>
                                        {can.manageModules && (
                                            <th scope="col">
                                                <span className="sr-only">
                                                    {t('common.actions')}
                                                </span>
                                            </th>
                                        )}
                                    </tr>
                                </thead>
                                <tbody>
                                    {modules.map((m) => (
                                        <tr key={m.id}>
                                            <td>
                                                <span className="code-chip">
                                                    {m.prefix}
                                                </span>
                                            </td>
                                            <td>{m.name}</td>
                                            <td className="font-mono text-[var(--muted)]">
                                                {m.folder ?? '-'}
                                            </td>
                                            <td className="text-right">
                                                <CountLink
                                                    count={m.requirements_count}
                                                    href={
                                                        can.viewRequirements
                                                            ? `/projects/${project.code}/requirements?module=${m.prefix}`
                                                            : null
                                                    }
                                                />
                                            </td>
                                            <td className="text-right">
                                                <CountLink
                                                    count={m.test_cases_count}
                                                    href={
                                                        can.viewTestCases
                                                            ? `/projects/${project.code}/test-cases?module=${m.prefix}`
                                                            : null
                                                    }
                                                />
                                            </td>
                                            {can.manageModules && (
                                                <td className="text-right">
                                                    <ModuleDialog
                                                        project={project.code}
                                                        module={m}
                                                    />
                                                </td>
                                            )}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </HScroll>
                    )}
                </section>
                {bugDefaults && (
                    <BugDefaults
                        project={project.code}
                        modules={modules}
                        defaults={bugDefaults}
                    />
                )}
            </ProjectLayout>
        </>
    );
}

ProjectShow.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
