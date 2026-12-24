import { Link, usePage } from '@inertiajs/react';
import {
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { usePreferences } from '@/hooks/use-preferences';
import { useT } from '@/lib/i18n';
import { isPageActive, projectTabs } from '@/lib/project-tabs';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';

/** Đang mở một dự án thì các mục của nó nằm dọc ngay dưới "Dự án"; ngoài dự án thì không hiện gì */
export function NavProject() {
    const t = useT();
    const { preferences } = usePreferences();
    const { isCurrentUrl, isCurrentOrParentUrl } = useCurrentUrl();
    const { project, can } = usePage<{
        project?: ProjectSummary | null;
        can?: ProjectAbilities | { create: boolean } | null;
    }>().props;

    if (!project || !can || !('viewRequirements' in can)) {
        return null;
    }

    const base = `/projects/${project.code}`;

    return (
        <nav className="nav-project" aria-label={project.name}>
            <p className="nav-project__name group-data-[collapsible=icon]:hidden">
                <span className="code-chip">{project.code}</span>
                <span className="min-w-0 break-words">{project.name}</span>
            </p>
            <SidebarMenu className="gap-0.5">
                {projectTabs(project.code, can, preferences.ticket_view).map(
                    (page) => {
                        // mục có trang con (nhập dữ liệu, chi tiết ticket) vẫn sáng khi đang ở trang con
                        const active =
                            page.href === base
                                ? isCurrentUrl(page.href)
                                : isPageActive(page, isCurrentOrParentUrl);
                        const label = t(page.label);

                        return (
                            <SidebarMenuItem
                                key={page.href}
                                data-tour={page.label}
                            >
                                <SidebarMenuButton
                                    asChild
                                    size="sm"
                                    isActive={active}
                                    tooltip={{ children: label }}
                                >
                                    <Link
                                        href={page.href}
                                        aria-current={
                                            active ? 'page' : undefined
                                        }
                                    >
                                        <page.icon />
                                        <span className="group-data-[collapsible=icon]:sr-only">
                                            {label}
                                        </span>
                                    </Link>
                                </SidebarMenuButton>
                            </SidebarMenuItem>
                        );
                    },
                )}
            </SidebarMenu>
        </nav>
    );
}
