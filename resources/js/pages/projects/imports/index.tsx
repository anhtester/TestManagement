import { Head, Link, router } from '@inertiajs/react';
import { Clock, FileInput, Plus } from 'lucide-react';
import BatchStatus, { useBatchName } from '@/components/batch-status';
import FilterSelect from '@/components/filter-select';
import { StatPills } from '@/components/import-rows';
import Pager from '@/components/pager';
import type { Paginated } from '@/components/pager';
import TemplateLinks from '@/components/template-links';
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
    const apply = (next: Partial<typeof filters>) =>
        router.get(
            base,
            Object.fromEntries(
                Object.entries({ ...filters, ...next }).filter(([, v]) => v),
            ),
            { preserveState: true, preserveScroll: true, replace: true },
        );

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
                        <div className="filters__grid items-start">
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
                        </div>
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
                                                    {nameOf(b)}
                                                </Link>
                                                <span className="block text-[var(--muted)]">
                                                    {t(
                                                        `imports.kind.${b.kind}`,
                                                    )}
                                                    {b.platform &&
                                                        ` · ${b.platform}`}
                                                    {b.model && ` · ${b.model}`}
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
