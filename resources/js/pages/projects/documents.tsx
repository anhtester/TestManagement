import { Head, router } from '@inertiajs/react';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import AssetBrowser, {
    AssetDetail,
    assetUrl,
} from '@/components/asset-browser';
import DocumentFormDialog from '@/components/assets/document-form-dialog';
import CodeText from '@/components/code-text';
import ConfirmDialog from '@/components/confirm-dialog';
import DownloadButton from '@/components/download-button';
import Markdown from '@/components/markdown';
import type { Paginated } from '@/components/pager';
import RequirementTabs from '@/components/requirement-tabs';
import { Button } from '@/components/ui/button';
import ProjectLayout from '@/layouts/project-layout';
import { formatDateTime } from '@/lib/audit';
import { useLocale, useT } from '@/lib/i18n';
import type { AssetFilters, TreeModule } from '@/types/asset';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';

type Row = {
    id: number;
    key: string;
    title: string | null;
    module: string | null;
    updated_at: string | null;
};

type Item = Omit<Row, 'module'> & {
    content: string | null;
    version: number;
    module: { prefix: string; name: string } | null;
};

/** Tài liệu chung của dự án, không thuộc module nào (DocumentQuery::NO_MODULE) */
const NO_MODULE = '-';

function Detail({
    project,
    item,
    closeUrl,
    can,
    modules,
}: {
    project: string;
    item: Item;
    closeUrl: string;
    can: ProjectAbilities;
    modules: TreeModule[];
}) {
    const t = useT();
    const locale = useLocale();
    const [removing, setRemoving] = useState(false);
    const base = `/projects/${project}/requirements/documents/${item.id}`;

    return (
        <AssetDetail
            project={project}
            type="project_document"
            item={item}
            closeUrl={closeUrl}
            badges={
                <span className="muted">
                    {item.module?.name ?? t('documents.no_module')} ·{' '}
                    {formatDateTime(item.updated_at, locale)}
                </span>
            }
            actions={
                <>
                    {can.editRequirements && (
                        <DocumentFormDialog
                            project={project}
                            modules={modules}
                            module=""
                            item={item}
                            trigger={
                                <Button
                                    variant="outline"
                                    size="sm"
                                    data-test="edit-document"
                                >
                                    <Pencil />
                                    {t('common.edit')}
                                </Button>
                            }
                        />
                    )}
                    <DownloadButton
                        variant="outline"
                        size="sm"
                        href={`${base}/download`}
                    >
                        {t('documents.download')}
                    </DownloadButton>
                    {can.deleteRequirements && (
                        <Button
                            variant="ghost-danger"
                            size="sm"
                            data-test="delete-document"
                            onClick={() => setRemoving(true)}
                        >
                            <Trash2 />
                            {t('common.delete')}
                        </Button>
                    )}
                </>
            }
        >
            <Markdown rich text={item.content} />
            {removing && (
                <ConfirmDialog
                    title={t('documents.delete', { title: item.title ?? '' })}
                    description={t('documents.delete_help')}
                    confirm={t('common.delete')}
                    onClose={() => setRemoving(false)}
                    onConfirm={() =>
                        router.delete(base, {
                            preserveScroll: true,
                            onError: (e) => toast.error(e.form),
                            onFinish: () => setRemoving(false),
                        })
                    }
                />
            )}
        </AssetDetail>
    );
}

/** Kho Tài liệu: mọi file Markdown không phải bảng dữ liệu */
export default function Documents({
    project,
    can,
    filters,
    tree,
    items,
    item,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    filters: AssetFilters;
    tree: TreeModule[];
    items: Paginated<Row>;
    item: Item | null;
}) {
    const t = useT();
    const locale = useLocale();
    const modules = tree.filter((m) => m.prefix !== NO_MODULE);

    return (
        <>
            <Head
                title={`${item?.title ?? t('documents.title')} · ${project.code}`}
            />
            <ProjectLayout project={project} can={can}>
                <div className="grid gap-3">
                    <RequirementTabs project={project.code} />
                    <p className="muted">
                        <CodeText text={t('documents.help')} />
                    </p>
                </div>
                <AssetBrowser
                    url={`/projects/${project.code}/requirements/documents`}
                    filters={filters}
                    tree={tree}
                    items={items}
                    project={project.code}
                    canImport={can.import}
                    filterKeys={[]}
                    filterFields={() => null}
                    create={
                        can.editRequirements && (
                            <DocumentFormDialog
                                project={project.code}
                                modules={modules}
                                module={
                                    filters.module === NO_MODULE
                                        ? ''
                                        : filters.module
                                }
                                item={null}
                                trigger={
                                    <Button data-test="new-document">
                                        <Plus />
                                        {t('documents.new')}
                                    </Button>
                                }
                            />
                        )
                    }
                    labels={{
                        item: t('documents.item'),
                        tree: t('documents.tree'),
                        group: '',
                        noGroup: '',
                        search: t('documents.search'),
                        empty: t('documents.empty'),
                    }}
                    columns={[
                        {
                            id: 'module',
                            sort: true,
                            label: t('documents.module'),
                            className: 'whitespace-nowrap',
                            cell: (row) =>
                                row.module ? (
                                    <span className="code-chip">
                                        {row.module}
                                    </span>
                                ) : (
                                    <span className="muted">
                                        {t('documents.no_module')}
                                    </span>
                                ),
                        },
                        {
                            id: 'updated_at',
                            sort: true,
                            sortFirst: 'desc',
                            label: t('documents.updated'),
                            wide: true,
                            className: 'whitespace-nowrap',
                            cell: (row) =>
                                formatDateTime(row.updated_at, locale),
                        },
                    ]}
                    detail={
                        item && (
                            <Detail
                                key={item.id}
                                project={project.code}
                                item={item}
                                can={can}
                                modules={modules}
                                closeUrl={assetUrl(
                                    project.code,
                                    'requirements/documents',
                                    { ...filters, open: '' },
                                )}
                            />
                        )
                    }
                />
            </ProjectLayout>
        </>
    );
}
