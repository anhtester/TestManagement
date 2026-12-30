import DateTime from '@/components/date-time';
import { Head, Link } from '@inertiajs/react';
import { ClipboardCheck, Plus } from 'lucide-react';
import { useState } from 'react';
import { PlatformLabel, platformIcon } from '@/components/asset-pills';
import CodeText from '@/components/code-text';
import ColumnMenu from '@/components/column-menu';
import DataTable from '@/components/data-table';
import FilterBar from '@/components/filter-bar';
import FilterSelect from '@/components/filter-select';
import { OutcomeLegend, ResultBar } from '@/components/runs/pills';
import SubTabs from '@/components/sub-tabs';
import ImportButton from '@/components/import-button';
import { Button } from '@/components/ui/button';
import { useColumns } from '@/hooks/use-columns';
import ProjectLayout from '@/layouts/project-layout';
import { useT } from '@/lib/i18n';
import { planPages } from '@/lib/project-tabs';
import { matches } from '@/lib/search';
import { CHECKLIST_TYPES } from '@/types/plan';
import type { Checklist } from '@/types/plan';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';
import type { RunStats } from '@/types/run';

type Row = Checklist & { stats: RunStats };

export default function ChecklistIndex({
    project,
    can,
    checklists,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    checklists: Row[];
}) {
    const t = useT();
    const root = `/projects/${project.code}`;
    const base = `${root}/plans/checklists`;
    const [q, setQ] = useState('');
    const [type, setType] = useState('');
    const [platform, setPlatform] = useState('');
    const shown = checklists.filter(
        (c) =>
            (type === '' || c.type === type) &&
            (platform === '' || c.platform === platform) &&
            matches(q, c.code, c.title, c.module?.name),
    );
    const columns = useColumns<Row>('checklists', [
        {
            id: 'checklist',
            sort: (c) => c.code,
            sortFirst: 'desc',
            label: 'Checklist',
            headClass: 'w-[44%]',
            cell: (c) => (
                <>
                    <span className="code-chip">{c.code}</span>
                    <Link
                        className="text-link mt-1 block [overflow-wrap:anywhere]"
                        href={`${base}/${c.id}`}
                    >
                        {c.title}
                    </Link>
                    <span className="block text-[var(--muted)]">
                        {c.module?.name ?? t('checklists.whole_system')}
                    </span>
                </>
            ),
        },
        {
            id: 'result',
            sort: (c) =>
                c.stats.total
                    ? (c.stats.total - c.stats.untested) / c.stats.total
                    : null,
            sortFirst: 'desc',
            label: t('checklists.state'),
            headClass: 'w-[26%]',
            cell: (c) => (
                <span className="grid gap-2">
                    <ResultBar stats={c.stats} />
                    <OutcomeLegend stats={c.stats} />
                </span>
            ),
        },
        {
            id: 'type',
            sort: (c) => t(`checklists.type.${c.type}`),
            label: t('checklists.type'),
            cell: (c) => (
                <span className="tag whitespace-nowrap">
                    {t(`checklists.type.${c.type}`)}
                </span>
            ),
        },
        {
            id: 'platform',
            sort: (c) => c.platform,
            label: t('audit.field.platform'),
            cell: (c) => <PlatformLabel platform={c.platform} />,
        },
        {
            id: 'date',
            sort: (c) => c.created_at,
            sortFirst: 'desc',
            label: t('checklists.created'),
            className: 'whitespace-nowrap',
            cell: (c) => <DateTime iso={c.created_at} />,
        },
    ]);
    const create = can.managePlans && (
        <Button asChild>
            <Link href={`${base}/new`} data-test="new-checklist">
                <Plus />
                {t('checklists.create')}
            </Link>
        </Button>
    );

    return (
        <>
            <Head title={`Checklist · ${project.code}`} />
            <ProjectLayout project={project} can={can}>
                <SubTabs
                    pages={planPages(project.code)}
                    label={t('plans.nav')}
                />
                {checklists.length === 0 ? (
                    <section className="card">
                        <div className="empty">
                            <span
                                className="stat__icon tone-green"
                                aria-hidden="true"
                            >
                                <ClipboardCheck />
                            </span>
                            <strong className="text-[var(--text)]">
                                {t('checklists.empty')}
                            </strong>
                            <span>
                                <CodeText text={t('checklists.empty_help')} />
                            </span>
                            <span className="flex flex-wrap justify-center gap-3">
                                {can.import && (
                                    <ImportButton
                                        variant="outline"
                                        help={t('imports.in.checklists')}
                                        accept=".md"
                                    />
                                )}
                                {create}
                            </span>
                        </div>
                    </section>
                ) : (
                    <section className="card grid gap-4">
                        <FilterBar
                            id="checklists"
                            search={{
                                id: 'checklist-q',
                                value: q,
                                placeholder: t('checklists.search'),
                                onChange: setQ,
                            }}
                            active={[type, platform].filter(Boolean).length}
                            onClear={
                                q + type + platform !== ''
                                    ? () => {
                                          setQ('');
                                          setType('');
                                          setPlatform('');
                                      }
                                    : undefined
                            }
                            end={
                                <>
                                    <ColumnMenu columns={columns} />
                                    {can.import && (
                                        <ImportButton
                                            help={t('imports.in.checklists')}
                                            accept=".md"
                                        />
                                    )}
                                    {create}
                                </>
                            }
                        >
                            <FilterSelect
                                id="checklist-type"
                                label={t('checklists.type')}
                                value={type}
                                options={CHECKLIST_TYPES.map((value) => ({
                                    value,
                                    label: t(`checklists.type.${value}`),
                                }))}
                                onChange={setType}
                            />
                            <FilterSelect
                                id="checklist-platform"
                                label={t('audit.field.platform')}
                                value={platform}
                                options={['web', 'mobile', 'api'].map(
                                    (value) => ({
                                        value,
                                        label: t(`assets.platform.${value}`),
                                        icon: platformIcon(value),
                                    }),
                                )}
                                onChange={setPlatform}
                            />
                        </FilterBar>
                        {shown.length === 0 ? (
                            <div className="empty">{t('assets.no_match')}</div>
                        ) : (
                            <DataTable
                                columns={columns}
                                rows={shown}
                                minWidth={1020}
                            />
                        )}
                    </section>
                )}
            </ProjectLayout>
        </>
    );
}

ChecklistIndex.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
