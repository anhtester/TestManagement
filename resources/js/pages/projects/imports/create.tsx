import { Head } from '@inertiajs/react';
import ImportPanel from '@/components/import-panel';
import ProjectLayout from '@/layouts/project-layout';
import { useT } from '@/lib/i18n';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';

/** Trang nhập đầy đủ: từng file, cả thư mục docs/, gói zip của cả dự án */
export default function ImportCreate({
    project,
    can,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
}) {
    const t = useT();

    return (
        <>
            <Head title={`${t('imports.new')} · ${project.code}`} />
            <ProjectLayout
                project={project}
                can={can}
                back={`/projects/${project.code}/imports`}
            >
                <ImportPanel project={project.code} limits={project.limits} />
            </ProjectLayout>
        </>
    );
}

ImportCreate.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
