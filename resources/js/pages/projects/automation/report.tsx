import { Head } from '@inertiajs/react';
import { ExternalLink } from 'lucide-react';
import { Button } from '@/components/ui/button';
import ProjectLayout from '@/layouts/project-layout';
import { formatDateTime } from '@/lib/audit';
import { useLocale, useT } from '@/lib/i18n';
import type { AutomationRun } from '@/types/automation';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';

/**
 * Xem report Allure ngay trong app. File là HTML từ CI, không tin được: khung sandbox không có allow-same-origin
 * nên script trong đó không chạm tới phiên đăng nhập và dữ liệu của app (server cũng đặt CSP sandbox cho chính file).
 */
export default function AutomationReport({
    project,
    can,
    run,
    at,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    run: AutomationRun;
    at: string | null;
}) {
    const t = useT();
    const locale = useLocale();
    const root = `/projects/${project.code}/automation/${run.key}`;
    // report mới thay report cũ: đổi địa chỉ để trình duyệt không lấy bản đã lưu
    const file = `${root}/report/file?v=${encodeURIComponent(at ?? '')}`;

    return (
        <>
            <Head title={`${t('automation.report')} · ${run.key}`} />
            <ProjectLayout
                project={project}
                can={can}
                back={root}
                action={
                    <Button variant="outline" asChild>
                        <a href={file} target="_blank" rel="noreferrer">
                            <ExternalLink />
                            {t('automation.report.open_tab')}
                        </a>
                    </Button>
                }
            >
                <section className="card grid gap-4">
                    <header className="flex flex-wrap items-center gap-3">
                        <span className="code-chip">{run.key}</span>
                        <h2 className="min-w-0 [overflow-wrap:anywhere]">
                            {run.name}
                        </h2>
                        <span className="muted">
                            {formatDateTime(run.started_at, locale)}
                        </span>
                    </header>
                    <iframe
                        src={file}
                        title={`${t('automation.report')} ${run.key}`}
                        sandbox="allow-scripts allow-popups allow-downloads"
                        referrerPolicy="no-referrer"
                        className="h-[calc(100svh-14rem)] min-h-[32rem] w-full rounded-[var(--radius)] border border-[var(--border)] bg-white"
                    />
                </section>
            </ProjectLayout>
        </>
    );
}

AutomationReport.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
