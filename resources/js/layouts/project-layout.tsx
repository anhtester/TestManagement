import { setLayoutProps } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import Heading from '@/components/heading';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useT } from '@/lib/i18n';
import { isPageActive, projectTabs } from '@/lib/project-tabs';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';

/** Khung trang trong một project: tiêu đề, đường dẫn. Menu của project nằm dọc ở sidebar (components/nav-project.tsx). */
export default function ProjectLayout({
    project,
    can,
    action,
    back,
    help,
    children,
}: PropsWithChildren<{
    project: ProjectSummary;
    can: ProjectAbilities;
    action?: React.ReactNode;
    /** Nút (i) mở lại tour của trang */
    help?: React.ReactNode;
    /** Trang cha: mặc định là Tổng quan của dự án (trang Tổng quan thì là danh sách dự án); trang con của một mục thì là mục đó */
    back?: string;
}>) {
    const t = useT();
    const { isCurrentOrParentUrl, isCurrentUrl } = useCurrentUrl();
    const base = `/projects/${project.code}`;
    // trang con của dự án (Test case, Requirement…) về Tổng quan của dự án; chính trang Tổng quan mới về danh sách dự án
    // (người dùng báo 22-12-2026: bấm Quay lại ở Test case lại ra danh sách dự án)
    const parent = back ?? (isCurrentUrl(base) ? '/projects' : base);
    const name = `${project.code} · ${project.name}`;
    // sidebar có thể đang thu gọn hoặc ẩn trên điện thoại: tiêu đề phải tự nói đang ở mục nào
    const section = projectTabs(project.code, can).find(
        (page) =>
            page.href !== base && isPageActive(page, isCurrentOrParentUrl),
    );

    // đường dẫn: Project › CRM › Ticket (mã project không dịch)
    setLayoutProps({
        breadcrumbs: [
            { title: 'nav.projects', href: '/projects' },
            { title: project.code, href: base },
            ...(section ? [{ title: section.label, href: section.href }] : []),
        ],
    });

    return (
        <div className="p-4 md:p-6">
            <Heading
                title={section ? t(section.label) : name}
                description={
                    section ? name : (project.description ?? undefined)
                }
                back={parent}
                action={action}
                help={help}
            />
            <div className="grid gap-6">{children}</div>
        </div>
    );
}
