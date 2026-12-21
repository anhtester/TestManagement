import { Head, router } from '@inertiajs/react';
import { tableWidth } from '@/lib/utils';
import { ArchiveRestore, Trash2 } from 'lucide-react';
import { HistoryDialog } from '@/components/history-list';
import type { HistoryType } from '@/components/history-list';
import { Button } from '@/components/ui/button';
import ProjectLayout from '@/layouts/project-layout';
import { formatDate, useLocale, useT } from '@/lib/i18n';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';

type TrashItem = {
    type: HistoryType;
    id: number;
    key: string;
    title: string | null;
    deleted_at: string | null;
    purge_at: string | null;
    deleted_by: string | null;
    can_restore: boolean;
};

/** Thùng rác (docs/PLAN.md mục 9.3): mục đã xoá giữ 30 ngày rồi xoá vĩnh viễn (chỉ còn ID). */
export default function ProjectTrash({
    project,
    can,
    items,
    days,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    items: TrashItem[];
    days: number;
}) {
    const t = useT();
    const locale = useLocale();

    return (
        <>
            <Head title={`${t('projects.tab.trash')} · ${project.code}`} />
            <ProjectLayout project={project} can={can}>
                <section className="card grid gap-4">
                    <p className="muted">
                        {t(
                            can.manageTrash
                                ? 'trash.help_all'
                                : 'trash.help_own',
                            { days },
                        )}
                    </p>
                    {items.length === 0 ? (
                        <div className="empty">
                            <span
                                className="stat__icon tone-slate"
                                aria-hidden="true"
                            >
                                <Trash2 />
                            </span>
                            <strong className="text-[var(--text)]">
                                {t('trash.empty')}
                            </strong>
                        </div>
                    ) : (
                        <div className="table-wrap">
                            <table
                                className="table"
                                style={{ minWidth: tableWidth(720) }}
                            >
                                <thead>
                                    <tr>
                                        <th scope="col">{t('trash.item')}</th>
                                        <th scope="col">
                                            {t('trash.deleted')}
                                        </th>
                                        <th scope="col">
                                            {t('trash.purge_at')}
                                        </th>
                                        <th scope="col">
                                            <span className="sr-only">
                                                {t('common.actions')}
                                            </span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {items.map((item) => (
                                        <tr key={`${item.type}-${item.id}`}>
                                            <td>
                                                <div className="grid gap-1">
                                                    <span className="flex flex-wrap items-center gap-2">
                                                        <span className="code-chip">
                                                            {item.key}
                                                        </span>
                                                        <span className="tag">
                                                            {t(
                                                                `trash.type.${item.type}`,
                                                            )}
                                                        </span>
                                                    </span>
                                                    {item.title && (
                                                        <span className="break-words">
                                                            {item.title}
                                                        </span>
                                                    )}
                                                </div>
                                            </td>
                                            <td>
                                                {item.deleted_at
                                                    ? formatDate(
                                                          item.deleted_at,
                                                          locale,
                                                      )
                                                    : '—'}
                                                {item.deleted_by && (
                                                    <span className="block text-[var(--muted)]">
                                                        {item.deleted_by}
                                                    </span>
                                                )}
                                            </td>
                                            <td>
                                                {item.purge_at
                                                    ? formatDate(
                                                          item.purge_at,
                                                          locale,
                                                      )
                                                    : '—'}
                                            </td>
                                            <td className="text-right">
                                                <div className="flex flex-wrap justify-end gap-2">
                                                    <HistoryDialog
                                                        projectCode={
                                                            project.code
                                                        }
                                                        type={item.type}
                                                        id={item.id}
                                                        itemKey={item.key}
                                                    />
                                                    {item.can_restore && (
                                                        <Button
                                                            variant="ghost-success"
                                                            size="sm"
                                                            onClick={() =>
                                                                router.post(
                                                                    `/projects/${project.code}/trash/${item.type}/${item.id}/restore`,
                                                                    {},
                                                                    {
                                                                        preserveScroll: true,
                                                                    },
                                                                )
                                                            }
                                                        >
                                                            <ArchiveRestore />
                                                            {t('trash.restore')}
                                                        </Button>
                                                    )}
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>
            </ProjectLayout>
        </>
    );
}

ProjectTrash.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
