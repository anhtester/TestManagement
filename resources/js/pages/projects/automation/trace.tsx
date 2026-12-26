import { Link } from '@inertiajs/react';
import { Head } from '@inertiajs/react';
import { ExternalLink } from 'lucide-react';
import CodeText from '@/components/code-text';
import { Button } from '@/components/ui/button';
import ProjectLayout from '@/layouts/project-layout';
import { useT } from '@/lib/i18n';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';

/**
 * Trace của Playwright: từng thao tác, ảnh trang trước và sau, mạng, console. Trình xem nằm ở public/trace-viewer,
 * chạy hẳn trong trình duyệt và tự chặn script của trang được ghi lại; TraceViewerController chỉ cho mở trace của hệ thống.
 */
export default function AutomationTrace({
    project,
    can,
    file,
    url,
    title,
    back,
    tc,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    file: string;
    url: string;
    title: string | null;
    back: string;
    tc: string | null;
}) {
    const t = useT();
    // trình xem cần service worker: trình duyệt chỉ cho khi có https hoặc localhost
    const works = typeof window === 'undefined' || window.isSecureContext;
    const origin = typeof window === 'undefined' ? '' : window.location.origin;
    const viewer = `/trace-viewer/index.html?trace=${encodeURIComponent(origin + url)}`;

    return (
        <>
            <Head title={`${t('automation.trace')} · ${project.code}`} />
            <ProjectLayout
                project={project}
                can={can}
                back={back}
                action={
                    works && (
                        <Button variant="outline" asChild>
                            <a href={viewer} target="_blank" rel="noreferrer">
                                <ExternalLink />
                                {t('automation.report.open_tab')}
                            </a>
                        </Button>
                    )
                }
            >
                <section className="card grid gap-4">
                    <header className="grid min-w-0 gap-1">
                        <span className="flex flex-wrap items-center gap-3">
                            {tc && (
                                <Link
                                    className="code-chip"
                                    href={`/projects/${project.code}/test-cases?open=${tc}`}
                                >
                                    {tc}
                                </Link>
                            )}
                            <span className="muted">{file}</span>
                        </span>
                        <h2 className="min-w-0 [overflow-wrap:anywhere]">
                            {title}
                        </h2>
                    </header>
                    <p className="help">{t('automation.trace.note')}</p>
                    {works ? (
                        <iframe
                            src={viewer}
                            title={t('automation.trace')}
                            className="h-[calc(100svh-14rem)] min-h-[32rem] w-full rounded-[var(--radius)] border border-[var(--border)] bg-white"
                        />
                    ) : (
                        <div className="callout callout-amber">
                            <span>
                                <CodeText
                                    text={t('automation.trace.needs_https')}
                                />
                            </span>
                        </div>
                    )}
                </section>
            </ProjectLayout>
        </>
    );
}

AutomationTrace.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
