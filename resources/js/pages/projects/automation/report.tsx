import { Head, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, ExternalLink } from 'lucide-react';
import CopyKey from '@/components/copy-key';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import { Label } from '@/components/ui/label';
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
    reports,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    run: AutomationRun;
    at: string | null;
    /** Các lần chạy còn giữ report, mới nhất trước */
    reports: { key: string; name: string; started_at: string }[];
}) {
    const t = useT();
    const locale = useLocale();
    const root = `/projects/${project.code}/automation/${run.key}`;
    // report mới thay report cũ: đổi địa chỉ để trình duyệt không lấy bản đã lưu
    const file = `${root}/report/file?v=${encodeURIComponent(at ?? '')}`;

    const index = reports.findIndex((r) => r.key === run.key);
    const open = (key: string) =>
        router.visit(`/projects/${project.code}/automation/${key}/report`, {
            preserveScroll: true,
        });
    const step = (to: number, label: string, Icon: typeof ChevronLeft) => (
        <Button
            variant="outline"
            size="icon"
            data-tip={t(label)}
            aria-label={t(label)}
            disabled={!reports[to]}
            onClick={() => open(reports[to].key)}
        >
            <Icon />
        </Button>
    );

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
                    <header className="flex flex-wrap items-end justify-between gap-4">
                        <div className="grid min-w-0 gap-1">
                            <span className="flex flex-wrap items-center gap-3">
                                <CopyKey value={run.key} />
                                <span className="muted">
                                    {formatDateTime(run.started_at, locale)}
                                </span>
                            </span>
                            <h2 className="min-w-0 [overflow-wrap:anywhere]">
                                {run.name}
                            </h2>
                        </div>
                        {reports.length > 1 && (
                            <div
                                className="field w-full sm:w-[28rem]"
                                data-tour="automation-switch"
                            >
                                <Label htmlFor="report-run">
                                    {t('automation.report.of_run')}
                                </Label>
                                <span className="flex items-center gap-2">
                                    {step(
                                        index + 1,
                                        'automation.report.older',
                                        ChevronLeft,
                                    )}
                                    <span className="min-w-0 flex-1">
                                        <Combobox
                                            id="report-run"
                                            value={run.key}
                                            onChange={open}
                                            searchable={reports.length > 7}
                                            options={reports.map((r) => ({
                                                value: r.key,
                                                label: `${r.key} · ${formatDateTime(r.started_at, locale)} · ${r.name}`,
                                            }))}
                                        />
                                    </span>
                                    {step(
                                        index - 1,
                                        'automation.report.newer',
                                        ChevronRight,
                                    )}
                                </span>
                            </div>
                        )}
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
