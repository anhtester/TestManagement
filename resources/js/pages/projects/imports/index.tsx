import { Head, Link, router } from '@inertiajs/react';
import { Clock, FileInput, Plus } from 'lucide-react';
import BatchStatus, { useBatchName } from '@/components/batch-status';
import ColumnMenu from '@/components/column-menu';
import DataTable from '@/components/data-table';
import FilterBar from '@/components/filter-bar';
import FilterSelect from '@/components/filter-select';
import { StatPills } from '@/components/import-rows';
import Pager from '@/components/pager';
import type { Paginated } from '@/components/pager';
import TemplateLinks from '@/components/template-links';
import { Button } from '@/components/ui/button';
import { useColumns } from '@/hooks/use-columns';
import { useSort } from '@/hooks/use-sort';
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
    filters,
    statuses,
    sources,
    pending,
    batches,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    seesAll: boolean;
    filters: { status: string; source: string };
    statuses: string[];
    sources: string[];
    pending: number;
    batches: Paginated<ImportBatch>;
}) {
    const t = useT();
    const locale = useLocale();
    const base = `/projects/${project.code}/imports`;
    const nameOf = useBatchName();
    const filtered = filters.status !== '' || filters.source !== '';
    const sort = useSort();
    const apply = (next: Partial<typeof filters>) =>
        router.get(
            base,
            Object.fromEntries(
                Object.entries({ ...filters, ...sort.params, ...next }).filter(
                    ([, v]) => v,
                ),
            ),
            { preserveState: true, preserveScroll: true, replace: true },
        );

    const columns = useColumns<ImportBatch & { id: string }>('imports', [
        {
            id: 'time',
            sort: true,
            sortFirst: 'desc',
            label: t('audit.time'),
            cell: (b) => (
                <>
                    <span className="block whitespace-nowrap">
                        {formatDateTime(b.created_at, locale)}
                    </span>
                    <span className="text-[var(--muted)]">
                        {b.user ?? t('audit.system')}
                    </span>
                </>
            ),
        },
        {
            id: 'file',
            sort: true,
            label: t('imports.file'),
            cell: (b) => (
                <>
                    <Link
                        href={`${base}/${b.code}`}
                        className="text-link [overflow-wrap:anywhere]"
                    >
                        {nameOf(b)}
                    </Link>
                    <span className="block text-[var(--muted)]">
                        {t(`imports.kind.${b.kind}`)}
                        {b.platform && ` · ${b.platform}`}
                        {b.model && ` · ${b.model}`}
                    </span>
                </>
            ),
        },
        {
            id: 'result',
            label: t('imports.result'),
            cell: (b) => <StatPills stats={b.stats} />,
        },
        {
            id: 'status',
            sort: true,
            label: t('imports.status'),
            cell: (b) => <BatchStatus status={b.status} />,
        },
    ]);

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
                    {pending > 0 && filters.status !== 'pending_review' && (
                        <div className="callout callout-amber flex-wrap items-center justify-between">
                            <span className="flex items-center gap-3">
                                <Clock className="i" aria-hidden="true" />
                                <strong>
                                    {t('imports.pending', { count: pending })}
                                </strong>
                            </span>
                            <Button
                                variant="neutral"
                                size="sm"
                                data-test="show-pending"
                                onClick={() =>
                                    apply({
                                        status: 'pending_review',
                                        source: '',
                                    })
                                }
                            >
                                {t('imports.pending_view')}
                            </Button>
                        </div>
                    )}
                    {(filtered || batches.data.length > 0) && (
                        <FilterBar
                            id="imports"
                            active={
                                [filters.status, filters.source].filter(Boolean)
                                    .length
                            }
                            onClear={
                                filtered
                                    ? () => apply({ status: '', source: '' })
                                    : undefined
                            }
                            end={<ColumnMenu columns={columns} />}
                        >
                            <FilterSelect
                                id="batch-status"
                                label={t('imports.status')}
                                value={filters.status}
                                options={statuses.map((value) => ({
                                    value,
                                    label: t(`imports.status.${value}`),
                                }))}
                                onChange={(status) => apply({ status })}
                            />
                            <FilterSelect
                                id="batch-source"
                                label={t('imports.source')}
                                value={filters.source}
                                options={sources.map((value) => ({
                                    value,
                                    label: t(`imports.source.${value}`),
                                }))}
                                onChange={(source) => apply({ source })}
                            />
                        </FilterBar>
                    )}
                    {batches.data.length === 0 && filtered ? (
                        <div className="empty">{t('common.no_results')}</div>
                    ) : batches.data.length === 0 ? (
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
                                <>
                                    <span>{t('imports.empty_help')}</span>
                                    <TemplateLinks projectCode={project.code} />
                                </>
                            )}
                        </div>
                    ) : (
                        <DataTable
                            columns={columns}
                            rows={batches.data.map((b) => ({
                                ...b,
                                id: b.code,
                            }))}
                            minWidth={860}
                        />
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
