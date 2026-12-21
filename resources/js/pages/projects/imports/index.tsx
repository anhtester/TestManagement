import { Head, Link } from '@inertiajs/react';
import { FileInput, Plus } from 'lucide-react';
import BatchStatus from '@/components/batch-status';
import { StatPills } from '@/components/import-rows';
import Pager from '@/components/pager';
import type { Paginated } from '@/components/pager';
import { Button } from '@/components/ui/button';
import ProjectLayout from '@/layouts/project-layout';
import { formatDateTime } from '@/lib/audit';
import { useLocale, useT } from '@/lib/i18n';
import type { ImportBatch } from '@/types/import';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';

/** Lịch sử nhập dữ liệu: mỗi file một lô, bấm vào để xem từng dòng và hoàn tác */
export default function ImportIndex({
    project,
    can,
    seesAll,
    batches,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    seesAll: boolean;
    batches: Paginated<ImportBatch>;
}) {
    const t = useT();
    const locale = useLocale();
    const base = `/projects/${project.code}/imports`;

    return (
        <>
            <Head title={`${t('projects.tab.imports')} · ${project.code}`} />
            <ProjectLayout
                project={project}
                can={can}
                action={
                    can.import ? (
                        <Button asChild>
                            <Link href={`${base}/new`} data-test="import-new">
                                <Plus />
                                {t('imports.new')}
                            </Link>
                        </Button>
                    ) : undefined
                }
            >
                <section className="card grid gap-4">
                    <p className="muted">
                        {t(seesAll ? 'imports.help_all' : 'imports.help_own')}
                    </p>
                    {batches.data.length === 0 ? (
                        <div className="empty">
                            <span
                                className="stat__icon tone-blue"
                                aria-hidden="true"
                            >
                                <FileInput />
                            </span>
                            <strong className="text-[var(--text)]">
                                {t('imports.empty')}
                            </strong>
                            {can.import && (
                                <span>{t('imports.empty_help')}</span>
                            )}
                        </div>
                    ) : (
                        <div className="table-wrap">
                            <table className="table" style={{ minWidth: 860 }}>
                                <thead>
                                    <tr>
                                        <th scope="col">{t('audit.time')}</th>
                                        <th scope="col">{t('imports.file')}</th>
                                        <th scope="col">
                                            {t('imports.result')}
                                        </th>
                                        <th scope="col">
                                            {t('imports.status')}
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {batches.data.map((b) => (
                                        <tr key={b.code}>
                                            <td>
                                                <span className="block whitespace-nowrap">
                                                    {formatDateTime(
                                                        b.created_at,
                                                        locale,
                                                    )}
                                                </span>
                                                <span className="text-[var(--muted)]">
                                                    {b.user ??
                                                        t('audit.system')}
                                                </span>
                                            </td>
                                            <td>
                                                <Link
                                                    href={`${base}/${b.code}`}
                                                    className="font-semibold [overflow-wrap:anywhere] text-[var(--accent)]"
                                                >
                                                    {b.file?.split('/').pop()}
                                                </Link>
                                                <span className="block text-[var(--muted)]">
                                                    {t(
                                                        `imports.kind.${b.kind}`,
                                                    )}
                                                    {b.platform &&
                                                        ` · ${b.platform}`}
                                                </span>
                                            </td>
                                            <td>
                                                <StatPills stats={b.stats} />
                                            </td>
                                            <td>
                                                <BatchStatus
                                                    status={b.status}
                                                />
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                    <Pager page={batches} />
                </section>
            </ProjectLayout>
        </>
    );
}

ImportIndex.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
